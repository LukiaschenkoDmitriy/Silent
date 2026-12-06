<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Command\W3C\Session\NewSessionCommand;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeFeatures;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Chrome\ChromeSwitches;
use Silent\Core\DTO\Capabilities\Enum\BrowserName;
use Silent\Core\DTO\Capabilities\Enum\PageLoadStrategy;
use Silent\Core\HttpExecutor\HttpExecutor;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;

final class CapabilitiesTest extends TestCase
{
    public function testArgs(): void
    {
        $options = (new ChromeOptions())
            ->arg(ChromeSwitches::WindowSize, '1920', '1080')
            ->arg('--headless')
            ->arg('lang=uk')
            ->arg(ChromeSwitches::WindowSize, '800', '600');

        // a switch set again keeps its place; one without a value has no "="
        self::assertSame(['--window-size=800,600', '--headless', '--lang=uk'], $options->getArgs());
        self::assertTrue($options->hasArg('--lang'));
        self::assertSame(['uk'], $options->argValues('lang'));

        $options->removeArg('--headless');
        self::assertSame(['--window-size=800,600', '--lang=uk'], $options->getArgs());
    }

    public function testFeaturesAddUp(): void
    {
        $options = (new ChromeOptions())
            ->enableFeature(ChromeFeatures::AcceptCHFrame)
            ->arg('--enable-features=A,B')
            ->disableFeature('AutomationControlled', 'B')
            ->arg('--disable-features', 'C');

        self::assertSame(['AcceptCHFrame', 'A'], $options->enabledFeatures());
        self::assertSame(['--enable-features=AcceptCHFrame,A', '--disable-features=AutomationControlled,B,C'], $options->getArgs());
    }

    public function testChromeOptionsArray(): void
    {
        $options = (new ChromeOptions())
            ->arg('--headless')
            ->pref('intl.accept_languages', 'uk')
            ->excludeSwitch('--enable-automation', 'enable-automation')
            ->experimental('mobileEmulation', ['deviceName' => 'Pixel 7']);

        self::assertSame([
            'args' => ['--headless'],
            'excludeSwitches' => ['enable-automation'],
            'prefs' => ['intl.accept_languages' => 'uk'],
            'mobileEmulation' => ['deviceName' => 'Pixel 7'],
        ], $options->toArray());
        self::assertTrue((new ChromeOptions())->isEmpty());
    }

    public function testDeprecatedSetters(): void
    {
        $options = new ChromeOptions();
        $options->setSwitch(ChromeSwitches::WindowSize, ['900,700']);
        $options->setFeature(ChromeFeatures::AcceptCHFrame);
        $options->setBinary('/usr/bin/google-chrome');

        self::assertSame(['--window-size=900,700', '--enable-features=AcceptCHFrame'], $options->getArgs());
        self::assertSame('/usr/bin/google-chrome', $options->binary);
    }

    public function testCapabilities(): void
    {
        $capabilities = Capabilities::chrome('156')
            ->pageLoadStrategy(PageLoadStrategy::EAGER)
            ->acceptInsecureCerts()
            ->timeouts(pageLoad: 60000)
            ->set('se:name', 'checkout')
            ->firstMatch(fn (CapabilityMatch $m) => $m->platformName(null)->browserVersion('155'));
        $capabilities->chromeOptions()->arg('--headless');

        self::assertSame('checkout', $capabilities->get('se:name'));
        self::assertSame([
            'alwaysMatch' => [
                'browserName' => 'chrome',
                'browserVersion' => '156',
                'pageLoadStrategy' => 'eager',
                'acceptInsecureCerts' => true,
                'timeouts' => ['pageLoad' => 60000],
                'goog:chromeOptions' => ['args' => ['--headless']],
                'se:name' => 'checkout',
            ],
            'firstMatch' => [['browserVersion' => '155']],
        ], $capabilities->toArray());
    }

    public function testOtherBrowserHasNoChromeOptions(): void
    {
        self::assertSame(['alwaysMatch' => ['browserName' => 'firefox']], Capabilities::create(BrowserName::FIREFOX)->toArray());
    }

    public function testNewSessionPayload(): void
    {
        $serializer = (new HttpExecutor('http://localhost:1'))->serializer();
        $command = new NewSessionCommand(Capabilities::chrome('156'));
        $command->capabilities->chromeOptions()->arg(ChromeSwitches::WindowSize, '900', '700');
        $empty = new NewSessionCommand(new Capabilities(new CapabilityMatch(null, null)));

        $json = static fn (NewSessionCommand $c): string => json_encode($c->transformParams($serializer->normalize($c, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true])));

        self::assertSame('{"capabilities":{"alwaysMatch":{"browserName":"chrome","browserVersion":"156","goog:chromeOptions":{"args":["--window-size=900,700"]}}}}', $json($command));
        self::assertSame('{"capabilities":{"alwaysMatch":{}}}', $json($empty));
    }
}
