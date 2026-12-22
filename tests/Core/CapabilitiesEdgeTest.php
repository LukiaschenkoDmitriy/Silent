<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Chrome\ChromeSwitches;
use Silent\Core\DTO\Capabilities\Enum\BrowserName;
use Silent\Core\DTO\Capabilities\Enum\PlatformName;
use Silent\Core\DTO\Capabilities\Enum\PromptBehavior;
use Silent\Core\DTO\Capabilities\Enum\ProxyType;
use Silent\Core\DTO\Capabilities\Proxy;
use Silent\Core\DTO\Capabilities\Timeouts;

final class CapabilitiesEdgeTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function emptySwitches(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'dashes' => ['--'];
        yield 'one dash' => ['-'];
        yield 'only a value' => ['=x'];
        yield 'dashes and value' => ['--=x'];
    }

    #[DataProvider('emptySwitches')]
    public function testEmptySwitchIsRejected(string $switch): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Empty Chrome switch');

        (new ChromeOptions())->arg($switch);
    }

    public function testSwitchSpellings(): void
    {
        $options = (new ChromeOptions(['headless', '-incognito', ' --lang=uk ']))
            ->arg('--proxy-server=a=b')
            ->arg('--empty=');

        self::assertSame(['--headless', '--incognito', '--lang=uk', '--proxy-server=a=b', '--empty='], $options->getArgs());
        self::assertSame(['a=b'], $options->argValues('proxy-server'));
        self::assertSame([], $options->argValues('--headless'));
        self::assertNull($options->argValues('--missing'));
        self::assertTrue($options->hasArg(ChromeSwitches::WindowSize) === false);
        $options->removeArg('--missing'); // nothing to remove
        $options->removeArg('lang=whatever');
        self::assertFalse($options->hasArg('--lang'));
    }

    public function testFeaturesMoveBetweenEnabledAndDisabled(): void
    {
        $options = (new ChromeOptions())
            ->enableFeature('A', ' B ')
            ->disableFeature('A')
            ->arg('--enable-features', 'C,,D', '')
            ->removeFeature('D', 'Nope');

        self::assertSame(['B', 'C'], $options->enabledFeatures());
        self::assertSame(['A'], $options->disabledFeatures());
        self::assertFalse($options->hasArg('--enable-features'), 'features are not plain args');

        $options->removeFeature('A', 'B', 'C');
        self::assertSame([], $options->getArgs());
        self::assertTrue($options->isEmpty());
    }

    public function testExcludeSwitchAndExperimentalAndBinary(): void
    {
        $options = (new ChromeOptions())
            ->excludeSwitch('--enable-automation', 'enable-automation', '-x')
            ->binary('/opt/chrome')
            ->experimental('detach', true)
            ->experimental('detach', false)
            ->pref('a.b', ['c' => 1]);

        self::assertSame([
            'binary' => '/opt/chrome',
            'excludeSwitches' => ['enable-automation', 'x'],
            'prefs' => ['a.b' => ['c' => 1]],
            'detach' => false,
        ], $options->toArray());
        self::assertSame(['a.b' => ['c' => 1]], $options->prefs());
    }

    public function testExtensionFromFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'crx');
        file_put_contents($file, "Cr24\x00binary");
        try {
            self::assertSame([base64_encode("Cr24\x00binary")], (new ChromeOptions())->extension($file)->toArray()['extensions']);
        } finally {
            unlink($file);
        }
    }

    public function testMissingExtension(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to read the extension /nonexistent.crx');

        (new ChromeOptions())->extension('/nonexistent.crx');
    }

    public function testEveryW3CCapability(): void
    {
        $proxy = new Proxy(ProxyType::MANUAL, httpProxy: 'h:1', socksVersion: 5, noProxy: ['localhost']);
        $match = new CapabilityMatch(
            BrowserName::CHROME,
            null,
            proxy: $proxy,
            strictFileInteractability: false,
            setWindowRect: true,
            webSocketUrl: true,
            platformVersion: '14',
            platformName: PlatformName::LINUX,
        );
        $match->unhandledPromptBehavior(PromptBehavior::DISMISS)->timeouts(script: 0);

        self::assertSame([
            'browserName' => 'chrome',
            'platformName' => PlatformName::LINUX->value,
            'platformVersion' => '14',
            'strictFileInteractability' => false,
            'setWindowRect' => true,
            'webSocketUrl' => true,
            'unhandledPromptBehavior' => PromptBehavior::DISMISS->value,
            'timeouts' => ['script' => 0],
            'proxy' => ['proxyType' => 'manual', 'httpProxy' => 'h:1', 'socksVersion' => 5, 'noProxy' => ['localhost']],
        ], $match->toArray());
    }

    public function testEmptyTimeoutsAndProxyAreLeftOut(): void
    {
        $match = (new CapabilityMatch(null, null))->timeouts()->proxy(new Proxy());

        self::assertSame([], $match->toArray());
        self::assertSame([], (new Timeouts())->toArray());
    }

    public function testVendorCapabilities(): void
    {
        $capabilities = Capabilities::create(BrowserName::FIREFOX)
            ->set('se:name', 'a')
            ->set('se:recordVideo', false)
            ->set('se:name', null)
            ->set('se:missing', null);

        self::assertNull($capabilities->get('se:name'));
        self::assertFalse($capabilities->get('se:recordVideo'), 'false is kept');
        self::assertSame('firefox', $capabilities->get('browserName'), 'get() reads W3C ones too');
        self::assertNull($capabilities->get('nothing'));
    }

    public function testChromeOptionsAreCreatedOnFirstUse(): void
    {
        $capabilities = Capabilities::create(BrowserName::MICROSOFT_EDGE);
        self::assertArrayNotHasKey('goog:chromeOptions', $capabilities->toArray()['alwaysMatch']);

        $capabilities->chromeOptions()->arg('--headless');
        self::assertSame(['args' => ['--headless']], $capabilities->toArray()['alwaysMatch']['goog:chromeOptions']);
        self::assertSame($capabilities->chromeOptions(), $capabilities->alwaysMatch->chrome());
    }

    public function testEmptyFirstMatchIsAnObject(): void
    {
        $capabilities = new Capabilities(new CapabilityMatch(null, null), [new CapabilityMatch(null, null)]);
        $capabilities->firstMatch(static fn (CapabilityMatch $m) => null);

        self::assertSame('{"alwaysMatch":{},"firstMatch":[{},{}]}', json_encode($capabilities->toArray()));
        self::assertCount(2, $capabilities->firstMatches());
    }

    public function testSettersReplaceAndClear(): void
    {
        $capabilities = Capabilities::chrome('156')
            ->browserVersion(null)
            ->browserName(null)
            ->platformName(PlatformName::WINDOWS)
            ->platformName(null)
            ->pageLoadStrategy(null)
            ->acceptInsecureCerts(false)
            ->unhandledPromptBehavior(null)
            ->proxy(null);

        self::assertSame(['acceptInsecureCerts' => false], $capabilities->toArray()['alwaysMatch']);
    }
}
