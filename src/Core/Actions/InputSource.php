<?php declare(strict_types=1);

namespace Silent\Core\Actions;

use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * A device of Actions. It hands the other devices on, so one chain goes from device to device:
 * ->mouse()->click()->keyboard()->type('x')
 */
abstract class InputSource
{
    public function __construct(
        protected readonly Actions $actions,
        public readonly string $id,
    ) {}

    /** "pointer", "key" or "wheel" */
    abstract public function sourceType(): string;

    /** @return array<string, mixed> the source without its actions */
    public function describe(): array
    {
        return ['type' => $this->sourceType(), 'id' => $this->id];
    }

    /** Waits $ms with this device (the others wait too) */
    public function pause(int $ms): static
    {
        return $this->add(['type' => 'pause', 'duration' => max(0, $ms)]);
    }

    public function mouse(string $id = 'mouse'): PointerSource
    {
        return $this->actions->mouse($id);
    }

    public function pen(string $id = 'pen'): PointerSource
    {
        return $this->actions->pen($id);
    }

    public function touch(string $id = 'touch'): PointerSource
    {
        return $this->actions->touch($id);
    }

    public function keyboard(string $id = 'keyboard'): KeySource
    {
        return $this->actions->keyboard($id);
    }

    public function wheel(string $id = 'wheel'): WheelSource
    {
        return $this->actions->wheel($id);
    }

    /** The builder these actions belong to */
    public function end(): Actions
    {
        return $this->actions;
    }

    /** @return list<array<string, mixed>> */
    public function toArray(): array
    {
        return $this->actions->toArray();
    }

    public function command(): PerformActionsCommand
    {
        return $this->actions->command();
    }

    public function perform(WebDriverInterface $webdriver, bool $release = true): void
    {
        $this->actions->perform($webdriver, $release);
    }

    /** @param array<string, mixed> $action */
    protected function add(array $action): static
    {
        $this->actions->add($this->id, $action);

        return $this;
    }

    /** Where a move or scroll is measured from: the viewport, the pointer, or an element (its id) */
    protected static function origin(?string $element, string $default): string|array
    {
        return $element === null ? $default : [Origin::ELEMENT => $element];
    }
}
