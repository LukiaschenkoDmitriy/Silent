<?php declare(strict_types=1);

namespace Tests\Scope;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Actions\Actions;
use Silent\Core\Command\Chromium\CDP\SendWithoutResultCommand;
use Silent\Core\Command\Chromium\CDP\SendWithResultCommand;
use Silent\Core\Command\CDP\Browser\BrowserGetVersionCDP;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\W3C\Screenshots\TakeElementScreenshotCommand;
use Silent\Core\Command\W3C\Screenshots\TakeScreenshotCommand;
use Silent\Core\Command\WebSocket\Browser\BrowserAddMockCameraCDP;
use Silent\Core\DTO\CDP\Browser\BrowserVersion;
use Silent\Core\DTO\Capabilities\Timeouts;
use Silent\Core\DTO\Cookie\Cookie;
use Silent\Core\DTO\Location\Location;
use Silent\Core\DTO\Network\NetworkPreset;
use Silent\Core\DTO\Session\Session;
use Silent\Core\DTO\Window\WindowRect;
use Silent\Core\DTO\Window\WindowType;
use Silent\Core\Scope\Scope;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ElementSearch\RecordingExecutor;

/** Every scope over a recording executor: the requests it would send, no browser */
final class ScopeEdgeTest extends TestCase
{
    private RecordingExecutor $executor;
    private ?string $file = null;

    protected function tearDown(): void
    {
        if ($this->file !== null) {
            @unlink($this->file);
        }
    }

    private function scope(?\Closure $answer = null): Scope
    {
        $this->executor = new RecordingExecutor($answer ?? static fn (): mixed => null);
        $webdriver = self::createStub(WebDriverInterface::class);
        $webdriver->method('getExecutor')->willReturn($this->executor);
        $webdriver->method('getSession')->willReturn(new Session(sessionId: 'S'));

        return new Scope($webdriver);
    }

    public function testEveryScopeKnowsTheSession(): void
    {
        $scope = $this->scope();

        foreach ([$scope, $scope->alert, $scope->element->find, $scope->element->get, $scope->chromium->cast, $scope->chromium->page] as $part) {
            self::assertSame('S', $part->getSessionId());
            self::assertSame($this->executor, $part->getExecutor());
        }
    }

    public function testW3CRequests(): void
    {
        $scope = $this->scope();

        $scope->actions->performActions(Actions::create()->mouse()->click()->end());
        $scope->actions->releaseActions();
        $scope->alert->accept();
        $scope->alert->dismiss();
        $scope->alert->sendText('ok');
        $scope->cookie->add(new Cookie('a', 'b'));
        $scope->cookie->delete('a');
        $scope->cookie->clear();
        $scope->frame->switchTo(null);
        $scope->frame->switchToParent();
        $scope->location->setLocation(new Location(1, 2));
        $scope->navigation->to('https://a.b');
        $scope->navigation->back();
        $scope->navigation->forward();
        $scope->navigation->refresh();
        $scope->timeout->set(new Timeouts(implicit: 0));
        $scope->window->closeCurrent();
        $scope->window->switchTo('H');
        $scope->element->click('E');
        $scope->element->clearValue('E');
        $scope->element->changeValue('E', 'x');

        self::assertSame([
            'POST /session/S/actions',
            'DELETE /session/S/actions',
            'POST /session/S/alert/accept',
            'POST /session/S/alert/dismiss',
            'POST /session/S/alert/text',
            'POST /session/S/cookie',
            'DELETE /session/S/cookie/a',
            'DELETE /session/S/cookie',
            'POST /session/S/frame',
            'POST /session/S/frame/parent',
            'POST /session/S/location',
            'POST /session/S/url',
            'POST /session/S/back',
            'POST /session/S/forward',
            'POST /session/S/refresh',
            'POST /session/S/timeouts',
            'DELETE /session/S/window',
            'POST /session/S/window',
            'POST /session/S/element/E/click',
            'POST /session/S/element/E/clear',
            'POST /session/S/element/E/value',
        ], $this->executor->requests());
    }

    public function testAnswersAreReturned(): void
    {
        $scope = $this->scope(static fn ($c): mixed => match (true) {
            str_ends_with($c->url(), '/window/handles') => ['H1', 'H2'],
            str_ends_with($c->url(), '/window/rect'), str_ends_with($c->url(), '/maximize') => new WindowRect(0, 0, 10, 10),
            str_ends_with($c->url(), '/cookie') => [],
            default => 'v',
        });

        self::assertSame(['H1', 'H2'], $scope->window->getHandles());
        self::assertSame(10, $scope->window->getRect()->width);
        self::assertSame(10, $scope->window->maximize()->width);
        self::assertSame(10, $scope->window->setRect(new WindowRect(width: 10))->width);
        self::assertSame([], $scope->cookie->all());
        self::assertSame('v', $scope->alert->get());
        self::assertSame('v', $scope->document->getTitle());
        self::assertSame('v', $scope->document->getPageSource());
        self::assertSame('v', $scope->navigation->currentUrl());
        self::assertSame('v', $scope->window->getCurrent());
        self::assertSame('v', $scope->element->get->activeElement());
    }

