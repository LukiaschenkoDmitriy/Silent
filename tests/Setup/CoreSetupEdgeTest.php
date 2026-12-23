<?php declare(strict_types=1);

namespace Tests\Setup;

use PHPUnit\Framework\TestCase;
use Silent\Core\DTO\Session\Session;
use Silent\Core\Env\Env;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\Setup\SetupOptions;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Tests\Fixtures\Setup\MemorySetup\MemorySetup;

/** SetupOptions over an in-memory connection: which session getWebDriver() takes, no hub */
final class CoreSetupEdgeTest extends TestCase
{
    /** the session this Setup created before, null: none */
    private ?string $owned = null;
    /** @var list<string> what the connection was asked to do */
    private array $log = [];
    private ?string $hub;
    /** @var array<string, mixed> alwaysMatch of the last session opened */
    private array $opened = [];

    protected function setUp(): void
    {
        $this->hub = Env::get(Env::HUB);
        Env::set(Env::HUB, '');
    }

    protected function tearDown(): void
    {
        CoreSetup::overrideOptions(null);
        CoreSetup::patchCapabilities(null);
        MemorySetup::$connection = null;
        Env::set(Env::HUB, $this->hub ?? '');
    }

    private function connection(?string $session = null): WebDriverConnectionInterface
    {
        $state = new \ArrayObject(['session' => $session]);
        $connection = self::createStub(WebDriverConnectionInterface::class);
        $connection->method('hub')->willReturn('memory://hub');
        $connection->method('getExecutor')->willReturn(new HttpExecutor('http://localhost:1'));
        $connection->method('hasSession')->willReturnCallback(static fn (): bool => $state['session'] !== null);
        $connection->method('getSession')->willReturnCallback(static fn (): Session => new Session(sessionId: $state['session'] ?? 'none'));
        $connection->method('ownedBy')->willReturnCallback(fn (string $owner): ?SessionInfo => $this->owned !== null ? new SessionInfo(new Session(sessionId: $this->owned), owner: $owner) : null);
        $connection->method('withSession')->willReturnCallback(function (Session $s): WebDriverConnectionInterface {
            $this->log[] = 'with ' . $s->sessionId;

            return $this->connection($s->sessionId);
        });
        $connection->method('open')->willReturnCallback(function (\Silent\Core\DTO\Capabilities\Capabilities $capabilities) use ($state): Session {
            $this->log[] = 'open';
            $this->opened = $capabilities->toArray()['alwaysMatch'];
            $state['session'] = 'NEW';

            return new Session(sessionId: 'NEW');
        });
        $connection->method('own')->willReturnCallback(function (string $owner): void {
            $this->log[] = 'own ' . $owner;
        });
        $connection->method('close')->willReturnCallback(function () use ($state): void {
            $this->log[] = 'close ' . $state['session'];
            $state['session'] = null;
        });

        return $connection;
    }

    private function webdriver(?int $flags): WebDriverInterface
    {
        MemorySetup::$connection = $this->connection();
        CoreSetup::overrideOptions($flags);
        $container = new ContainerBuilder();
        $container->set(EventDispatcherInterface::class, new EventDispatcher());

        return (new MemorySetup($container))->getWebDriver();
    }

    public function testWithoutAttributeEveryRunCreatesASession(): void
    {
        $this->owned = 'OLD';
        CoreSetup::overrideOptions(null);
        MemorySetup::$connection = $this->connection();
        $container = new ContainerBuilder();
        $container->set(EventDispatcherInterface::class, new EventDispatcher());

        $setup = new MemorySetup($container);
        $webdriver = $setup->getWebDriver();

        self::assertContains('open', $this->log);
        self::assertSame(['with OLD', 'open', 'own ' . MemorySetup::class], $this->log);
        self::assertSame($webdriver, $setup->getWebDriver(), 'kept for the next call');
    }

