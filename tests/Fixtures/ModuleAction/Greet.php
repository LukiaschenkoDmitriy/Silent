<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\WebDriver\WebDriverInterface;

#[AsAction('fixture.greet', label: 'Greet', description: 'Says hello', needsModuleOn: true)]
final class Greet extends ModuleAction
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

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $context->log('greeting');

        return ['text' => str_repeat("hello {$this->params()->who} ", $this->params()->times), 'at' => new \DateTimeImmutable('2026-01-02T03:04:05Z')];
    }
}
