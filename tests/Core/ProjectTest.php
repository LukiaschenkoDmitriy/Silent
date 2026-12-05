<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Project;

final class ProjectTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/silent-project-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        Project::setDir($this->dir . '/');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testDirIsTrimmed(): void
    {
        self::assertSame($this->dir, Project::dir());
    }

    public function testPathJoinsAndSkipsEmptyParts(): void
    {
        self::assertSame($this->dir . '/var/a/b.json', Project::path('/var/', '', 'a', 'b.json'));
        self::assertSame($this->dir, Project::path());
    }

    public function testVarDir(): void
    {
        self::assertSame($this->dir . '/var', Project::varDir());
        self::assertSame($this->dir . '/var/x', Project::varDir('x'));
        self::assertDirectoryDoesNotExist($this->dir . '/var/x');

        Project::varDir('x/y', true);
        self::assertDirectoryExists($this->dir . '/var/x/y');
    }
}
