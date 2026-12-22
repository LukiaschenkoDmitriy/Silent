<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionStatus;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/** Its status() throws: lists of running actions leave it out */
#[AsAction('fixture.unstable', stoppable: true)]
final class Unstable extends ModuleAction
{
    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        throw new \TypeError('wrong type');
    }

    public static function status(string $sessionId): ?ActionStatus
    {
        throw new \RuntimeException('state file unreadable');
    }
}
