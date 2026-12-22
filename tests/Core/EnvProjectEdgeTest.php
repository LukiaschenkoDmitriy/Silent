<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Env\Env;
use Silent\Core\Project;

final class EnvProjectEdgeTest extends TestCase
{
    private string $dir;
    private ?string $projectDir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/silent-envproject-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->projectDir = (new \ReflectionProperty(Project::class, 'dir'))->getValue();
    }

    protected function tearDown(): void
    {
        foreach (['SILENT_TEST_EDGE_A', 'SILENT_TEST_EDGE_B', 'SILENT_PROJECT', 'SILENT_PROJECT_DIR'] as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
        (new \ReflectionProperty(Project::class, 'dir'))->setValue(null, $this->projectDir);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testLoadWithoutFilesAndOnlyOncePerDir(): void
    {
        Env::load($this->dir); // no .env: nothing

        file_put_contents("$this->dir/.env", "SILENT_TEST_EDGE_A=first\n");
        Env::load($this->dir . '/'); // the same dir: loaded already
        self::assertNull(Env::get('SILENT_TEST_EDGE_A'));
    }

    public function testLoadOnlyLocal(): void
    {
        file_put_contents("$this->dir/.env.local", "SILENT_TEST_EDGE_B=local\n");

        Env::load($this->dir);

        self::assertSame('local', Env::get('SILENT_TEST_EDGE_B'));
        self::assertSame('local', getenv('SILENT_TEST_EDGE_B'), 'putenv: child processes see it');
    }

    public function testGetPrefersEnvThenServerThenGetenv(): void
    {
        putenv('SILENT_TEST_EDGE_A=from-getenv');
        self::assertSame('from-getenv', Env::get('SILENT_TEST_EDGE_A'));

        $_SERVER['SILENT_TEST_EDGE_A'] = 'from-server';
        self::assertSame('from-server', Env::get('SILENT_TEST_EDGE_A'));

        $_ENV['SILENT_TEST_EDGE_A'] = 'from-env';
        self::assertSame('from-env', Env::get('SILENT_TEST_EDGE_A'));
    }

    public function testNonStringValuesAreDefault(): void
    {
        $_ENV['SILENT_TEST_EDGE_A'] = ['array'];

        self::assertSame('d', Env::get('SILENT_TEST_EDGE_A', 'd'));
    }

    public function testProjectDirFallsBackToTheEnvironmentThenCwd(): void
    {
        (new \ReflectionProperty(Project::class, 'dir'))->setValue(null, null);

        putenv('SILENT_PROJECT_DIR=' . $this->dir . '/');
        self::assertSame($this->dir, Project::dir());

        putenv('SILENT_PROJECT_DIR');
        self::assertSame(rtrim((string) getcwd(), '/'), Project::dir());
    }

    public function testProjectKey(): void
    {
        Project::setDir($this->dir);
        self::assertSame(basename($this->dir), Project::key(), 'no composer.json: the directory name');

        file_put_contents("$this->dir/composer.json", '{"name": ""}');
        self::assertSame(basename($this->dir), Project::key(), 'an empty name');

        file_put_contents("$this->dir/composer.json", '{broken');
        self::assertSame(basename($this->dir), Project::key(), 'invalid json');

        file_put_contents("$this->dir/composer.json", '{"name": "acme/shop"}');
        self::assertSame('acme/shop', Project::key());

        putenv('SILENT_PROJECT=override');
        self::assertSame('override', Project::key());

        putenv('SILENT_PROJECT=');
        self::assertSame('acme/shop', Project::key(), 'an empty override does not count');
    }

    public function testVarDirThatIsAFile(): void
    {
        Project::setDir($this->dir);
        mkdir("$this->dir/var");
        file_put_contents("$this->dir/var/taken", 'x');

        $this->expectException(\Throwable::class);

        @Project::varDir('taken/sub', true);
    }

    public function testPathOfOnlySlashes(): void
    {
        Project::setDir($this->dir);

        self::assertSame($this->dir, Project::path('/', '//'));
        self::assertSame($this->dir . '/a/b', Project::path('a/', '/b'));
    }
}
