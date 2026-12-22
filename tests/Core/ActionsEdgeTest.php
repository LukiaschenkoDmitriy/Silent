<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Actions\Actions;
use Silent\Core\Actions\Key;
use Silent\Core\Actions\MouseButton;
use Silent\Core\Actions\Origin;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\WebDriver\WebDriverInterface;

final class ActionsEdgeTest extends TestCase
{
    public function testEmptyBuilder(): void
    {
        $actions = Actions::create();

        self::assertTrue($actions->isEmpty());
        self::assertSame([], $actions->toArray());
        self::assertSame([], $actions->command()->sources);
    }

    public function testADeviceWithoutActionsIsSentWithNone(): void
    {
        $actions = Actions::create();
        $actions->keyboard();

        self::assertTrue($actions->isEmpty());
        self::assertSame([['type' => 'key', 'id' => 'keyboard', 'actions' => []]], $actions->toArray());
    }

    public function testAGlobalPauseLastsOnEveryDeviceAndNegativeDurationsAreZero(): void
    {
        $sources = Actions::create()
            ->mouse()->move(1, 2, duration: -5)
            ->end()->pause(-10)
            ->keyboard()->pause(30)
            ->toArray();

        self::assertSame([
            ['type' => 'pointerMove', 'duration' => 0, 'origin' => Origin::VIEWPORT, 'x' => 1, 'y' => 2],
            ['type' => 'pause', 'duration' => 0],
            ['type' => 'pause', 'duration' => 0],
        ], $sources[0]['actions']);
        self::assertSame([
            ['type' => 'pause', 'duration' => 0],
            ['type' => 'pause', 'duration' => 0],
            ['type' => 'pause', 'duration' => 30],
        ], $sources[1]['actions']);
    }

    public function testOnlyAPauseBeforeAnyDevice(): void
    {
        $actions = Actions::create()->pause(100);

        self::assertFalse($actions->isEmpty());
        self::assertSame([], $actions->toArray(), 'no device, no source');
    }

    public function testSameIdGivesTheSameDevice(): void
    {
        $actions = Actions::create();

        self::assertSame($actions->mouse('m'), $actions->mouse('m'));
        self::assertNotSame($actions->touch('f1'), $actions->touch('f2'));
        self::assertSame($actions, $actions->wheel()->end());
    }

    public function testPointerKindsCannotShareAnId(): void
    {
        $actions = Actions::create();
        $actions->touch('p');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Source p is a touch, not a mouse');

        $actions->mouse('p');
    }

    public function testAWheelIdCannotBeAKeyboard(): void
    {
        $actions = Actions::create();
        $actions->wheel('w');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Source w is a wheel already');

        $actions->keyboard('w');
    }

    public function testPointerActions(): void
    {
        $actions = Actions::create()->pen()
            ->moveBy(-3, 4, 10)
            ->moveToElement('E1', 5)
            ->doubleClick(MouseButton::RIGHT)
            ->drag(9, 9, button: MouseButton::MIDDLE)
            ->cancel()
            ->toArray();

        self::assertSame(['type' => 'pointer', 'id' => 'pen', 'parameters' => ['pointerType' => 'pen']], array_diff_key($actions[0], ['actions' => 0]));
        self::assertSame([
            ['type' => 'pointerMove', 'duration' => 10, 'origin' => Origin::POINTER, 'x' => -3, 'y' => 4],
            ['type' => 'pointerMove', 'duration' => 0, 'origin' => [Origin::ELEMENT => 'E1'], 'x' => 5, 'y' => 0],
            ['type' => 'pointerDown', 'button' => 2],
            ['type' => 'pointerUp', 'button' => 2],
            ['type' => 'pointerDown', 'button' => 2],
            ['type' => 'pointerUp', 'button' => 2],
            ['type' => 'pointerDown', 'button' => 1],
            ['type' => 'pointerMove', 'duration' => 300, 'origin' => Origin::VIEWPORT, 'x' => 9, 'y' => 9],
            ['type' => 'pointerUp', 'button' => 1],
            ['type' => 'pointerCancel'],
        ], $actions[0]['actions']);
    }

    public function testScrollOnElement(): void
    {
        self::assertSame(
            [['type' => 'scroll', 'x' => 1, 'y' => 2, 'deltaX' => 0, 'deltaY' => 50, 'duration' => 0, 'origin' => [Origin::ELEMENT => 'E']]],
            Actions::create()->wheel()->scrollOnElement('E', deltaY: 50, x: 1, y: 2, duration: -1)->toArray()[0]['actions'],
        );
    }

    public function testTypeUnicodeWithDelayAndEmptyText(): void
    {
        $keys = Actions::create()->keyboard()->type('ї😀', 20)->type('')->toArray()[0]['actions'];

        self::assertSame([
            ['type' => 'keyDown', 'value' => 'ї'],
            ['type' => 'keyUp', 'value' => 'ї'],
            ['type' => 'pause', 'duration' => 20],
            ['type' => 'keyDown', 'value' => '😀'],
            ['type' => 'keyUp', 'value' => '😀'],
        ], $keys);
    }

    public function testPressCombinationReleasesInReverse(): void
    {
        $keys = Actions::create()->keyboard()->press(Key::CONTROL, Key::SHIFT, 't')->toArray()[0]['actions'];

        self::assertSame(['keyDown', 'keyDown', 'keyDown', 'keyUp', 'keyUp', 'keyUp'], array_column($keys, 'type'));
        self::assertSame([Key::CONTROL->value, Key::SHIFT->value, 't', 't', Key::SHIFT->value, Key::CONTROL->value], array_column($keys, 'value'));
        self::assertSame([], Actions::create()->keyboard()->press()->toArray()[0]['actions'], 'no keys');
    }

    public function testEmptyStringIsNotAKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Actions::create()->keyboard()->down('');
    }

    public function testKeyNameEdges(): void
    {
        self::assertNull(Key::fromName(''));
        self::assertNull(Key::fromName(' _- '));
        self::assertSame(Key::ESCAPE, Key::fromName('esc'));
        self::assertSame(Key::META, Key::fromName('Cmd'));
        self::assertSame(Key::ENTER, Key::fromName('NumpadEnter'));
        self::assertSame(Key::NUMPAD_PAGE_UP, Key::fromName('numpad page up'));
        self::assertSame(Key::NUMPAD0, Key::fromName('Numpad0'));
        self::assertSame(Key::F12, Key::fromName('F-12'));
        self::assertNull(Key::fromName('F13'));
    }

    public function testPerformSendsTheActionsThenReleases(): void
    {
        $sent = [];
        $webdriver = self::createStub(WebDriverInterface::class);
        $webdriver->method('executeW3C')->willReturnCallback(static function ($command) use (&$sent) {
            $sent[] = $command;

            return null;
        });

        Actions::create()->mouse()->click()->perform($webdriver);
        Actions::create()->keyboard()->press('a')->perform($webdriver, release: false);
        Actions::create()->perform($webdriver); // nothing to send

        self::assertCount(3, $sent);
        self::assertInstanceOf(PerformActionsCommand::class, $sent[0]);
        self::assertInstanceOf(ReleaseActionsCommand::class, $sent[1]);
        self::assertInstanceOf(PerformActionsCommand::class, $sent[2]);
        self::assertSame('key', $sent[2]->sources[0]['type']);
    }
}