    public function testScriptsFromFilesAndStrings(): void
    {
        $scope = $this->scope(static fn ($c): mixed => $c->script);

        self::assertSame('return 1 + 1;', $scope->document->drySyncScript('return 1 + 1;'));
        self::assertSame('done()', $scope->document->dryAsyncScript('done()', [1]));
        self::assertStringContainsString("console.log('x');", $scope->document->syncScript(__DIR__ . '/../Builder/script.js', ['param1' => 'x', 'param2' => ['url' => 'u']]));
        $scope->document->asyncScript(__DIR__ . '/../Builder/script.js', ['param1' => 'x', 'param2' => ['url' => 'u']], ['arg']);

        self::assertSame(['POST /session/S/execute/sync', 'POST /session/S/execute/async', 'POST /session/S/execute/sync', 'POST /session/S/execute/async'], $this->executor->requests());
        self::assertSame(['arg'], $this->executor->commands[3]->args);
    }

    public function testScriptFromAMissingFileSendsNothing(): void
    {
        $scope = $this->scope();

        try {
            $scope->document->syncScript('/nonexistent.js');
            self::fail('a missing template');
        } catch (\InvalidArgumentException) {
        }
        self::assertSame([], $this->executor->commands);
    }

    public function testScreenshotsAreDecodedToTheFile(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'shot');
        $scope = $this->scope(static fn ($c): mixed => $c instanceof TakeScreenshotCommand || $c instanceof TakeElementScreenshotCommand ? base64_encode("\x89PNG") : null);

        $scope->screenshot->screenshot($this->file);
        self::assertSame("\x89PNG", file_get_contents($this->file));

        $scope->screenshot->screenshotElement('E', $this->file);
        self::assertSame('GET /session/S/element/E/screenshot', $this->executor->requests()[1]);
    }

    // known bug: W3CScreenshotScope::screenshot (src/Core/Scope/W3C/W3CScreenshotScope.php:12) writes base64_decode(..., true) as is: an answer that is not base64 gives an empty file, no error
    #[Group('known-bug')]
    public function testAScreenshotThatIsNotBase64IsAnError(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'shot');
        $scope = $this->scope(static fn (): mixed => '*** not base64 ***');

        $this->expectException(\Throwable::class);

        $scope->screenshot->screenshot($this->file);
    }

    public function testChromiumRequests(): void
    {
        $scope = $this->scope();

        $scope->chromium->cast->desktop('TV');
        $scope->chromium->cast->tab('TV');
        $scope->chromium->cast->setSink('TV');
        $scope->chromium->cast->stop('TV');
        $scope->chromium->network->setConditions(NetworkPreset::DSL);
        $scope->chromium->network->deleteConditions();
        $scope->chromium->page->freeze();
        $scope->chromium->page->resume();

        self::assertSame([
            'POST /session/S/goog/cast/start_desktop_mirroring',
            'POST /session/S/goog/cast/start_tab_mirroring',
            'POST /session/S/goog/cast/set_sink_to_use',
            'POST /session/S/goog/cast/stop_casting',
            'POST /session/S/chromium/network_conditions',
            'DELETE /session/S/chromium/network_conditions',
            'POST /session/S/goog/page/freeze',
            'POST /session/S/goog/page/resume',
        ], $this->executor->requests());
    }

    public function testCdpOverHttp(): void
    {
        $scope = $this->scope(static fn ($c): mixed => $c instanceof SendWithResultCommand && $c->cmd === 'Browser.getVersion'
            ? ['protocolVersion' => '1.3', 'product' => 'Chrome/1', 'revision' => 'r', 'userAgent' => 'UA', 'jsVersion' => 'j']
            : ['echo' => $c->params]);

        self::assertNull($scope->chromium->cdp->sendWithoutResult(new CdpCall('Network.enable')));
        self::assertInstanceOf(SendWithoutResultCommand::class, $this->executor->commands[0]);
        self::assertSame(['echo' => ['a' => 1]], $scope->chromium->cdp->send(new CdpCall('X.y', ['a' => 1])));

        $version = $scope->chromium->cdp->send(new BrowserGetVersionCDP());
        self::assertInstanceOf(BrowserVersion::class, $version);
        self::assertSame('Chrome/1', $version->product);
    }

    public function testWebSocketOnlyCdpCommandIsRefused(): void
    {
        $scope = $this->scope();

        try {
            $scope->chromium->cdp->send(new BrowserAddMockCameraCDP('cam'));
            self::fail('a WebSocket-only command over HTTP');
        } catch (\Exception $e) {
            self::assertStringContainsString('only available for webscoket connection', $e->getMessage());
        }
        self::assertSame([], $this->executor->commands);
    }

    // known bug: CDPExecutor::execute (src/Core/CDPExecutor/CDPExecutor.php:15) names static::class (CDPExecutor) in the error instead of the refused command
    #[Group('known-bug')]
    public function testTheRefusedCdpCommandIsNamed(): void
    {
        $this->expectExceptionMessage('Browser.addMockCamera');

        $this->scope()->chromium->cdp->send(new BrowserAddMockCameraCDP('cam'));
    }
}
