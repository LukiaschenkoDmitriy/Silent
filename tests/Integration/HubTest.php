<?php declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Cdp\CdpException;
use Silent\Core\Command\CDP\Browser\BrowserGetBrowserCommandLineCDP;
use Silent\Core\Command\CDP\Browser\BrowserGetVersionCDP;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\CDP\Input\InputInsertTextCDP;
use Silent\Core\Command\CDP\Page\PageEnableCDP;
use Silent\Core\Command\CDP\Page\PageNavigateCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeAddBindingCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeEnableCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeEvaluateCDP;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\WebDriver;
use Tests\Fixtures\Module\SpyModule\SpyModule;

/**
 * Against a running grid (SILENT_HUB, else http://localhost:4444): skipped when there is none.
 * Opens one session of its own and closes it; other sessions on the grid are never touched.
 *
 *   vendor/bin/phpunit --group hub
 *   vendor/bin/phpunit --exclude-group hub
 */
#[Group('hub')]
final class HubTest extends TestCase
{
    private const PAGE = <<<'HTML'
        <!doctype html><title>t</title>
        <input id="in" style="position:absolute;left:20px;top:20px;width:200px;height:30px">
        <script>
            window.log = [];
            for (const t of ['pointerdown', 'pointerup', 'keydown', 'keyup']) addEventListener(t, e => log.push(t + ':' + (e.key ?? e.button)), true);
        </script>
        HTML;

    private static ?WebDriver $webdriver = null;
    private static string $hub;

    public static function setUpBeforeClass(): void
    {
        self::$hub = rtrim(getenv('SILENT_HUB') ?: 'http://localhost:4444', '/');
        $status = @file_get_contents(self::$hub . '/status', false, stream_context_create(['http' => ['timeout' => 2]]));
        if ($status === false || !(json_decode($status, true)['value']['ready'] ?? false)) {
            return;
        }

        WebDriver::setHub(self::$hub);
        SpyModule::$calls = [];
        self::$webdriver = (new SessionFactory(null, self::$hub))->create(SessionFactory::chromeCapabilities(), [SpyModule::class]);
    }

    public static function tearDownAfterClass(): void
    {
        self::$webdriver?->closeSession();
        self::$webdriver = null;
    }

    protected function setUp(): void
    {
        if (self::$webdriver === null) {
            self::markTestSkipped('No ready grid at ' . self::$hub);
        }
    }

    private static function wd(): WebDriver
    {
        return self::$webdriver;
    }

    private static function openPage(): void
    {
        self::wd()->executeW3C(new NavigateToCommand('data:text/html,' . rawurlencode(self::PAGE)));
    }

    private static function evaluate(string $js): mixed
    {
        return self::wd()->devtools()->call(new RuntimeEvaluateCDP($js));
    }

    public function testSessionFactoryRunsTheModuleSteps(): void
    {
        $id = self::wd()->getSession()->sessionId;

        self::assertSame(['listeners', 'capabilities', 'before:--window-size=900,700', "after:$id"], SpyModule::$calls);
        // the switch reached the browser
        self::assertContains('--window-size=900,700', self::wd()->executeWS(new BrowserGetBrowserCommandLineCDP()));
    }

    public function testExecuteWsAndExecuteCdp(): void
    {
        $ws = self::wd()->executeWS(new BrowserGetVersionCDP());
        $http = self::wd()->executeCDP(new BrowserGetVersionCDP());

        self::assertStringStartsWith('Chrome/', $ws->product);
        self::assertSame($ws->product, $http->product);
        self::assertSame(4, self::wd()->executeCDP(new RuntimeEvaluateCDP('2 + 2')));
        self::assertSame(2, self::wd()->executeCDP(new CdpCall('Runtime.evaluate', ['expression' => '1 + 1', 'returnByValue' => true]))['result']['value']);
    }

