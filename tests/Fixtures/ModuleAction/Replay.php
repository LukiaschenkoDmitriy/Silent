<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/** Ends by itself (awaitable): its state in a static, by session */
#[AsAction('fixture.replay', label: 'Replay', awaitable: true)]
final class Replay extends ModuleAction
{
    /** @var array<string, ActionStatus> */
    public static array $states = [];
    public static bool $stopFails = false;

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        self::$states[(string) $context->sessionId] = ActionStatus::running(2000, ['done' => 3, 'total' => 10, 'name' => 'login']);

        return null;
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        return self::$states[$sessionId] ?? null;
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $context->log('stopping replay');
        if (self::$stopFails) {
            throw new \RuntimeException('cannot stop');
        }
        self::$states[$sessionId] = ActionStatus::failed(2000, 2005, 'stopped by the user');

        return null;
    }
}
