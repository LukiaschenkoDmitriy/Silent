<?php declare(strict_types=1);

namespace Tests\Fixtures\Automation;

use Silent\Core\Automation\Automation;
use Silent\Core\Automation\AutomationContext;
use Silent\Core\WebDriver\WebDriverInterface;

/** Logs, then throws */
final class FailingStep extends Automation
{
    public function run(WebDriverInterface $webdriver, AutomationContext $context): mixed
    {
        $context->log('about to fail');

        throw new \RuntimeException('boom');
    }
}
