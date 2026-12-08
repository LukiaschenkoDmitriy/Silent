<?php declare(strict_types=1);

namespace Tests\Core\ModuleAction;

use PHPUnit\Framework\TestCase;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\ModuleAction\ClashingModule;
use Tests\Fixtures\ModuleAction\FailingStep;
use Tests\Fixtures\ModuleAction\Greet;

final class ModuleActionsTest extends TestCase
{
    public function testDefinitionsFromTheAttributeOrTheClass(): void
    {
        $actions = ModuleActions::of([ActionModule::class, \stdClass::class]);

        self::assertSame(['action-module.failing-step', 'fixture.greet'], array_map(static fn ($d) => $d->name, $actions->all()));
        $greet = $actions->get('fixture.greet');
        self::assertSame(['Greet', 'Says hello', Greet::class, ActionModule::class], [$greet->label, $greet->description, $greet->class, $greet->module]);
        self::assertSame(['who', 'times'], array_column($greet->paramsSchema() ?? [], 'name'));

        $failing = $actions->get('action-module.failing-step');
        self::assertSame(['Failing step', 'Logs, then throws', FailingStep::class], [$failing->label, $failing->description, $failing->class]);
        self::assertNull($failing->paramsSchema());

        self::assertTrue($greet->needsModuleOn);
        self::assertFalse($failing->needsModuleOn);
    }

    public function testOutputsFromTheResultClass(): void
    {
        $actions = ModuleActions::of([ActionModule::class]);
        $outputs = $actions->get('fixture.greet')->outputs();

        self::assertSame(['text', 'times', 'names', 'extra'], array_column($outputs, 'name'));
        self::assertSame(['string', 'integer', 'list', 'object'], array_column($outputs, 'type'));
        self::assertSame('What was said', $outputs[0]['description']);
        self::assertSame('string', $outputs[2]['items']);
        self::assertSame('names', $outputs[2]['path']);
        self::assertSame([], $actions->get('action-module.failing-step')->outputs());
    }

    public function testRunReturnsTheResultAsJsonWithTheLogs(): void
    {
        $result = ModuleActions::of([ActionModule::class])->run('fixture.greet', self::createStub(WebDriverInterface::class), ['who' => 'Ann', 'times' => '2']);

        self::assertSame('fixture.greet', $result->name);
        self::assertSame(['text' => 'hello Ann hello Ann ', 'at' => '2026-01-02T03:04:05.000+00:00'], $result->result);
        self::assertSame(['greeting'], array_column($result->logs, 'message'));
        self::assertGreaterThanOrEqual(0, $result->durationMs);
    }

    public function testParamsThatDoNotFitStopItBeforeItRuns(): void
    {
        try {
            ModuleActions::of([ActionModule::class])->run('fixture.greet', self::createStub(WebDriverInterface::class), ['times' => 9]);
            self::fail('no exception');
        } catch (InvalidParamsException $e) {
            self::assertSame(['who', 'times'], array_keys($e->errors));
        }
    }

    public function testAFailureKeepsWhatWasLogged(): void
    {
        try {
            ModuleActions::of([ActionModule::class])->run('action-module.failing-step', self::createStub(WebDriverInterface::class));
            self::fail('no exception');
        } catch (ActionFailedException $e) {
            self::assertSame('action-module.failing-step failed: boom', $e->getMessage());
            self::assertSame(['about to fail'], array_column($e->logs, 'message'));
        }
    }

    public function testUnknownAndClashingNames(): void
    {
        $actions = ModuleActions::of([ActionModule::class, ClashingModule::class]);

        self::assertCount(2, $actions->all());
        self::assertArrayHasKey(ClashingModule::class, $actions->errors());
        self::assertStringContainsString('"fixture.greet"', $actions->errors()[ClashingModule::class]);
        self::assertNull($actions->find('nope'));
        $this->expectException(\OutOfBoundsException::class);
        $actions->get('nope');
    }
}
