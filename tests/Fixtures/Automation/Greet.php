<?php declare(strict_types=1);

namespace Tests\Fixtures\Automation;

use Silent\Core\Automation\AsAutomation;
use Silent\Core\Automation\Automation;
use Silent\Core\Automation\AutomationContext;
use Silent\Core\WebDriver\WebDriverInterface;

#[AsAutomation('fixture.greet', label: 'Greet', description: 'Says hello', needsModuleOn: true)]
final class Greet extends Automation
{
    public static function paramsClass(): ?string
    {
        return GreetParams::class;
    }

    public static function resultClass(): ?string
    {
        return GreetResult::class;
    }

    public function params(): GreetParams
    {
        return parent::params();
    }

    public function run(WebDriverInterface $webdriver, AutomationContext $context): mixed
    {
        $context->log('greeting');

        return ['text' => str_repeat("hello {$this->params()->who} ", $this->params()->times), 'at' => new \DateTimeImmutable('2026-01-02T03:04:05Z')];
    }
}
