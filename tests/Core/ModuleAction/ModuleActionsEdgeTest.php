<?php declare(strict_types=1);

namespace Tests\Core\ModuleAction;

use PHPUnit\Framework\TestCase;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionDefinition;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ActionResult;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\ModuleAction\ResultSchema;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\ModuleAction\EdgeActionModule;
use Tests\Fixtures\ModuleAction\ExportResult;
use Tests\Fixtures\ModuleAction\Greet;
use Tests\Fixtures\ModuleAction\NotAnActionModule;
use Tests\Fixtures\ModuleAction\PlainStep;
use Tests\Fixtures\ModuleAction\Replay;
use Tests\Fixtures\ModuleAction\TwiceModule;

/** ModuleActions: definitions, run, stop, await, running, export of results */
final class ModuleActionsEdgeTest extends TestCase
{
    protected function setUp(): void
    {
        Replay::$states = [];
        Replay::$stopFails = false;
    }

    private function driver(): WebDriverInterface
    {
        return self::createStub(WebDriverInterface::class);
    }

    public function testADefinitionWithoutTheAttribute(): void
    {
        $plain = ModuleActions::of([EdgeActionModule::class])->get('edge-action-module.plain-step');

        self::assertSame(['Plain step', 'Takes its params as given, on two lines', PlainStep::class, EdgeActionModule::class], [$plain->label, $plain->description, $plain->class, $plain->module]);
        self::assertFalse($plain->stoppable);
        self::assertFalse($plain->awaitable);
        self::assertFalse($plain->needsModuleOn);
        self::assertNull($plain->paramsClass());
        self::assertNull($plain->paramsSchema());
        self::assertNull($plain->ui());
        self::assertNull($plain->status('s1'), 'not stoppable: no status');
        self::assertInstanceOf(PlainStep::class, $plain->create());
    }

    public function testAnAwaitableActionIsStoppable(): void
    {
        $replay = ModuleActions::of([EdgeActionModule::class])->get('fixture.replay');

        self::assertTrue($replay->awaitable);
        self::assertTrue($replay->stoppable);
        self::assertSame('Ends by itself (awaitable): its state in a static, by session', $replay->description, 'no description on the attribute: the doc comment of the class');
    }

