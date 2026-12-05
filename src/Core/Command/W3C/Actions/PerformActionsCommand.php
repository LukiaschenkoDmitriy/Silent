<?php declare(strict_types=1);

namespace Silent\Core\Command\W3C\Actions;

use Silent\Core\Command\W3C\W3CSessionCommand;
use Silent\Core\DTO\Actions\Actions;
use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * POST /session/{id}/actions.
 *
 * Takes the Actions DTO, or the input sources as plain arrays (W3C "Perform Actions"), which suits
 * generated sequences of thousands of actions:
 *
 *   new PerformActionsCommand([
 *       ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => [
 *           ['type' => 'pointerMove', 'x' => 10, 'y' => 20, 'duration' => 0, 'origin' => 'viewport'],
 *       ]],
 *   ]);
 */
final class PerformActionsCommand extends W3CSessionCommand {
    public Actions $actions;
    /** @var list<array<string, mixed>>|null */
    #[Ignore]
    private ?array $sources = null;

    /** @param Actions|list<array<string, mixed>> $actions */
    public function __construct(
        Actions|array $actions,
        ?string $sessionId = null
    )
    {
        if (is_array($actions)) {
            // kept out of the serializer: plain arrays are sent as they are
            $this->sources = $actions;
            $actions = new Actions([]);
        }
        $this->actions = $actions;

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
        return $this->sources !== null ? ['actions' => $this->sources] : $params["actions"];
    }
}
