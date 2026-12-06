<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Actions\Actions;
use Silent\Core\Actions\Key;
use Silent\Core\Actions\MouseButton;
use Silent\Core\Actions\Origin;

final class ActionsTest extends TestCase
{
    public function testActionsRunInTheOrderTheyAreAdded(): void
    {
        $sources = Actions::create()
            ->mouse()->move(5, 6)->click()
            ->keyboard()->press('a')
            ->end()->pause(100)
            ->toArray();

        $pause = ['type' => 'pause', 'duration' => 0];
        self::assertSame([
            ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
                ['type' => 'pointerMove', 'duration' => 0, 'origin' => 'viewport', 'x' => 5, 'y' => 6],
                ['type' => 'pointerDown', 'button' => 0],
                ['type' => 'pointerUp', 'button' => 0],
                $pause,
                $pause,
                ['type' => 'pause', 'duration' => 100],
            ]],
            ['type' => 'key', 'id' => 'keyboard', 'actions' => [
                $pause,
                $pause,
                $pause,
                ['type' => 'keyDown', 'value' => 'a'],
                ['type' => 'keyUp', 'value' => 'a'],
                ['type' => 'pause', 'duration' => 100],
            ]],
        ], $sources);
    }

    public function testPointer(): void
    {
        $actions = Actions::create()->touch('finger')
            ->moveToElement('el-1', 2, 3)
            ->moveBy(10, 0, duration: 50)
            ->down(MouseButton::RIGHT)
            ->cancel()
            ->toArray()[0]['actions'];

        self::assertSame(['pointerType' => 'touch'], Actions::create()->touch('finger')->describe()['parameters']);
        self::assertSame([Origin::ELEMENT => 'el-1'], $actions[0]['origin']);
        self::assertSame(['type' => 'pointerMove', 'duration' => 50, 'origin' => 'pointer', 'x' => 10, 'y' => 0], $actions[1]);
        self::assertSame(['type' => 'pointerDown', 'button' => 2], $actions[2]);
        self::assertSame(['type' => 'pointerCancel'], $actions[3]);
    }

    public function testKeyboard(): void
    {
        $actions = Actions::create()->keyboard()
            ->press(Key::CONTROL, 'a')
            ->type('żó', delay: 20)
            ->toArray()[0]['actions'];

        self::assertSame([
            ['type' => 'keyDown', 'value' => "\u{E009}"],
            ['type' => 'keyDown', 'value' => 'a'],
            ['type' => 'keyUp', 'value' => 'a'],
            ['type' => 'keyUp', 'value' => "\u{E009}"],
            ['type' => 'keyDown', 'value' => 'ż'],
            ['type' => 'keyUp', 'value' => 'ż'],
            ['type' => 'pause', 'duration' => 20],
            ['type' => 'keyDown', 'value' => 'ó'],
            ['type' => 'keyUp', 'value' => 'ó'],
        ], $actions);
    }

    public function testWheel(): void
    {
        self::assertSame(
            ['type' => 'scroll', 'x' => 1, 'y' => 2, 'deltaX' => 0, 'deltaY' => 400, 'duration' => 0, 'origin' => 'viewport'],
            Actions::create()->wheel()->scroll(1, 2, deltaY: 400)->toArray()[0]['actions'][0],
        );
    }

    public function testKeyNames(): void
    {
        self::assertSame(Key::ENTER, Key::fromName('Enter'));
        self::assertSame(Key::LEFT, Key::fromName('ArrowLeft'));
        self::assertSame(Key::PAGE_UP, Key::fromName('page_up'));
        self::assertSame(Key::PAGE_UP, Key::fromName('PageUp'));
        self::assertSame(Key::CONTROL, Key::fromName('Ctrl'));
        self::assertSame(Key::RIGHT_SHIFT, Key::fromName('ShiftRight'));
        self::assertSame(Key::F5, Key::fromName('f5'));
        self::assertNull(Key::fromName('NoSuchKey'));
    }

    public function testMistakes(): void
    {
        $actions = Actions::create();
        $actions->mouse('p');
        try {
            $actions->keyboard('p');
            self::fail('one id, two kinds of device');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Source p', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        Actions::create()->keyboard()->press('Enter');
    }
}
