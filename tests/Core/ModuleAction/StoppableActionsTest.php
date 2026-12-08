<?php declare(strict_types=1);

namespace Tests\Core\ModuleAction;

use PHPUnit\Framework\TestCase;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\ModuleAction\Ui;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ModuleAction\ActionModule;
use Tests\Fixtures\ModuleAction\StoppableModule;
use Tests\Fixtures\ModuleAction\Ticker;

final class StoppableActionsTest extends TestCase
{
    protected function setUp(): void
    {
        Ticker::$states = [];
    }

    public function testRunningThenStopped(): void
    {
        $actions = ModuleActions::of([StoppableModule::class, ActionModule::class]);
        self::assertTrue($actions->get('fixture.ticker')->stoppable);
        self::assertFalse($actions->get('fixture.greet')->stoppable);
        self::assertSame([], $actions->running('s1'));

        $actions->run('fixture.ticker', $this->createStub(WebDriverInterface::class), null, new ActionContext('s1'));
        $running = $actions->running('s1');
        self::assertSame(['fixture.ticker'], array_column($running, 'action'));
        self::assertSame(['name' => 'tick'], $running[0]['info']);
        self::assertSame([], $actions->running('s2'));

        $result = $actions->stop('fixture.ticker', 's1');
        self::assertSame(['ticks' => 10], $result->result);
        self::assertSame(['stopping'], array_column($result->logs, 'message'));
        self::assertSame([], $actions->running('s1'));
    }

    public function testStopWhatDoesNotRun(): void
    {
        $actions = ModuleActions::of([StoppableModule::class, ActionModule::class]);

        $this->expectException(ActionFailedException::class);
        $actions->stop('fixture.ticker', 's1');
    }

    public function testStopAnActionThatCannotStop(): void
    {
        $this->expectException(ActionFailedException::class);
        ModuleActions::of([ActionModule::class])->stop('fixture.greet', 's1');
    }

    public function testUiOfTheState(): void
    {
        $actions = ModuleActions::of([StoppableModule::class]);
        self::assertSame([], $actions->ui('s1'));

        $actions->run('fixture.ticker', $this->createStub(WebDriverInterface::class), null, new ActionContext('s1'));
        $ui = $actions->ui('s1');
        self::assertSame(['frame', 'badge', 'button', 'badge'], array_column($ui, 'type'));
        self::assertSame('● Ticker {timer} · tick', $ui[1]['text']);
        self::assertSame(['fixture.ticker', 1000], [$ui[2]['action'], $ui[2]['since']]);
        self::assertSame('stop', $ui[2]['calls']);
        self::assertSame(['TICK'], array_column($actions->ui('s1', [Ui::LIST]), 'text'));

        $actions->stop('fixture.ticker', 's1');
        self::assertSame(['Done: 10 ticks'], array_column($actions->ui('s1', null, 1012), 'text'));
        self::assertSame([], $actions->ui('s1', null, 1020));
    }

    public function testTheVocabularyIsChecked(): void
    {
        foreach ([
            fn () => Ui::make()->badge('nowhere', 'x'),
            fn () => Ui::make()->badge(Ui::VIEWER, 'x', tone: 'pink'),
            fn () => Ui::make()->badge(Ui::VIEWER, 'x', icon: 'skull'),
            fn () => Ui::make()->badge(Ui::VIEWER, 'x', when: 'sometimes'),
            fn () => Ui::make()->frame(Ui::LIST),
            fn () => Ui::make()->button(Ui::VIEWER, 'Go', calls: 'eval'),
        ] as $i => $bad) {
            try {
                $bad();
                self::fail("case $i passed");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAwaitAndLock(): void
    {
        $actions = ModuleActions::of([StoppableModule::class]);
        $actions->run('fixture.ticker', $this->createStub(WebDriverInterface::class), null, new ActionContext('s1'));
        $ticks = 0;
        $status = $actions->await('fixture.ticker', 's1', 5, function () use (&$ticks): void {
            if (++$ticks === 2) {
                Ticker::$states['s1'] = \Silent\Core\ModuleAction\ActionStatus::finished(1000, 1003, ['ticks' => 3]);
            }
        }, 1);
        self::assertSame('finished', $status?->state);
        self::assertSame(['ticks' => 3], $status->result);

        $ui = Ui::make()->lock('control', 'A replay runs')->elements();
        self::assertSame(['lock', 'control', 'A replay runs'], [$ui[0]['type'], $ui[0]['target'], $ui[0]['text']]);
        $this->expectException(\InvalidArgumentException::class);
        Ui::make()->lock('keyboard');
    }
}
