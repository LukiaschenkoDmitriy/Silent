<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/** Ticks in the background until stopped: its state in a static, by session */
#[AsAction('fixture.ticker', label: 'Ticker', stoppable: true)]
final class Ticker extends ModuleAction
{
    /** @var array<string, ActionStatus> */
    public static array $states = [];

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        self::$states[(string) $context->sessionId] = ActionStatus::running(1000, ['name' => 'tick']);

        return null;
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        return self::$states[$sessionId] ?? null;
    }

    public static function stop(string $sessionId, ActionContext $context): mixed
    {
        $context->log('stopping');
        self::$states[$sessionId] = ActionStatus::finished(1000, 1010, ['ticks' => 10], ['name' => 'tick']);

        return ['ticks' => 10];
    }
}
