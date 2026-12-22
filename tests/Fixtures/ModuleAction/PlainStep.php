<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Takes its params as given,
 * on two lines
 *
 * Not this paragraph
 * @internal
 */
final class PlainStep extends ModuleAction
{
    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $context->log('session ' . ($context->sessionId ?? 'none'));

        return $this->getParams();
    }
}
