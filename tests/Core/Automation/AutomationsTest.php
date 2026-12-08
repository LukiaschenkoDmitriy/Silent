<?php declare(strict_types=1);

namespace Tests\Core\Automation;

use PHPUnit\Framework\TestCase;
use Silent\Core\Automation\AutomationFailedException;
use Silent\Core\Automation\Automations;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\Automation\AutomationModule;
use Tests\Fixtures\Automation\ClashingModule;
use Tests\Fixtures\Automation\FailingStep;
use Tests\Fixtures\Automation\Greet;

final class AutomationsTest extends TestCase
{
    public function testDefinitionsFromTheAttributeOrTheClass(): void
    {
        $automations = Automations::of([AutomationModule::class, \stdClass::class]);

        self::assertSame(['automation-module.failing-step', 'fixture.greet'], array_map(static fn ($d) => $d->name, $automations->all()));
        $greet = $automations->get('fixture.greet');
        self::assertSame(['Greet', 'Says hello', Greet::class, AutomationModule::class], [$greet->label, $greet->description, $greet->class, $greet->module]);
        self::assertSame(['who', 'times'], array_column($greet->paramsSchema() ?? [], 'name'));

        $failing = $automations->get('automation-module.failing-step');
        self::assertSame(['Failing step', 'Logs, then throws', FailingStep::class], [$failing->label, $failing->description, $failing->class]);
        self::assertNull($failing->paramsSchema());

        self::assertTrue($greet->needsModuleOn);
        self::assertFalse($failing->needsModuleOn);
    }

    public function testOutputsFromTheResultClass(): void
    {
        $automations = Automations::of([AutomationModule::class]);
        $outputs = $automations->get('fixture.greet')->outputs();

        self::assertSame(['text', 'times', 'names', 'extra'], array_column($outputs, 'name'));
        self::assertSame(['string', 'integer', 'list', 'object'], array_column($outputs, 'type'));
        self::assertSame('What was said', $outputs[0]['description']);
        self::assertSame('string', $outputs[2]['items']);
        self::assertSame('names', $outputs[2]['path']);
        self::assertSame([], $automations->get('automation-module.failing-step')->outputs());
    }

    public function testRunReturnsTheResultAsJsonWithTheLogs(): void
    {
        $result = Automations::of([AutomationModule::class])->run('fixture.greet', self::createStub(WebDriverInterface::class), ['who' => 'Ann', 'times' => '2']);

        self::assertSame('fixture.greet', $result->name);
        self::assertSame(['text' => 'hello Ann hello Ann ', 'at' => '2026-01-02T03:04:05.000+00:00'], $result->result);
        self::assertSame(['greeting'], array_column($result->logs, 'message'));
        self::assertGreaterThanOrEqual(0, $result->durationMs);
    }

    public function testParamsThatDoNotFitStopItBeforeItRuns(): void
    {
        try {
            Automations::of([AutomationModule::class])->run('fixture.greet', self::createStub(WebDriverInterface::class), ['times' => 9]);
            self::fail('no exception');
        } catch (InvalidParamsException $e) {
            self::assertSame(['who', 'times'], array_keys($e->errors));
        }
    }

    public function testAFailureKeepsWhatWasLogged(): void
    {
        try {
            Automations::of([AutomationModule::class])->run('automation-module.failing-step', self::createStub(WebDriverInterface::class));
            self::fail('no exception');
        } catch (AutomationFailedException $e) {
            self::assertSame('automation-module.failing-step failed: boom', $e->getMessage());
            self::assertSame(['about to fail'], array_column($e->logs, 'message'));
        }
    }

    public function testUnknownAndClashingNames(): void
    {
        $automations = Automations::of([AutomationModule::class, ClashingModule::class]);

        self::assertCount(2, $automations->all());
        self::assertArrayHasKey(ClashingModule::class, $automations->errors());
        self::assertStringContainsString('"fixture.greet"', $automations->errors()[ClashingModule::class]);
        self::assertNull($automations->find('nope'));
        $this->expectException(\OutOfBoundsException::class);
        $automations->get('nope');
    }
}