    public function testNamesSortedAndErrorsByModule(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class, NotAnActionModule::class, TwiceModule::class, \stdClass::class, 'No\Such\Module']);

        self::assertSame(['edge-action-module.plain-step', 'fixture.export', 'fixture.replay', 'fixture.unstable'], array_map(static fn (ActionDefinition $d): string => $d->name, $actions->all()));
        self::assertSame([NotAnActionModule::class, TwiceModule::class], array_keys($actions->errors()), 'not a module: left out quietly');
        self::assertStringContainsString('does not extend', $actions->errors()[NotAnActionModule::class]);
        self::assertStringContainsString('"fixture.replay"', $actions->errors()[TwiceModule::class]);
        self::assertNull($actions->find('twice-module.plain-step'), 'a module with an error adds none of its actions');
    }

    public function testNoActionsAtAll(): void
    {
        $actions = ModuleActions::of([]);

        self::assertSame([], $actions->all());
        self::assertSame([], $actions->running('s1'));
        self::assertSame([], $actions->ui('s1'));
        $this->expectExceptionMessage('No action "x"');
        $actions->get('x');
    }

    public function testDefinitionOfANonAction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ActionDefinition::of(\stdClass::class, ActionModule::class);
    }

    public function testNameHelpers(): void
    {
        self::assertSame('a-b-test', ActionDefinition::kebab('ABTest'));
        self::assertSame('action-replay', ActionDefinition::kebab('ActionReplay'));
        self::assertSame('Greet', ActionDefinition::short(Greet::class));
        self::assertSame('Plain', ActionDefinition::short('Plain'));
        self::assertSame('', ActionDefinition::docSummary(ActionModule::class));
    }

    public function testRunWithFreeFormParams(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        $definition = $actions->get('edge-action-module.plain-step');

        $result = $actions->run($definition, $this->driver(), ['any' => [1, 2]], new ActionContext('s9'));
        self::assertSame(['any' => [1, 2]], $result->result);
        self::assertSame(['session s9'], array_column($result->logs, 'message'));
        self::assertSame('edge-action-module.plain-step', $result->name);

        self::assertSame('a string', ModuleActions::execute($definition, $this->driver(), 'a string')->result);
        self::assertSame(['session none'], array_column(ModuleActions::execute($definition, $this->driver())->logs, 'message'));
    }

    public function testParamsOfAWrongShapeStopIt(): void
    {
        $this->expectException(InvalidParamsException::class);
        ModuleActions::of([ActionModule::class])->run('fixture.greet', $this->driver(), ['Ann', 2]);
    }

    public function testAnErrorOfPhpIsAFailureToo(): void
    {
        try {
            ModuleActions::of([EdgeActionModule::class])->run('fixture.unstable', $this->driver());
            self::fail('no exception');
        } catch (ActionFailedException $e) {
            self::assertSame('fixture.unstable failed: wrong type', $e->getMessage());
            self::assertInstanceOf(\TypeError::class, $e->getPrevious());
            self::assertSame('fixture.unstable', $e->name);
            self::assertSame([], $e->logs);
            self::assertGreaterThanOrEqual(0, $e->durationMs);
        }
    }

    public function testTheResultAsJson(): void
    {
        $result = ModuleActions::of([EdgeActionModule::class])->run('fixture.export', $this->driver())->result;

        self::assertSame([
            'priority' => 2,
            'shade' => 'Dark',
            'object' => ['name' => 'n', 'when' => '2026-05-06T07:08:09.123+00:00'],
            'closure' => null,
            'inf' => null,
            'nan' => null,
            'float' => 1.5,
            'json' => ['priority' => 1],
            'list' => ['Light', null, true],
        ], $result);
        self::assertNotFalse(json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function testExportStopsDeepValues(): void
    {
        $deep = 'bottom';
        for ($i = 0; $i < 40; $i++) {
            $deep = [$deep];
        }
        $exported = ActionResult::export($deep);
        for ($depth = 0; is_array($exported); $depth++) {
            $exported = $exported[0];
        }

        self::assertNull($exported);
        self::assertSame(33, $depth);
        self::assertNull(ActionResult::export(fopen('php://memory', 'r')), 'a resource');
    }

    public function testStopAnAwaitableAction(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        $actions->run('fixture.replay', $this->driver(), null, new ActionContext('s1'));

        $result = $actions->stop('fixture.replay', 's1');
        self::assertNull($result->result);
        self::assertSame(['stopping replay'], array_column($result->logs, 'message'));
        self::assertSame('failed', $actions->get('fixture.replay')->status('s1')?->state);

        $this->expectException(ActionFailedException::class);
        $this->expectExceptionMessage('does not run in session s1');
        $actions->stop('fixture.replay', 's1');
    }

    public function testAStopThatThrowsKeepsItsLogs(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        $actions->run('fixture.replay', $this->driver(), null, new ActionContext('s1'));
        Replay::$stopFails = true;

        try {
            $actions->stop('fixture.replay', 's1', new ActionContext('s1'));
            self::fail('no exception');
        } catch (ActionFailedException $e) {
            self::assertSame('fixture.replay failed: cannot stop', $e->getMessage());
            self::assertSame(['stopping replay'], array_column($e->logs, 'message'));
        }
    }

    public function testStopWhenTheStatusThrows(): void
    {
        $this->expectException(ActionFailedException::class);
        $this->expectExceptionMessage('state file unreadable');
        ModuleActions::of([EdgeActionModule::class])->stop('fixture.unstable', 's1');
    }

    public function testStopOfAnActionThatIsNotStoppable(): void
    {
        $this->expectExceptionMessage('cannot be stopped');
        ModuleActions::of([EdgeActionModule::class])->stop('edge-action-module.plain-step', 's1');
    }

    public function testRunningLeavesOutAStatusThatThrows(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        $actions->run('fixture.replay', $this->driver(), null, new ActionContext('s1'));

        self::assertSame([['action' => 'fixture.replay', 'label' => 'Replay', 'module' => EdgeActionModule::class, 'since' => 2000, 'info' => ['done' => 3, 'total' => 10, 'name' => 'login']]], $actions->running('s1'));
        Replay::$states['s1'] = ActionStatus::finished(2000, 2001);
        self::assertSame([], $actions->running('s1'), 'ended: not running');
    }

    public function testAwaitWhatNeverRan(): void
    {
        self::assertNull(ModuleActions::of([EdgeActionModule::class])->await('fixture.replay', 'nowhere', 1, null, 1));
        self::assertNull(ModuleActions::of([EdgeActionModule::class])->await('edge-action-module.plain-step', 's1'), 'not stoppable: no status');
    }

    public function testAwaitGivesUpAfterTheTimeout(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        $actions->run('fixture.replay', $this->driver(), null, new ActionContext('s1'));
        $ticks = [];

        try {
            $actions->await('fixture.replay', 's1', 0.02, function (ActionStatus $status) use (&$ticks): void {
                $ticks[] = $status->state;
            }, 1);
            self::fail('no timeout');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('fixture.replay still runs after', $e->getMessage());
        }
        self::assertNotEmpty($ticks);
        self::assertSame(['running'], array_unique($ticks));
    }

    public function testAwaitAFailure(): void
    {
        $actions = ModuleActions::of([EdgeActionModule::class]);
        Replay::$states['s1'] = ActionStatus::failed(1, 2, 'boom');

        $status = $actions->await($actions->get('fixture.replay'), 's1');
        self::assertSame(['failed', 'boom'], [$status?->state, $status?->error]);
    }

    public function testActionStatus(): void
    {
        $running = ActionStatus::running(10, ['a' => 1]);
        self::assertTrue($running->isRunning());
        self::assertSame(['state' => 'running', 'since' => 10, 'endedAt' => null, 'info' => ['a' => 1], 'result' => null, 'error' => null], $running->toArray());

        $finished = ActionStatus::finished(10, 20, ['when' => new \DateTimeImmutable('2026-01-01T00:00:00Z')]);
        self::assertFalse($finished->isRunning());
        self::assertSame(['when' => '2026-01-01T00:00:00.000+00:00'], $finished->toArray()['result']);
        self::assertSame('e', ActionStatus::failed(1, 2, 'e')->toArray()['error']);

        $this->expectException(\InvalidArgumentException::class);
        new ActionStatus('paused', 1);
    }

    public function testActionContext(): void
    {
        $told = [];
        $context = new ActionContext('s1', function (string $line) use (&$told): void {
            $told[] = $line;
        });
        $context->log('one');
        $context->log('two');

        self::assertSame(['one', 'two'], $told);
        self::assertSame(['one', 'two'], array_column($context->logs(), 'message'));
        self::assertGreaterThanOrEqual(0, $context->logs()[0]['t']);
        self::assertSame('s1', $context->sessionId);
        self::assertSame([], (new ActionContext())->logs());
    }

    public function testParamsOfAnAction(): void
    {
        $greet = new Greet();
        $greet->setParams(['who' => 'A']);
        self::assertSame(['who' => 'A'], $greet->getParams());
        self::assertSame($greet->params(), $greet->params());
        $greet->setParams(['who' => 'B']);
        self::assertSame('B', $greet->params()->who);

        $plain = new PlainStep();
        self::assertNull($plain->params());
        self::assertNull(PlainStep::status('s1'));
        $this->expectException(\LogicException::class);
        PlainStep::stop('s1', new ActionContext());
    }

    public function testResultSchemaOfEveryKind(): void
    {
        $outputs = [];
        foreach (ResultSchema::describe(ExportResult::class) as $output) {
            $outputs[$output['name']] = $output;
        }

        self::assertArrayNotHasKey('ignored', $outputs, 'static');
        self::assertArrayNotHasKey('hidden', $outputs, 'not public');
        self::assertSame(['integer', 'Set after the constructor'], [$outputs['count']['type'], $outputs['count']['description']]);
        self::assertSame(['list', 'integer'], [$outputs['scores']['type'], $outputs['scores']['items']], 'array<string, int> is taken for a list');
        self::assertSame(['list', 'any'], [$outputs['children']['type'], $outputs['children']['items']]);
        self::assertSame('object', $outputs['meta']['type']);
        self::assertSame('any', $outputs['id']['type'], 'two types');
        self::assertSame(['boolean', 'Whether it worked'], [$outputs['ok']['type'], $outputs['ok']['description']]);
        self::assertSame(['list', 'number'], [$outputs['weights']['type'], $outputs['weights']['items']]);
        self::assertSame('number', $outputs['ratio']['type']);
        self::assertSame(['any', null], [$outputs['anything']['type'], $outputs['anything']['description']]);
        self::assertSame(['Ratio', 'ratio'], [$outputs['ratio']['label'], $outputs['ratio']['path']]);
    }
}
