<?php declare(strict_types=1);

namespace Silent\Core\Actions;

/** A mouse, a pen or a touch point: moves, presses, releases */
final class PointerSource extends InputSource
{
    public function __construct(Actions $actions, string $id, public readonly string $pointerType = 'mouse')
    {
        parent::__construct($actions, $id);
    }

    public function sourceType(): string
    {
        return 'pointer';
    }

    public function describe(): array
    {
        return parent::describe() + ['parameters' => ['pointerType' => $this->pointerType]];
    }

    /** To a point of the viewport, in $duration ms */
    public function move(int $x, int $y, int $duration = 0): self
    {
        return $this->add(['type' => 'pointerMove', 'duration' => max(0, $duration), 'origin' => Origin::VIEWPORT, 'x' => $x, 'y' => $y]);
    }

    /** By an offset from where the pointer is */
    public function moveBy(int $dx, int $dy, int $duration = 0): self
    {
        return $this->add(['type' => 'pointerMove', 'duration' => max(0, $duration), 'origin' => Origin::POINTER, 'x' => $dx, 'y' => $dy]);
    }

    /** To the center of an element (its id from FindElementCommand), plus an offset */
    public function moveToElement(string $elementId, int $x = 0, int $y = 0, int $duration = 0): self
    {
        return $this->add(['type' => 'pointerMove', 'duration' => max(0, $duration), 'origin' => self::origin($elementId, Origin::VIEWPORT), 'x' => $x, 'y' => $y]);
    }

    public function down(MouseButton $button = MouseButton::LEFT): self
    {
        return $this->add(['type' => 'pointerDown', 'button' => $button->value]);
    }

    public function up(MouseButton $button = MouseButton::LEFT): self
    {
        return $this->add(['type' => 'pointerUp', 'button' => $button->value]);
    }

    /** Down and up where the pointer is */
    public function click(MouseButton $button = MouseButton::LEFT): self
    {
        return $this->down($button)->up($button);
    }

    public function doubleClick(MouseButton $button = MouseButton::LEFT): self
    {
        return $this->click($button)->click($button);
    }

    /** Down here, a move, up there */
    public function drag(int $toX, int $toY, int $duration = 300, MouseButton $button = MouseButton::LEFT): self
    {
        return $this->down($button)->move($toX, $toY, $duration)->up($button);
    }

    public function cancel(): self
    {
        return $this->add(['type' => 'pointerCancel']);
    }
}
