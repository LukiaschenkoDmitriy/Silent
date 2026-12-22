<?php declare(strict_types=1);

namespace Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silent\Core\Command\Chromium\Cast\CastDesktopCommand;
use Silent\Core\Command\Chromium\Cast\CastGetSinksCommand;
use Silent\Core\Command\Chromium\Cast\CastTabCommand;
use Silent\Core\Command\Chromium\Cast\SetSinkToUserCommand;
use Silent\Core\Command\Chromium\Cast\StopCastCommand;
use Silent\Core\Command\Chromium\CDP\SendWithoutResultCommand;
use Silent\Core\Command\Chromium\CDP\SendWithResultCommand;
use Silent\Core\Command\Chromium\HeapSnapshotCommand;
use Silent\Core\Command\Chromium\Network\DeleteNetworkConditionsCommand;
use Silent\Core\Command\Chromium\Network\GetNetworkConditionsCommand;
use Silent\Core\Command\Chromium\Network\SetNetworkConditionsCommand;
use Silent\Core\Command\Chromium\Page\PageFreezeCommand;
use Silent\Core\Command\Chromium\Page\PageResumeCommand;
use Silent\Core\Command\CommandException;
use Silent\Core\Command\W3C\Alert\AlertAcceptCommand;
use Silent\Core\Command\W3C\Alert\AlertDismissCommand;
use Silent\Core\Command\W3C\Alert\AlertSendTextCommand;
use Silent\Core\Command\W3C\Alert\GetAllertTextCommand;
use Silent\Core\Command\W3C\Cookie\AddCookieCommand;
use Silent\Core\Command\W3C\Cookie\DeleteAllCookiesCommand;
use Silent\Core\Command\W3C\Cookie\DeleteCookieCommand;
use Silent\Core\Command\W3C\Cookie\GetCookieCommand;
use Silent\Core\Command\W3C\Cookie\GetCookiesCommand;
use Silent\Core\Command\W3C\Document\ExecuteAsyncScriptCommand;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Document\GetPageSourceCommand;
use Silent\Core\Command\W3C\Document\GetTitleCommand;
use Silent\Core\Command\W3C\Element\Action\ElementChangeValueCommand;
use Silent\Core\Command\W3C\Element\Action\ElementClearCommand;
use Silent\Core\Command\W3C\Element\Action\ElementClickCommand;
use Silent\Core\Command\W3C\Element\Exception\NotFoundElementException;
use Silent\Core\Command\W3C\Element\Find\FindElementCommand;
use Silent\Core\Command\W3C\Element\Find\FindElementsCommand;
use Silent\Core\Command\W3C\Element\Find\FindShadowElementCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementsInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindShadowElementInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindShadowElementsInCommand;
use Silent\Core\Command\W3C\Element\Get\GetActiveElementCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementAttributeCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementComputedLabelCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementComputedRoleCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementCSSValueCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementNameCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementPropertyCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementRectCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementTextCommand;
use Silent\Core\Command\W3C\Element\IsElementEnabledCommand;
use Silent\Core\Command\W3C\Element\IsElementSelectedCommand;
use Silent\Core\Command\W3C\Frame\SwitchToFrameCommand;
use Silent\Core\Command\W3C\Frame\SwitchToParentFrameCommand;
use Silent\Core\Command\W3C\Location\Exception\LocationNotSetException;
use Silent\Core\Command\W3C\Location\GetLocationCommand;
use Silent\Core\Command\W3C\Location\SetLocationCommand;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Silent\Core\Command\W3C\Navigation\NavigateBackCommand;
use Silent\Core\Command\W3C\Navigation\NavigateForwardCommand;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\Command\W3C\Navigation\RefreshPageCommand;
use Silent\Core\Command\W3C\Screenshots\TakeElementScreenshotCommand;
use Silent\Core\Command\W3C\Screenshots\TakeScreenshotCommand;
use Silent\Core\Command\W3C\Session\DeleteSessionCommand;
use Silent\Core\Command\W3C\StatusCommand;
use Silent\Core\Command\W3C\Timeouts\GetTimeoutsCommand;
use Silent\Core\Command\W3C\Timeouts\SetTimeoutsCommand;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\Command\W3C\Window\CloseCurrentWindowCommand;
use Silent\Core\Command\W3C\Window\CreateWindowCommand;
use Silent\Core\Command\W3C\Window\FullscreenWindowCommand;
use Silent\Core\Command\W3C\Window\GetCurrentWindowCommand;
use Silent\Core\Command\W3C\Window\GetWindowHandlesCommand;
use Silent\Core\Command\W3C\Window\GetWindowRectCommand;
use Silent\Core\Command\W3C\Window\MaximizeWindowCommand;
use Silent\Core\Command\W3C\Window\MinimizeWindowCommand;
use Silent\Core\Command\W3C\Window\SetWindowRectCommand;
use Silent\Core\Command\W3C\Window\SwitchToWindowCommand;
use Silent\Core\DTO\Capabilities\Timeouts;
use Silent\Core\DTO\Cookie\Cookie;
use Silent\Core\DTO\Element\FindConstants;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\DTO\Location\Location;
use Silent\Core\DTO\Network\NetworkConditions;
use Silent\Core\DTO\Network\NetworkPreset;
use Silent\Core\DTO\Window\WindowRect;
use Silent\Core\DTO\Window\WindowType;
use Silent\Core\HttpExecutor\HttpExecutor;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

