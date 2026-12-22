<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\Module\ModuleDependencies;
use Silent\Console\Module\ModuleInfo;

/** extra.silent.requires of a module's composer.json: what it needs, what needs it */
final class ModuleDependenciesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/silent-deps-' . bin2hex(random_bytes(5));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/composer.json') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->dir . '/*', GLOB_ONLYDIR) ?: [] as $module) {
            rmdir($module);
        }
        rmdir($this->dir);
    }

    private function module(string $name, mixed $composer): ModuleInfo
    {
        mkdir($this->dir . '/' . $name);
        if ($composer !== null) {
            file_put_contents($this->dir . "/$name/composer.json", is_string($composer) ? $composer : json_encode($composer));
        }

        return new ModuleInfo("Modules\\$name\\$name", $this->dir . '/' . $name, ModuleInfo::SOURCE_LOCAL);
    }

    public function testRequiresAreShortNamesAndAClassCountsAsItsShortName(): void
    {
        $m = $this->module('Telegram', ['extra' => ['silent' => ['requires' => ['Crm', 'Modules\\Api\\Api', ' ', 'Crm', 42]]]]);

        $this->assertSame(['Crm', 'Api'], ModuleDependencies::requires($m));
    }

    public function testNoComposerJsonNoExtraOrBrokenJsonNeedsNothing(): void
    {
        $this->assertSame([], ModuleDependencies::requires($this->module('A', null)));
        $this->assertSame([], ModuleDependencies::requires($this->module('B', ['name' => 'x/b'])));
        $this->assertSame([], ModuleDependencies::requires($this->module('C', '{not json')));
        $this->assertSame([], ModuleDependencies::requires($this->module('D', ['extra' => ['silent' => ['requires' => 'Crm']]])));
    }

    public function testMissingIgnoresCaseAndTakesClassesOrShortNames(): void
    {
        $m = $this->module('Telegram', ['extra' => ['silent' => ['requires' => ['Crm', 'Api']]]]);

        $this->assertSame(['Crm', 'Api'], ModuleDependencies::missing($m, []));
        $this->assertSame(['Api'], ModuleDependencies::missing($m, ['Modules\\Crm\\Crm']));
        $this->assertSame([], ModuleDependencies::missing($m, ['crm', 'Modules\\Api\\Api']));
    }

    public function testDependentsAreTheModulesThatNeedIt(): void
    {
        $modules = [
            $this->module('Telegram', ['extra' => ['silent' => ['requires' => ['crm']]]]),
            $this->module('Replay', ['extra' => ['silent' => ['requires' => ['Api']]]]),
            $this->module('Crm', ['extra' => ['silent' => ['requires' => ['Crm']]]]),
        ];

        $this->assertSame(['Telegram'], ModuleDependencies::dependents('Modules\\Crm\\Crm', $modules));
        $this->assertSame(['Replay'], ModuleDependencies::dependents('Api', $modules));
        $this->assertSame([], ModuleDependencies::dependents('Nobody', $modules));
    }
}
