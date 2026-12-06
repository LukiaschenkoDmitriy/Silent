<?php declare(strict_types=1);

namespace Tests\Command;

use PHPUnit\Framework\TestCase;
use Silent\Core\Cdp\CdpException;
use Silent\Core\Command\CDP\Browser\BrowserGetBrowserCommandLineCDP;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\CDP\CDPCommandInterface;
use Silent\Core\Command\CDP\Input\InputInsertTextCDP;
use Silent\Core\Command\CDP\Page\PageEnableCDP;
use Silent\Core\Command\CDP\Page\PageNavigateCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeAddBindingCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeEnableCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeEvaluateCDP;
use Silent\Core\Command\CDP\Runtime\RuntimeRunIfWaitingForDebuggerCDP;
use Silent\Core\Command\CDP\Target\TargetSetAutoAttachCDP;
use Silent\Core\Command\CommandInterface;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\Command\W3C\W3CCommandInterface;
use Silent\Core\Actions\Actions;
use Silent\Core\HttpExecutor\HttpExecutor;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

/** What the executors send: transformParams(normalize(command)), as HttpExecutor and CDPExecutor build it */
final class CommandSerializationTest extends TestCase
{
    private static Serializer $serializer;

    public static function setUpBeforeClass(): void
    {
        self::$serializer = (new HttpExecutor('http://localhost:1'))->serializer();
    }

    private static function params(CommandInterface $command): mixed
    {
        $skipNull = !$command instanceof W3CCommandInterface || $command->skipNullValue();

        return $command->transformParams(self::$serializer->normalize($command, 'json', $skipNull ? [AbstractObjectNormalizer::SKIP_NULL_VALUES => true] : []));
    }

    /** @return iterable<string, array{CDPCommandInterface, string, array<string, mixed>}> */
    public static function cdpCommands(): iterable
    {
        yield 'CdpCall' => [new CdpCall('Emulation.setTimezoneOverride', ['timezoneId' => 'Europe/Kyiv']), 'Emulation.setTimezoneOverride', ['timezoneId' => 'Europe/Kyiv']];
        yield 'CdpCall without params' => [new CdpCall('Network.enable'), 'Network.enable', []];
        yield 'Input.insertText' => [new InputInsertTextCDP('привіт'), 'Input.insertText', ['text' => 'привіт']];
        yield 'Page.enable' => [new PageEnableCDP(), 'Page.enable', []];
        yield 'Page.navigate' => [new PageNavigateCDP('https://example.com'), 'Page.navigate', ['url' => 'https://example.com']];
        yield 'Page.navigate with frame' => [new PageNavigateCDP('https://a.b', 'https://r.f', 'F1'), 'Page.navigate', ['url' => 'https://a.b', 'referrer' => 'https://r.f', 'frameId' => 'F1']];
        yield 'Runtime.enable' => [new RuntimeEnableCDP(), 'Runtime.enable', []];
        yield 'Runtime.addBinding' => [new RuntimeAddBindingCDP('__cb'), 'Runtime.addBinding', ['name' => '__cb']];
        yield 'Runtime.runIfWaitingForDebugger' => [new RuntimeRunIfWaitingForDebuggerCDP(), 'Runtime.runIfWaitingForDebugger', []];
        yield 'Runtime.evaluate' => [new RuntimeEvaluateCDP('1 + 1'), 'Runtime.evaluate', ['expression' => '1 + 1', 'returnByValue' => true, 'awaitPromise' => false]];
        yield 'Target.setAutoAttach' => [new TargetSetAutoAttachCDP(waitForDebuggerOnStart: true), 'Target.setAutoAttach', ['autoAttach' => true, 'waitForDebuggerOnStart' => true, 'flatten' => true]];
        yield 'Browser.getBrowserCommandLine' => [new BrowserGetBrowserCommandLineCDP(), 'Browser.getBrowserCommandLine', []];
    }

    /** @param array<string, mixed> $params */
    #[\PHPUnit\Framework\Attributes\DataProvider('cdpCommands')]
    public function testCdpCommand(CDPCommandInterface $command, string $method, array $params): void
    {
        self::assertSame($method, $command->command());
        self::assertFalse($command->webSocketCommand());
        // SendWithResultCommand needs an array
        self::assertSame($params, self::params($command));
    }

    public function testEvaluateReturnsTheValue(): void
    {
        $command = new RuntimeEvaluateCDP('x');

        self::assertSame(42, $command->transformResult(['result' => ['type' => 'number', 'value' => 42]]));
        self::assertNull($command->transformResult(['result' => ['type' => 'undefined']]));
    }

    public function testEvaluateThrowsOnScriptException(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('ReferenceError: nope is not defined');

        (new RuntimeEvaluateCDP('nope'))->transformResult([
            'result' => ['type' => 'object'],
            'exceptionDetails' => ['text' => 'Uncaught', 'exception' => ['description' => 'ReferenceError: nope is not defined']],
        ]);
    }

    public function testBrowserCommandLineReturnsArguments(): void
    {
        $command = new BrowserGetBrowserCommandLineCDP();

        self::assertSame(['--a', '--b'], $command->transformResult(['arguments' => ['--a', '--b']]));
        self::assertSame([], $command->transformResult([]));
    }

    public function testPerformActionsWithRawSources(): void
    {
        $sources = [
            ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
                ['type' => 'pointerMove', 'x' => 10, 'y' => 20, 'duration' => 0, 'origin' => 'viewport'],
            ]],
            ['type' => 'key', 'id' => 'kb', 'actions' => [['type' => 'keyDown', 'value' => 'a'], ['type' => 'keyUp', 'value' => 'a']]],
        ];
        $command = new PerformActionsCommand($sources, 'S1');

        self::assertSame('POST', $command->method());
        self::assertSame('/session/S1/actions', $command->url());
        self::assertSame(['actions' => $sources], self::params($command));
    }

    public function testPerformActionsWithBuilder(): void
    {
        $command = new PerformActionsCommand(Actions::create()->mouse()->move(10, 20)->end(), 'S1');

        self::assertSame(['actions' => [
            ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
                ['type' => 'pointerMove', 'duration' => 0, 'origin' => 'viewport', 'x' => 10, 'y' => 20],
            ]],
        ]], self::params($command));
        self::assertSame(['actions' => []], self::params(new PerformActionsCommand([], 'S1')));
    }

    public function testReleaseActions(): void
    {
        $command = new ReleaseActionsCommand('S1');

        self::assertSame('DELETE', $command->method());
        self::assertSame('/session/S1/actions', $command->url());
    }
}
