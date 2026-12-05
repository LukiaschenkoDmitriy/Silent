<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Module;
use Silent\Core\Project;

final class ModuleTest extends TestCase
{
    protected function setUp(): void
    {
        Project::setDir('/project');
    }

    public function testVarDirDefaultsToKebabCaseClassName(): void
    {
        self::assertSame('/project/var/action-replay-like', ActionReplayLike::varDir());
        self::assertSame('/project/var/fingerprint', ActionReplayLike::varDir('fingerprint'));
    }

    public function testParams(): void
    {
        $module = new ActionReplayLike();
        self::assertNull($module->getParams());

        $module->setParams(['recording' => 'login']);
        self::assertSame(['recording' => 'login'], $module->getParams());
    }
}

final class ActionReplayLike extends Module {}