    public function testCdpCallOverridesLastWithTheDevtoolsSession(): void
    {
        self::openPage();
        self::wd()->devtools()->call(new CdpCall('Emulation.setTimezoneOverride', ['timezoneId' => 'Asia/Tokyo']));

        self::assertSame('Asia/Tokyo', self::evaluate('Intl.DateTimeFormat().resolvedOptions().timeZone'));
    }

    public function testDevtoolsEvaluate(): void
    {
        self::openPage();

        self::assertSame(['a' => 1], self::evaluate('({a: 1})'));
        self::assertSame(5, self::wd()->devtools()->call(new RuntimeEvaluateCDP('new Promise(r => setTimeout(() => r(5), 50))', awaitPromise: true)));

        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('nope is not defined');
        self::evaluate('nope.nope');
    }

    public function testDevtoolsIsOnePerTabAndReattaches(): void
    {
        $tab = self::wd()->devtools();
        self::assertSame($tab, self::wd()->devtools());

        $tab->detach();
        $again = self::wd()->devtools();
        self::assertNotSame($tab, $again);
        self::assertTrue($again->isAttached());
        self::assertSame(self::wd()->currentWindow(), $again->targetId);
    }

    public function testDevtoolsEvents(): void
    {
        $tab = self::wd()->devtools();
        $tab->call(new PageEnableCDP());
        // a binding reaches documents loaded later only with Runtime.enable
        $tab->call(new RuntimeEnableCDP());
        $tab->call(new RuntimeAddBindingCDP('__silentTest'));

        $loaded = false;
        $calls = [];
        $a = $tab->on('Page.loadEventFired', static function () use (&$loaded): void { $loaded = true; });
        $b = $tab->on('Runtime.bindingCalled', static function (array $p) use (&$calls): void { $calls[] = $p['payload']; });

        try {
            $tab->call(new PageNavigateCDP('data:text/html,' . rawurlencode('<script>__silentTest("hi")</script>')));
            $tab->listen(10.0, static fn (): bool => $loaded && $calls !== []);

            self::assertTrue($loaded);
            self::assertSame(['hi'], $calls);
        } finally {
            $tab->off($a);
            $tab->off($b);
        }
    }

    public function testRawPerformActionsReleaseAndInsertText(): void
    {
        self::openPage();

        self::wd()->executeW3C(new PerformActionsCommand([
            ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
                ['type' => 'pointerMove', 'x' => 60, 'y' => 35, 'duration' => 0, 'origin' => 'viewport'],
                ['type' => 'pointerDown', 'button' => 0],
                ['type' => 'pointerUp', 'button' => 0],
            ]],
        ]));
        // keys are held: ReleaseActions lets them go
        self::wd()->executeW3C(new PerformActionsCommand([
            ['type' => 'key', 'id' => 'kb', 'actions' => [['type' => 'keyDown', 'value' => 'a'], ['type' => 'keyUp', 'value' => 'a'], ['type' => 'keyDown', 'value' => "\u{E008}"]]],
        ]));
        self::wd()->executeW3C(new ReleaseActionsCommand());
        self::wd()->devtools()->call(new InputInsertTextCDP('ї'));

        self::assertSame('aї', self::evaluate('document.getElementById("in").value'));
        self::assertSame(
            ['pointerdown:0', 'pointerup:0', 'keydown:a', 'keyup:a', 'keydown:Shift', 'keyup:Shift'],
            self::evaluate('log'),
        );
    }

    public function testFindSession(): void
    {
        $id = self::wd()->getSession()->sessionId;

        self::assertSame($id, WebDriver::findSession($id)?->getSession()->sessionId);
        self::assertSame($id, WebDriver::findSession(substr($id, 0, 12))?->getSession()->sessionId);
        self::assertNull(WebDriver::findSession('no-such-session'));

        $this->expectException(\RuntimeException::class);
        WebDriver::createFromSessionId('no-such-session');
    }
}
