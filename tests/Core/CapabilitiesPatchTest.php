<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilitiesPatch;
use Silent\Core\DTO\Session\Session;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Fixtures\Core\CapsModule;

final class CapabilitiesPatchTest extends TestCase
{
    public function testEverythingGivenLandsOnTheCapabilities(): void
    {
        $capabilities = Capabilities::chrome('155');
        $capabilities->chromeOptions()->arg('--window-size=800,600')->pref('a', 1);
        $capabilities->timeouts(script: 1000);

        CapabilitiesPatch::fromArray([
            'args' => ['--window-size=1280,800', ' --lang=uk ', ''],
            'prefs' => ['intl.accept_languages' => 'uk'],
            'excludeSwitches' => ['--enable-automation'],
            'enableFeatures' => ['A'],
            'disableFeatures' => ['Translate'],
            'chrome' => ['mobileEmulation' => ['deviceName' => 'Pixel 7']],
            'pageLoadStrategy' => 'eager',
            'acceptInsecureCerts' => 'true',
            'unhandledPromptBehavior' => 'accept',
            'timeouts' => ['pageLoad' => 60000],
            'proxy' => ['proxyType' => 'manual', 'httpProxy' => 'h:3128', 'noProxy' => ['localhost']],
            'browserVersion' => '156',
            'vendor' => ['se:name' => 'checkout'],
        ])->applyTo($capabilities);

        $always = $capabilities->toArray()['alwaysMatch'];
        $chrome = $always['goog:chromeOptions'];
        // the switch given again replaces the value of the Setup's, in its place
        self::assertSame(['--window-size=1280,800', '--lang=uk', '--enable-features=A', '--disable-features=Translate'], $chrome['args']);
        self::assertSame(['a' => 1, 'intl.accept_languages' => 'uk'], $chrome['prefs']);
        self::assertSame(['enable-automation'], $chrome['excludeSwitches']);
        self::assertSame(['deviceName' => 'Pixel 7'], $chrome['mobileEmulation']);
        self::assertSame('eager', $always['pageLoadStrategy']);
        self::assertTrue($always['acceptInsecureCerts']);
        self::assertSame('accept', $always['unhandledPromptBehavior']);
        // the timeouts not given keep their value
        self::assertSame(['script' => 1000, 'pageLoad' => 60000], $always['timeouts']);
        self::assertSame(['proxyType' => 'manual', 'httpProxy' => 'h:3128', 'noProxy' => ['localhost']], $always['proxy']);
        self::assertSame('156', $always['browserVersion']);
        self::assertSame('checkout', $always['se:name']);
    }

    public function testEmptyAndRoundTrip(): void
    {
        self::assertTrue(CapabilitiesPatch::fromArray([])->isEmpty());
        self::assertTrue(CapabilitiesPatch::fromArray(['args' => [], 'prefs' => [], 'pageLoadStrategy' => '', 'browserVersion' => ''])->isEmpty());

        $data = ['args' => ['--lang=uk'], 'pageLoadStrategy' => 'none', 'timeouts' => ['implicit' => 0], 'vendor' => ['se:x' => 1]];
        self::assertSame($data, CapabilitiesPatch::fromArray($data)->toArray());
        // args as text: a switch a line
        self::assertSame(['--a', '--b=1'], CapabilitiesPatch::fromArray(['args' => "--a\n\n--b=1\r\n"])->args);
        // an object from json_decode without true
        self::assertSame(['x' => 1], CapabilitiesPatch::fromArray(['prefs' => (object) ['x' => 1]])->prefs);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function wrong(): iterable
    {
        yield 'unknown key' => [['headless' => true], 'unknown headless'];
        yield 'args not a list' => [['args' => ['a' => '--x']], 'capabilities.args'];
        yield 'args with an array' => [['args' => [['--x']]], 'capabilities.args'];
        yield 'prefs a list' => [['prefs' => ['x']], 'capabilities.prefs'];
        yield 'vendor without prefix' => [['vendor' => ['name' => 1]], 'no prefix'];
        yield 'chrome with args' => [['chrome' => ['args' => []]], 'capabilities.chrome: args'];
        yield 'page load strategy' => [['pageLoadStrategy' => 'fast'], 'one of none, eager, normal'];
        yield 'prompt behavior' => [['unhandledPromptBehavior' => 'x'], 'unhandledPromptBehavior'];
        yield 'bool' => [['acceptInsecureCerts' => 'maybe'], 'true or false'];
        yield 'timeouts key' => [['timeouts' => ['wait' => 1]], 'timeouts: unknown wait'];
        yield 'negative timeout' => [['timeouts' => ['script' => -1]], 'milliseconds'];
        yield 'proxy type' => [['proxy' => ['proxyType' => 'tor']], 'proxyType'];
        yield 'proxy key' => [['proxy' => ['user' => 'x']], 'proxy: unknown user'];
        yield 'browser version array' => [['browserVersion' => ['156']], 'browserVersion'];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('wrong')]
    public function testWrongDataNamesWhatIsWrong(array $data, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        CapabilitiesPatch::fromArray($data);
    }

    public function testTheFactoryPutsThePatchAfterTheModulesAndBeforeTheEvent(): void
    {
        $connection = self::createStub(WebDriverConnectionInterface::class);
        $connection->method('open')->willReturn(new Session(sessionId: 'S1'));
        $connection->method('hasSession')->willReturn(true);
        $connection->method('getSession')->willReturn(new Session(sessionId: 'S1'));
        $connection->method('getExecutor')->willReturn(new HttpExecutor('http://localhost:1'));

        $seen = null;
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(BeforeCreateSessionEvent::class, function (BeforeCreateSessionEvent $e) use (&$seen): void {
            $seen = $e->capabilities->chromeOptions()->getArgs();
        });

        $capabilities = Capabilities::chrome();
        (new SessionFactory($dispatcher, $connection))->create($capabilities, [CapsModule::class], CapabilitiesPatch::fromArray(['args' => ['--fixture-flag=patched', '--lang=uk']]));

        // the module's switch is there, and the patch changed it: the client wins
        self::assertSame(['--fixture-flag=patched', '--lang=uk'], $seen);
    }
}
