<?php declare(strict_types=1);

namespace Silent\Core\Actions;

use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Builds the input sources of W3C "Perform Actions" (PerformActionsCommand):
 *
 *   Actions::create()
 *       ->mouse()->move(120, 340, duration: 150)->click()
 *       ->keyboard()->type('hello')->press(Key::ENTER)
 *       ->wheel()->scroll(0, 0, deltaY: 400)
 *       ->perform($webdriver);
 *
 * Actions run one after another in the order they are added, whatever device they belong to: every
 * action takes a tick of its own and the other devices wait (pause) through it. Several devices of a
 * kind take ids of their own: mouse('left-hand'), touch('finger1'), touch('finger2').
 */
final class Actions
{
    /** @var array<string, InputSource> by id */
    private array $sources = [];
    /** @var list<array{0: string, 1: array<string, mixed>}> source id and its action, one per tick */
    private array $ticks = [];

    public static function create(): self
    {
        return new self();
    }

    public function mouse(string $id = 'mouse'): PointerSource
    {
        return $this->pointer($id, 'mouse');
    }

    public function pen(string $id = 'pen'): PointerSource
    {
        return $this->pointer($id, 'pen');
    }

    public function touch(string $id = 'touch'): PointerSource
    {
        return $this->pointer($id, 'touch');
    }

    public function keyboard(string $id = 'keyboard'): KeySource
    {
        return $this->source($id, KeySource::class, static fn (self $actions): KeySource => new KeySource($actions, $id));
    }

    public function wheel(string $id = 'wheel'): WheelSource
    {
        return $this->source($id, WheelSource::class, static fn (self $actions): WheelSource => new WheelSource($actions, $id));
    }

    /** Waits $ms with every device */
    public function pause(int $ms): self
    {
        $this->ticks[] = ['', ['type' => 'pause', 'duration' => max(0, $ms)]];

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->ticks === [];
    }

    /** @return list<array<string, mixed>> the input sources, as PerformActionsCommand sends them */
    public function toArray(): array
    {
        $sources = [];
        foreach ($this->sources as $id => $source) {
            $actions = [];
            foreach ($this->ticks as [$owner, $action]) {
                $actions[] = match (true) {
                    $owner === $id => $action,
                    // a pause of every device lasts its duration on each of them
                    $owner === '' => $action,
                    default => ['type' => 'pause', 'duration' => 0],
                };
            }
            $sources[] = $source->describe() + ['actions' => $actions];
        }

        return $sources;
    }

    public function command(): PerformActionsCommand
    {
        return new PerformActionsCommand($this);
    }

    /** Runs the actions; then releases every key and button still held, unless $release is false */
    public function perform(WebDriverInterface $webdriver, bool $release = true): void
    {
        if ($this->sources === []) {
            return;
        }
        $webdriver->executeW3C($this->command());
        if ($release) {
            $webdriver->executeW3C(new ReleaseActionsCommand());
        }
    }

    /** @internal for the sources */
    public function add(string $id, array $action): void
    {
        $this->ticks[] = [$id, $action];
    }

    private function pointer(string $id, string $type): PointerSource
    {
        $source = $this->source($id, PointerSource::class, static fn (self $actions): PointerSource => new PointerSource($actions, $id, $type));
        if ($source->pointerType !== $type) {
            throw new \InvalidArgumentException("Source $id is a {$source->pointerType}, not a $type");
        }

        return $source;
    }

    /**
     * @template T of InputSource
     * @param class-string<T> $class
     * @param \Closure(self): T $create
     * @return T
     */
    private function source(string $id, string $class, \Closure $create): InputSource
    {
        $source = $this->sources[$id] ??= $create($this);
        if (!$source instanceof $class) {
            throw new \InvalidArgumentException(sprintf('Source %s is a %s already', $id, $source->sourceType()));
        }

        return $source;
    }
}
