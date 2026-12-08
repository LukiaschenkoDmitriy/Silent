<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\WebDriver\WebDriverInterface;

/** Logs, then throws */
final class FailingStep extends ModuleAction
{
    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $context->log('about to fail');

        throw new \RuntimeException('boom');
    }
}
