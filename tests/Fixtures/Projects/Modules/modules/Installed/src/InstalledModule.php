<?php declare(strict_types=1);

namespace FixtureModulesInstalled;

use Silent\Core\Module\Module;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class InstalledModule extends Module
{
    /** Something at session start: module:on takes it */
    public function run(WebDriverInterface $webdriver, ContainerInterface $container): void {}
}