    public function testReuseOrCreateTakesTheOwnedSession(): void
    {
        $this->owned = 'OLD';

        self::assertSame('OLD', $this->webdriver(SetupOptions::REUSE_OR_CREATE)->getSession()->sessionId);
        self::assertSame(['with OLD'], $this->log);
    }

    public function testReuseOrCreateWithoutAnOwnedSessionCreates(): void
    {
        $this->webdriver(SetupOptions::REUSE_OR_CREATE);

        self::assertSame(['open', 'own ' . MemorySetup::class], $this->log);
    }

    public function testOnlyReuseFailsWithoutAnOwnedSession(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No open session of ' . MemorySetup::class . ' on memory://hub');

        $this->webdriver(SetupOptions::ONLY_REUSE);
    }

    public function testOnlyReuseNeverCreates(): void
    {
        $this->owned = 'OLD';

        $this->webdriver(SetupOptions::ONLY_REUSE);

        self::assertNotContains('open', $this->log);
    }

    public function testReplaceClosesTheOwnedSessionThenCreates(): void
    {
        $this->owned = 'OLD';

        $this->webdriver(SetupOptions::REPLACE);

        self::assertSame(['with OLD', 'close OLD', 'open', 'own ' . MemorySetup::class], $this->log);
    }

    public function testReplaceWithNothingOwnedOnlyCreates(): void
    {
        $this->webdriver(SetupOptions::REPLACE);

        self::assertSame(['open', 'own ' . MemorySetup::class], $this->log);
    }

    public function testOnlyReuseWinsOverOtherFlags(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->webdriver(SetupOptions::ONLY_REUSE | SetupOptions::REPLACE);
    }

    public function testDefaultsOfTheBaseSetup(): void
    {
        $container = new ContainerBuilder();
        $container->set(EventDispatcherInterface::class, new EventDispatcher());
        $setup = new MemorySetup($container);

        self::assertSame([], MemorySetup::modules($container));
        self::assertNull($setup->hub());
        self::assertNull($setup->getModule('Nope\Module'));
        self::assertSame(SetupOptions::REUSE_OR_CREATE, (new SetupOptions())->flags);
        self::assertSame(dirname(__DIR__) . '/Fixtures/Setup', MemorySetup::projectDir());

        Env::set(Env::HUB, 'http://grid:4444');
        self::assertSame('http://grid:4444', $setup->hub());
    }

    public function testSetModulesSkipsWhatAListenerDrops(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(\Silent\Core\Setup\Events\ModuleRegisterEvent::class, static function ($event): void {
            if ($event->module instanceof \Tests\Fixtures\Core\CapsModule) {
                $event->module = null;
            }
        });
        $container = new ContainerBuilder();
        $container->set(EventDispatcherInterface::class, $dispatcher);
        $setup = new MemorySetup($container);

        $setup->setModules([new \Tests\Fixtures\Core\CapsModule(), new \Tests\Fixtures\Module\ModuleFixture\ModuleFixture()]);

        self::assertNull($setup->getModule(\Tests\Fixtures\Core\CapsModule::class));
        self::assertInstanceOf(\Tests\Fixtures\Module\ModuleFixture\ModuleFixture::class, $setup->getModule(\Tests\Fixtures\Module\ModuleFixture\ModuleFixture::class));
    }

    public function testCapabilitiesGivenForTheNextSessionsAreOnTopUntilDropped(): void
    {
        CoreSetup::patchCapabilities(\Silent\Core\DTO\Capabilities\CapabilitiesPatch::fromArray(['args' => ['--lang=uk'], 'pageLoadStrategy' => 'eager']));
        $this->webdriver(0);
        self::assertSame('eager', $this->opened['pageLoadStrategy'] ?? null);
        self::assertContains('--lang=uk', $this->opened['goog:chromeOptions']['args'] ?? []);

        CoreSetup::patchCapabilities(null);
        $this->webdriver(0);
        self::assertArrayNotHasKey('pageLoadStrategy', $this->opened);
    }
}
