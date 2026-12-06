<?php declare(strict_types=1);

namespace Silent\Core\Command\W3C\Actions;

use Silent\Core\Actions\Actions;
use Silent\Core\Command\W3C\W3CSessionCommand;
use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * POST /session/{id}/actions: the input sources from the Actions builder, or as plain arrays
 * (W3C "Perform Actions"), which suits generated sequences of thousands of actions:
 *
 *   new PerformActionsCommand(Actions::create()->mouse()->move(10, 20)->click());
 *
 *   new PerformActionsCommand([
 *       ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
 *           ['type' => 'pointerMove', 'x' => 10, 'y' => 20, 'duration' => 0, 'origin' => 'viewport'],
 *       ]],
 *   ]);
 */
final class PerformActionsCommand extends W3CSessionCommand {
    /** @var list<array<string, mixed>> */
    #[Ignore]
    public readonly array $sources;

    /** @param Actions|list<array<string, mixed>> $actions */
    public function __construct(Actions|array $actions, ?string $sessionId = null)
    {
        $this->sources = $actions instanceof Actions ? $actions->toArray() : array_values($actions);

        parent::__construct($sessionId);
    }

    public function method(): string
    {
        return static::POST_METHOD;
    }

    public function url(): string
    {
        return sprintf("/session/%s/actions", $this->sessionId);
    }

    public function transformParams(array $params): mixed
    {
        // sent as they are, not through the serializer
        return ['actions' => $this->sources];
    }
}
