<?php declare(strict_types=1);

namespace Tests\Core\ModuleAction;

use PHPUnit\Framework\TestCase;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\ModuleAction\Ui;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ModuleAction\EdgeActionModule;
use Tests\Fixtures\ModuleAction\Replay;

/** Ui: what is shown in which state, for how long, texts filled in, the vocabulary checked */
final class UiEdgeTest extends TestCase
{
    protected function setUp(): void
    {
        Replay::$states = [];
    }

    /** @return list<array<string, mixed>> what the replay shows in s1 */
    private static function shown(?ActionStatus $status, ?int $now = null, ?array $slots = null): array
    {
        if ($status !== null) {
            Replay::$states['s1'] = $status;
        }

        return ModuleActions::of([EdgeActionModule::class])->ui('s1', $slots, $now);
    }

    public function testNeverRanShowsOnlyAlways(): void
    {
        $shown = self::shown(null);

        self::assertSame([['type' => 'notice', 'slot' => Ui::STEP_FORM, 'text' => 'Last: ', 'tone' => 'info', 'action' => 'fixture.replay']], $shown, 'texts of nothing are empty, null keys left out');
    }

    public function testRunningFillsTheTexts(): void
    {
        ModuleActions::of([EdgeActionModule::class])->run('fixture.replay', self::createStub(WebDriverInterface::class), null, new ActionContext('s1'));
        $shown = self::shown(null);

        self::assertSame(['progress', 'lock', 'notice'], array_column($shown, 'type'));
        self::assertSame(['3', '10', 'Replay login'], [$shown[0]['value'], $shown[0]['max'], $shown[0]['label']]);
        self::assertSame(2000, $shown[0]['since']);
        self::assertArrayNotHasKey('endedAt', $shown[0]);
        self::assertArrayNotHasKey('when', $shown[0]);
        self::assertSame(['control', 'A replay runs'], [$shown[1]['target'], $shown[1]['text']]);
    }

    public function testFailedFillsTheErrorAndStays(): void
    {
        $shown = self::shown(ActionStatus::failed(2000, 2005, 'tab closed'), 999999);

        self::assertSame(['Failed: tab closed', 'Last: '], array_column($shown, 'text'), 'for: null shows it ever after');
        self::assertSame(2005, $shown[0]['endedAt']);
    }

    public function testFinishedWithinItsSeconds(): void
    {
        $status = ActionStatus::finished(2000, 2010, ['deep' => ['value' => 7], 'missing' => ['x']]);

        self::assertSame(['Last: 7', 'R'], array_column(self::shown($status, 2013), 'text'), 'at its last second');
        self::assertSame(['Last: 7'], array_column(self::shown($status, 2014), 'text'), 'past it');
        self::assertSame(['R'], array_column(self::shown($status, 2010, [Ui::LIST]), 'text'));
        self::assertSame([], self::shown($status, 2010, ['nowhere']));
    }

    public function testDeclaredElements(): void
    {
        $ui = Ui::make()
            ->progress(Ui::VIEWER, '1', label: null)
            ->notice(Ui::HEADER, 'n', icon: 'info')
            ->badge(Ui::STEP_FORM, 'b', when: 'always', for: 3);

        self::assertSame([
            ['type' => 'progress', 'slot' => Ui::VIEWER, 'value' => '1', 'max' => '100', 'label' => null, 'tone' => 'primary', 'when' => 'running'],
            ['type' => 'notice', 'slot' => Ui::HEADER, 'text' => 'n', 'tone' => 'info', 'icon' => 'info', 'when' => 'finished', 'for' => 10],
            ['type' => 'badge', 'slot' => Ui::STEP_FORM, 'text' => 'b', 'tone' => 'gray', 'icon' => null, 'when' => 'always', 'for' => 3],
        ], $ui->elements());
        self::assertSame([], Ui::make()->elements());
    }

    public function testTheVocabularyOfEveryType(): void
    {
        foreach ([
            fn () => Ui::make()->frame(Ui::HEADER),
            fn () => Ui::make()->frame(tone: 'pink'),
            fn () => Ui::make()->frame(when: 'later'),
            fn () => Ui::make()->progress(Ui::VIEWER, '1', tone: 'pink'),
            fn () => Ui::make()->progress('x', '1'),
            fn () => Ui::make()->notice(Ui::VIEWER, 'x', icon: 'skull'),
            fn () => Ui::make()->notice(Ui::VIEWER, 'x', when: 'never'),
            fn () => Ui::make()->button(Ui::VIEWER, 'x', icon: 'skull'),
            fn () => Ui::make()->button(Ui::VIEWER, 'x', calls: 'run'),
            fn () => Ui::make()->lock('control', when: 'soon'),
            fn () => Ui::make()->lock(''),
            fn () => Ui::make()->badge('', 'x'),
        ] as $i => $bad) {
            try {
                $bad();
                self::fail("case $i passed");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEveryIconAndToneIsTaken(): void
    {
        $ui = Ui::make();
        foreach (Ui::ICONS as $icon) {
            $ui->badge(Ui::VIEWER, $icon, icon: $icon);
        }
        foreach (Ui::TONES as $tone) {
            $ui->badge(Ui::VIEWER, $tone, tone: $tone);
        }

        self::assertCount(count(Ui::ICONS) + count(Ui::TONES), $ui->elements());
    }
}