/** Method, URL and body of the W3C and Chromium commands, built as HttpExecutor builds them */
final class W3CCommandSerializationEdgeTest extends TestCase
{
    private static Serializer $serializer;

    public static function setUpBeforeClass(): void
    {
        self::$serializer = (new HttpExecutor('http://localhost:1'))->serializer();
    }

    private static function body(W3CCommandInterface $command): string
    {
        $params = $command->transformParams(self::$serializer->normalize(
            $command,
            'json',
            $command->skipNullValue() ? [AbstractObjectNormalizer::SKIP_NULL_VALUES => true] : [],
        ));

        return (string) json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return iterable<string, array{W3CCommandInterface, string, string, string}> */
    public static function commands(): iterable
    {
        $css = FindStrategy::CSS_SELECTOR;

        yield 'status' => [new StatusCommand(), 'GET', '/status', '{}'];
        yield 'title' => [new GetTitleCommand('S'), 'GET', '/session/S/title', '{}'];
        yield 'source' => [new GetPageSourceCommand('S'), 'GET', '/session/S/source', '{}'];
        yield 'execute sync' => [new ExecuteScriptCommand('return 1', [], 'S'), 'POST', '/session/S/execute/sync', '{"script":"return 1","args":[]}'];
        yield 'execute async' => [new ExecuteAsyncScriptCommand('cb()', [1, 'a'], 'S'), 'POST', '/session/S/execute/async', '{"script":"cb()","args":[1,"a"]}'];
        yield 'delete session' => [new DeleteSessionCommand('S'), 'DELETE', '/session/S', '{}'];
        yield 'screenshot' => [new TakeScreenshotCommand('S'), 'GET', '/session/S/screenshot', '{}'];
        yield 'element screenshot' => [new TakeElementScreenshotCommand('E', 'S'), 'GET', '/session/S/element/E/screenshot', '{}'];
        yield 'selected' => [new IsElementSelectedCommand('E', 'S'), 'GET', '/session/S/element/E/selected', '{}'];
        yield 'enabled' => [new IsElementEnabledCommand('E', 'S'), 'GET', '/session/S/element/E/enabled', '{}'];
        yield 'clear' => [new ElementClearCommand('E', 'S'), 'POST', '/session/S/element/E/clear', '{}'];
        yield 'click' => [new ElementClickCommand('E', 'S'), 'POST', '/session/S/element/E/click', '{}'];
        yield 'value' => [new ElementChangeValueCommand('E', 'hi ї', 'S'), 'POST', '/session/S/element/E/value', '{"text":"hi ї"}'];
        yield 'rect of element' => [new GetElementRectCommand('E', 'S'), 'GET', '/session/S/element/E/rect', '{}'];
        yield 'attribute' => [new GetElementAttributeCommand('E', 'href', 'S'), 'GET', '/session/S/element/E/attribute/href', '{}'];
        yield 'property' => [new GetElementPropertyCommand('E', 'value', 'S'), 'GET', '/session/S/element/E/property/value', '{}'];
        yield 'css value' => [new GetElementCSSValueCommand('E', 'color', 'S'), 'GET', '/session/S/element/E/css/color', '{}'];
        yield 'text' => [new GetElementTextCommand('E', 'S'), 'GET', '/session/S/element/E/text', '{}'];
        yield 'name' => [new GetElementNameCommand('E', 'S'), 'GET', '/session/S/element/E/name', '{}'];
        yield 'role' => [new GetElementComputedRoleCommand('E', 'S'), 'GET', '/session/S/element/E/computedrole', '{}'];
        yield 'label' => [new GetElementComputedLabelCommand('E', 'S'), 'GET', '/session/S/element/E/computedlabel', '{}'];
        yield 'active' => [new GetActiveElementCommand('S'), 'GET', '/session/S/element/active', '{}'];
        yield 'find' => [new FindElementCommand($css, '#a', 'S'), 'POST', '/session/S/element', '{"using":"css selector","value":"#a"}'];
        yield 'find all' => [new FindElementsCommand(FindStrategy::XPATH, '//a', 'S'), 'POST', '/session/S/elements', '{"using":"xpath","value":"//a"}'];
        yield 'shadow' => [new FindShadowElementCommand('E', 'S'), 'GET', '/session/S/element/E/shadow', '{}'];
        yield 'find in' => [new FindElementInCommand('E', FindStrategy::TAG, 'li', 'S'), 'POST', '/session/S/element/E/element', '{"using":"tag name","value":"li"}'];
        yield 'find all in' => [new FindElementsInCommand('E', FindStrategy::TEXT, 'Go', 'S'), 'POST', '/session/S/element/E/elements', '{"using":"link text","value":"Go"}'];
        yield 'find in shadow' => [new FindShadowElementInCommand('R', $css, 'b', 'S'), 'POST', '/session/S/shadow/R/element', '{"using":"css selector","value":"b"}'];
        yield 'find all in shadow' => [new FindShadowElementsInCommand('R', FindStrategy::PARTIAL_TEXT, 'G', 'S'), 'POST', '/session/S/shadow/R/elements', '{"using":"partial link text","value":"G"}'];
        yield 'alert accept' => [new AlertAcceptCommand('S'), 'POST', '/session/S/alert/accept', '{}'];
        yield 'alert dismiss' => [new AlertDismissCommand('S'), 'POST', '/session/S/alert/dismiss', '{}'];
        yield 'alert text' => [new GetAllertTextCommand('S'), 'GET', '/session/S/alert/text', '{}'];
        yield 'alert send text' => [new AlertSendTextCommand('yes', 'S'), 'POST', '/session/S/alert/text', '{"text":"yes"}'];
        yield 'cookies' => [new GetCookiesCommand('S'), 'GET', '/session/S/cookie', '{}'];
        yield 'cookie' => [new GetCookieCommand('sid', 'S'), 'GET', '/session/S/cookie/sid', '{}'];
        yield 'delete cookie' => [new DeleteCookieCommand('sid', 'S'), 'DELETE', '/session/S/cookie/sid', '{}'];
        yield 'delete cookies' => [new DeleteAllCookiesCommand('S'), 'DELETE', '/session/S/cookie', '{}'];
        yield 'add cookie' => [new AddCookieCommand(new Cookie('a', 'b', secure: true), 'S'), 'POST', '/session/S/cookie', '{"cookie":{"name":"a","value":"b","secure":true}}'];
        yield 'url' => [new GetCurrentUrlCommand('S'), 'GET', '/session/S/url', '{}'];
        yield 'navigate' => [new NavigateToCommand('https://x.y/?a=1', 'S'), 'POST', '/session/S/url', '{"url":"https://x.y/?a=1"}'];
        yield 'back' => [new NavigateBackCommand('S'), 'POST', '/session/S/back', '{}'];
        yield 'forward' => [new NavigateForwardCommand('S'), 'POST', '/session/S/forward', '{}'];
        yield 'refresh' => [new RefreshPageCommand('S'), 'POST', '/session/S/refresh', '{}'];
        yield 'parent frame' => [new SwitchToParentFrameCommand('S'), 'POST', '/session/S/frame/parent', '{}'];
        yield 'frame by index' => [new SwitchToFrameCommand(0, 'S'), 'POST', '/session/S/frame', '{"id":0}'];
        yield 'top frame: null is kept' => [new SwitchToFrameCommand(null, 'S'), 'POST', '/session/S/frame', '{"id":null}'];
        yield 'frame by element' => [new SwitchToFrameCommand([FindConstants::ELEMENT => 'E'], 'S'), 'POST', '/session/S/frame', '{"id":{"element-6066-11e4-a52e-4f735466cecf":"E"}}'];
        yield 'timeouts' => [new GetTimeoutsCommand('S'), 'GET', '/session/S/timeouts', '{}'];
        yield 'set timeouts' => [new SetTimeoutsCommand(new Timeouts(script: 5, implicit: 0), 'S'), 'POST', '/session/S/timeouts', '{"script":5,"implicit":0}'];
        yield 'window' => [new GetCurrentWindowCommand('S'), 'GET', '/session/S/window', '{}'];
        yield 'switch window' => [new SwitchToWindowCommand('H', 'S'), 'POST', '/session/S/window', '{"handle":"H"}'];
        yield 'close window' => [new CloseCurrentWindowCommand('S'), 'DELETE', '/session/S/window', '{}'];
        yield 'handles' => [new GetWindowHandlesCommand('S'), 'GET', '/session/S/window/handles', '{}'];
        yield 'window rect' => [new GetWindowRectCommand('S'), 'GET', '/session/S/window/rect', '{}'];
        yield 'set window rect' => [new SetWindowRectCommand(new WindowRect(width: 800, height: 600), 'S'), 'POST', '/session/S/window/rect', '{"width":800,"height":600}'];
        yield 'new tab' => [new CreateWindowCommand(WindowType::TAB, 'S'), 'POST', '/session/S/window/new', '{"type":"tab"}'];
        yield 'maximize' => [new MaximizeWindowCommand('S'), 'POST', '/session/S/window/maximize', '{}'];
        yield 'minimize' => [new MinimizeWindowCommand('S'), 'POST', '/session/S/window/minimize', '{}'];
        yield 'fullscreen' => [new FullscreenWindowCommand('S'), 'POST', '/session/S/window/fullscreen', '{}'];
        yield 'location' => [new GetLocationCommand('S'), 'GET', '/session/S/location', '{}'];
        yield 'set location' => [new SetLocationCommand(new Location(50.0, 30.5, 10), 'S'), 'POST', '/session/S/location', '{"location":{"latitude":50,"longitude":30.5,"accuracy":10}}'];
        yield 'freeze' => [new PageFreezeCommand('S'), 'POST', '/session/S/goog/page/freeze', '{}'];
        yield 'resume' => [new PageResumeCommand('S'), 'POST', '/session/S/goog/page/resume', '{}'];
        yield 'sinks' => [new CastGetSinksCommand('S'), 'GET', '/session/S/goog/cast/get_sinks', '{}'];
        yield 'sink' => [new SetSinkToUserCommand('TV', 'S'), 'POST', '/session/S/goog/cast/set_sink_to_use', '{"sinkName":"TV"}'];
        yield 'cast tab' => [new CastTabCommand('TV', 'S'), 'POST', '/session/S/goog/cast/start_tab_mirroring', '{"sinkName":"TV"}'];
        yield 'cast desktop' => [new CastDesktopCommand('TV', 'S'), 'POST', '/session/S/goog/cast/start_desktop_mirroring', '{"sinkName":"TV"}'];
        yield 'stop cast' => [new StopCastCommand('TV', 'S'), 'POST', '/session/S/goog/cast/stop_casting', '{"sinkName":"TV"}'];
        yield 'network get' => [new GetNetworkConditionsCommand('S'), 'GET', '/session/S/chromium/network_conditions', '{}'];
        yield 'network delete' => [new DeleteNetworkConditionsCommand('S'), 'DELETE', '/session/S/chromium/network_conditions', '{}'];
        yield 'network preset' => [new SetNetworkConditionsCommand(NetworkPreset::Regular3G, 'S'), 'POST', '/session/S/chromium/network_conditions', '{"network_name":"Regular 3G"}'];
        yield 'network custom' => [new SetNetworkConditionsCommand(new NetworkConditions(20, 1000, 500, true), 'S'), 'POST', '/session/S/chromium/network_conditions', '{"network_conditions":{"offline":true,"latency":20,"download_throughput":1000,"upload_throughput":500}}'];
        yield 'cdp without params' => [new SendWithoutResultCommand('Network.enable', [], 'S'), 'POST', '/session/S/chromium/send_command', '{"cmd":"Network.enable","params":{}}'];
        yield 'cdp with result' => [new SendWithResultCommand('Runtime.evaluate', ['expression' => '1'], 'S'), 'POST', '/session/S/chromium/send_command_and_get_result', '{"cmd":"Runtime.evaluate","params":{"expression":"1"}}'];
        yield 'heap snapshot' => [new HeapSnapshotCommand('/nowhere', 'S'), 'GET', '/session/S/chromium/heap_snapshot', '{}'];
    }

    #[DataProvider('commands')]
    public function testMethodUrlAndBody(W3CCommandInterface $command, string $method, string $url, string $body): void
    {
        self::assertSame($method, $command->method());
        self::assertSame($url, $command->url());
        self::assertSame($body, self::body($command));
    }

    public function testSessionIdCanBeSetLater(): void
    {
        $command = new GetTitleCommand();
        $command->setSessionId('LATER');

        self::assertSame('/session/LATER/title', $command->url());
    }

    public function testDefaultResultIsTheValue(): void
    {
        self::assertSame('Title', (new GetTitleCommand('S'))->transformResult(['value' => 'Title']));
        self::assertNull((new GetTitleCommand('S'))->transformResult(['value' => null]));
        self::assertNull((new GetTitleCommand('S'))->result());
        self::assertNull((new GetTitleCommand('S'))->exception());
    }

    public function testFindResultsAreElementIds(): void
    {
        $e = FindConstants::ELEMENT;

        self::assertSame('E1', (new FindElementCommand(FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [$e => 'E1']]));
        self::assertSame(['E1', 'E2'], (new FindElementsCommand(FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [[$e => 'E1'], [$e => 'E2']]]));
        self::assertSame([], (new FindElementsCommand(FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => []]));
        self::assertSame('E3', (new FindElementInCommand('P', FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [$e => 'E3']]));
        self::assertSame(['E4'], (new FindElementsInCommand('P', FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [[$e => 'E4']]]));
        self::assertSame('E5', (new FindShadowElementInCommand('R', FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [$e => 'E5']]));
        self::assertSame(['E6'], (new FindShadowElementsInCommand('R', FindStrategy::CSS_SELECTOR, 'a', 'S'))->transformResult(['value' => [[$e => 'E6']]]));
        self::assertSame('R1', (new FindShadowElementCommand('E', 'S'))->transformResult(['value' => [FindConstants::SHADOW_ROOT => 'R1']]));
    }

    public function testCommandExceptions(): void
    {
        $find = (new FindElementCommand(FindStrategy::CSS_SELECTOR, '#missing', 'S'))->exception();
        self::assertInstanceOf(NotFoundElementException::class, $find);
        self::assertInstanceOf(CommandException::class, $find);
        self::assertSame('Failed to find an element with the given selector: #missing', $find->getMessage());

        $location = (new GetLocationCommand('S'))->exception();
        self::assertInstanceOf(LocationNotSetException::class, $location);
        self::assertStringContainsString(SetLocationCommand::class, $location->getMessage());
    }

    public function testHeapSnapshotIsWrittenToTheFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'heap');
        try {
            self::assertSame($file, (new HeapSnapshotCommand($file, 'S'))->transformResult(['value' => '{"snapshot":1}']));
            self::assertSame('{"snapshot":1}', file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }

    public function testResultClasses(): void
    {
        self::assertSame(WindowRect::class, (new MaximizeWindowCommand('S'))->result());
        self::assertSame(Cookie::class . '[]', (new GetCookiesCommand('S'))->result());
        self::assertSame(Cookie::class, (new GetCookieCommand('n', 'S'))->result());
        self::assertSame(Timeouts::class, (new GetTimeoutsCommand('S'))->result());
        self::assertSame(NetworkConditions::class, (new GetNetworkConditionsCommand('S'))->result());
        self::assertStringEndsWith('[]', (new CastGetSinksCommand('S'))->result());
    }

    // known bug: SetWindowRectCommand::transformParams returns $params["rect"] as is: an empty rect is sent as a JSON list "[]", not an object
    #[\PHPUnit\Framework\Attributes\Group('known-bug')]
    public function testEmptyWindowRectIsSentAsAnObject(): void
    {
        self::assertSame('{}', self::body(new SetWindowRectCommand(new WindowRect(), 'S')));
    }

    // known bug: SetTimeoutsCommand::transformParams returns $params["timeouts"] as is: empty Timeouts are sent as a JSON list "[]", not an object
    #[\PHPUnit\Framework\Attributes\Group('known-bug')]
    public function testEmptyTimeoutsAreSentAsAnObject(): void
    {
        self::assertSame('{}', self::body(new SetTimeoutsCommand(new Timeouts(), 'S')));
    }

    public function testNavigateKeepsTheTargetUrl(): void
    {
        self::assertSame('https://a.b', (new NavigateToCommand('https://a.b', 'S'))->getUrl());
    }
}
