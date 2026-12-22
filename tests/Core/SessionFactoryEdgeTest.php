<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\DTO\Session\Session;
use Silent\Core\Env\Env;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\Events\SessionNotCreatedEvent;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Fixtures\Core\CapsModule;

/** SessionFactory with an in-memory connection: no hub */
final class SessionFactoryEdgeTest extends TestCase
{
    private ?string $version = null;
    private bool $open = false;
    private int $closed = 0;
    private ?\Throwable $openError = null;
    /** @var list<string> */
    private array $heard = [];

    protected function setUp(): void
    {
        $this->version = Env::get(Env::BROWSER_VERSION);
        CapsModule::$listened = 0;
    }

    protected function tearDown(): void
    {
        Env::set(Env::BROWSER_VERSION, $this->version ?? '');
    }

    private function connection(): WebDriverConnectionInterface
    {
        $connection = self::createStub(WebDriverConnectionInterface::class);
        $connection->method('hasSession')->willReturnCallback(fn (): bool => $this->open);
        $connection->method('open')->willReturnCallback(function (): Session {
            if ($this->openError !== null) {
                throw $this->openError;
            }
            $this->open = true;

            return new Session(sessionId: 'S1');
        });
        $connection->method('getSession')->willReturnCallback(static fn (): Session => new Session(sessionId: 'S1'));
        $connection->method('close')->willReturnCallback(function (): void {
            $this->closed++;
            $this->open = false;
        });
        $connection->method('getExecutor')->willReturn(new HttpExecutor('http://localhost:1'));

        return $connection;
    }

    private function dispatcher(): EventDispatcher
    {
        $dispatcher = new EventDispatcher();
        foreach ([BeforeCreateSessionEvent::class, AfterCreateSessionEvent::class, SessionNotCreatedEvent::class] as $event) {
            $dispatcher->addListener($event, function () use ($event): void {
                $this->heard[] = substr($event, strrpos($event, '\\') + 1);
            });
        }

        return $dispatcher;
    }

    public function testChromeCapabilitiesTakeTheVersionFromTheEnvironment(): void
    {
        Env::set(Env::BROWSER_VERSION, '150');
        self::assertSame('150', SessionFactory::chromeCapabilities()->toArray()['alwaysMatch']['browserVersion']);
        self::assertSame('151', SessionFactory::chromeCapabilities('151')->toArray()['alwaysMatch']['browserVersion']);

        Env::set(Env::BROWSER_VERSION, '');
        self::assertArrayNotHasKey('browserVersion', SessionFactory::chromeCapabilities()->toArray()['alwaysMatch']);
    }

    public function testCreatedWithModuleCapabilities(): void
    {
        $capabilities = SessionFactory::chromeCapabilities();

        $webdriver = (new SessionFactory($this->dispatcher(), $this->connection()))->create($capabilities, [CapsModule::class]);

        self::assertInstanceOf(WebDriver::class, $webdriver);
        self::assertSame('S1', $webdriver->getSession()->sessionId);
        self::assertTrue($capabilities->chromeOptions()->hasArg('--fixture-flag'));
        self::assertSame(1, CapsModule::$listened, 'a class name is built and gets listeners()');
        self::assertSame(['BeforeCreateSessionEvent', 'AfterCreateSessionEvent'], $this->heard);
    }

    public function testAModuleInstanceDoesNotGetListenersAgain(): void
    {
        (new SessionFactory($this->dispatcher(), $this->connection()))->create(SessionFactory::chromeCapabilities(), [new CapsModule()]);

        self::assertSame(0, CapsModule::$listened);
    }

    public function testNotAModule(): void
    {
        try {
            (new SessionFactory($this->dispatcher(), $this->connection()))->create(SessionFactory::chromeCapabilities(), [\stdClass::class]);
            self::fail('stdClass is not a module');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('stdClass does not implement', $e->getMessage());
        }
        self::assertSame([], $this->heard, 'nothing dispatched, no session asked for');
        self::assertFalse($this->open);
    }

    public function testTheHubRefuses(): void
    {
        $this->openError = new \RuntimeException('no node');
        $dispatcher = $this->dispatcher();
        $error = null;
        $dispatcher->addListener(SessionNotCreatedEvent::class, static function (SessionNotCreatedEvent $e) use (&$error): void {
            $error = $e->error;
        });

        try {
            (new SessionFactory($dispatcher, $this->connection()))->create(SessionFactory::chromeCapabilities());
            self::fail('no session');
        } catch (\RuntimeException $e) {
            self::assertSame('no node', $e->getMessage());
        }
        self::assertSame($this->openError, $error);
        self::assertSame(['BeforeCreateSessionEvent', 'SessionNotCreatedEvent'], $this->heard);
    }

    public function testAFailingModuleOnTheNewSessionClosesIt(): void
    {
        $dispatcher = $this->dispatcher();
        $dispatcher->addListener(AfterCreateSessionEvent::class, static function (): void {
            throw new \LogicException('module broke');
        });

        try {
            (new SessionFactory($dispatcher, $this->connection()))->create(SessionFactory::chromeCapabilities());
            self::fail('the module failed');
        } catch (\LogicException $e) {
            self::assertSame('module broke', $e->getMessage());
        }
        self::assertSame(1, $this->closed, 'the session nobody knows of is closed');
        self::assertSame(['BeforeCreateSessionEvent', 'AfterCreateSessionEvent', 'SessionNotCreatedEvent'], $this->heard);
    }

    public function testCloseFailureDoesNotHideTheModuleError(): void
    {
        $connection = $this->connection();
        $dispatcher = $this->dispatcher();
        $dispatcher->addListener(AfterCreateSessionEvent::class, function (): void {
            $this->open = false; // closeSession() then throws: no session
            throw new \LogicException('module broke');
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('module broke');

        (new SessionFactory($dispatcher, $connection))->create(SessionFactory::chromeCapabilities());
    }

    public function testWebDriverNeedsASessionOrCapabilities(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WebDriver($this->connection());
    }
}
