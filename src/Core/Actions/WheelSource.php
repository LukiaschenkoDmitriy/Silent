<?php declare(strict_types=1);

namespace Silent\Core\Actions;

/** A mouse wheel: scrolls at a point */
final class WheelSource extends InputSource
{
    public function sourceType(): string
    {
        return 'wheel';
    }

    /** Scrolls by $deltaX, $deltaY at a point of the viewport, in $duration ms */
    public function scroll(int $x = 0, int $y = 0, int $deltaX = 0, int $deltaY = 0, int $duration = 0): self
    {
        return $this->add(['type' => 'scroll', 'x' => $x, 'y' => $y, 'deltaX' => $deltaX, 'deltaY' => $deltaY, 'duration' => max(0, $duration), 'origin' => Origin::VIEWPORT]);
    }

    /** Scrolls at the center of an element (its id), plus an offset */
    public function scrollOnElement(string $elementId, int $deltaX = 0, int $deltaY = 0, int $x = 0, int $y = 0, int $duration = 0): self
    {
        return $this->add(['type' => 'scroll', 'x' => $x, 'y' => $y, 'deltaX' => $deltaX, 'deltaY' => $deltaY, 'duration' => max(0, $duration), 'origin' => self::origin($elementId, Origin::VIEWPORT)]);
    }
}
