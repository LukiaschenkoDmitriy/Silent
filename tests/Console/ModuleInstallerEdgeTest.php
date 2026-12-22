<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Entity\InstalledModule;

#[RequiresPhpExtension('zip')]
final class ModuleInstallerEdgeTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/silent-installer-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/modules/Existing/src', 0775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function sources(): iterable
    {
        yield 'composer package' => ['acme/proxy', InstalledModule::SOURCE_COMPOSER];
        yield 'composer with version' => ['acme/proxy-module:^1.2', InstalledModule::SOURCE_COMPOSER];
        yield 'composer double dash' => ['acme/a--b', InstalledModule::SOURCE_COMPOSER];
        yield 'composer upper case' => ['Acme/Proxy', null];
        yield 'composer three parts' => ['a/b/c', null];
        yield 'ssh git' => ['git@github.com:acme/proxy.git', InstalledModule::SOURCE_GIT];
        yield 'ssh url' => ['ssh://git@host/acme/proxy', InstalledModule::SOURCE_GIT];
        yield 'git protocol' => ['git://host/acme/proxy', InstalledModule::SOURCE_GIT];
        yield 'any https' => ['https://gitlab.com/acme/proxy', InstalledModule::SOURCE_GIT];
        yield 'local path ending in .git' => ['../proxy.git', InstalledModule::SOURCE_GIT];
        yield 'zip upper case' => ['HTTPS://example.com/A.ZIP', InstalledModule::SOURCE_ZIP];
        yield 'zip with query' => ['https://example.com/archive.zip?token=1#x', InstalledModule::SOURCE_ZIP];
        yield 'zip-like directory url' => ['https://example.com/archive.zip/', InstalledModule::SOURCE_GIT];
        yield 'local zip' => ['./module.ZIP', InstalledModule::SOURCE_ZIP];
        yield 'module by name' => ['Existing', InstalledModule::SOURCE_LOCAL];
        yield 'module by path' => ['modules/Existing', InstalledModule::SOURCE_LOCAL];
        yield 'not a module root' => ['modules/Existing/src', null];
        yield 'modules itself' => ['modules', null];
        yield 'missing module' => ['Missing', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('sources')]
    public function testSourceOf(string $source, ?string $expected): void
    {
        self::assertSame($expected, ModuleInstaller::sourceOf($source, $this->dir));
    }

    public function testInstallOfAnUnknownSource(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"Not A Source" is not a composer package');

        (new ModuleInstaller(new ModuleFinder($this->dir), $this->dir))->install('Not A Source');
    }

    public function testNotAZip(): void
    {
        $file = $this->dir . '/fake.zip';
        file_put_contents($file, 'plain text');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('download.zip is not a zip archive');

        ModuleInstaller::unzip($file, $this->dir . '/modules', null, 'download.zip');
    }

    public function testMissingFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not a zip archive');

        ModuleInstaller::unzip($this->dir . '/missing.zip', $this->dir . '/modules');
    }

    public function testAnArchiveOfMacMetadataOnlyIsEmpty(): void
    {
        $zip = $this->zip(['__MACOSX/._x' => 'meta']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The archive is empty');

        ModuleInstaller::unzip($zip, $this->dir . '/modules', 'Mac');
    }

    /** @return iterable<string, array{string}> */
    public static function outsidePaths(): iterable
    {
        yield 'absolute' => ['/etc/evil'];
        yield 'parent' => ['../evil.php'];
        yield 'backslash parent' => ['a\\..\\..\\evil.php'];
        yield 'drive letter' => ['C:/evil.php'];
        yield 'bare parent' => ['a/..'];
    }

    #[DataProvider('outsidePaths')]
    public function testPathsOutsideTheArchive(string $path): void
    {
        $zip = $this->zip(['composer.json' => '{}', $path => 'x']);

        try {
            ModuleInstaller::unzip($zip, $this->dir . '/modules', 'Evil');
            self::fail("$path was accepted");
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('outside', $e->getMessage());
        }
        self::assertDirectoryDoesNotExist($this->dir . '/modules/Evil');
    }

    public function testMacMetadataIsSkippedAndDirectoriesKept(): void
    {
        $zip = $this->zip([
            'cookie-banner-1.2.0/composer.json' => '{}',
            'cookie-banner-1.2.0/empty/' => null,
            'cookie-banner-1.2.0/src/A.php' => '<?php',
            '__MACOSX/cookie-banner-1.2.0/._A.php' => 'meta',
        ]);

        $dir = ModuleInstaller::unzip($zip, $this->dir . '/modules/');

        self::assertSame($this->dir . '/modules/CookieBanner', $dir, 'version suffix dropped, studly');
        self::assertDirectoryExists("$dir/empty");
        self::assertFileExists("$dir/src/A.php");
        self::assertDirectoryDoesNotExist("$dir/__MACOSX");
        self::assertDirectoryDoesNotExist($this->dir . '/modules/__MACOSX');
    }

    public function testFilesAtTheTopKeepTheirPlace(): void
    {
        // one top directory, but a file beside it: no root to strip
        $zip = $this->zip(['README' => 'r', 'src/A.php' => '<?php']);

        $dir = ModuleInstaller::unzip($zip, $this->dir . '/modules', null, 'silent-module-proxy-master.zip');

        self::assertSame($this->dir . '/modules/Proxy', $dir, 'name from the file name: prefix and branch dropped');
        self::assertFileExists("$dir/README");
        self::assertFileExists("$dir/src/A.php");
    }

    public function testSingleFileArchive(): void
    {
        $dir = ModuleInstaller::unzip($this->zip(['composer.json' => '{"name": "acme/solo_module"}']), $this->dir . '/modules');

        self::assertSame($this->dir . '/modules/SoloModule', $dir);
        self::assertFileExists("$dir/composer.json");
    }

    public function testComposerNameWithoutVendorFallsBackToTheTopDirectory(): void
    {
        $zip = $this->zip(['tool-develop/composer.json' => '{"name": "novendor"}']);

        self::assertSame($this->dir . '/modules/Tool', ModuleInstaller::unzip($zip, $this->dir . '/modules'));
    }

    public function testInvalidComposerJsonFallsBackToTheFileName(): void
    {
        $zip = $this->zip(['composer.json' => '{broken', 'a.txt' => 'a']);

        self::assertSame($this->dir . '/modules/MyPlugin', ModuleInstaller::unzip($zip, $this->dir . '/modules', null, 'my_plugin.zip'));
    }

    /** @return iterable<string, array{array<string, string>, ?string, ?string}> */
    public static function badNames(): iterable
    {
        yield 'digits only' => [['composer.json' => '{"name": "acme/123"}'], null, null];
        yield 'given name with a slash' => [['composer.json' => '{}'], '../Up', null];
        yield 'given name with a dash' => [['composer.json' => '{}'], 'my-module', null];
        yield 'empty given name' => [['composer.json' => '{}'], '', null];
    }

    /** @param array<string, string> $files */
    #[DataProvider('badNames')]
    public function testNamesThatCannotBeADirectory(array $files, ?string $name, ?string $fileName): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('pass --name');

        try {
            ModuleInstaller::unzip($this->zip($files), $this->dir . '/modules', $name, $fileName);
        } finally {
            self::assertSame(['Existing'], array_values(array_diff(scandir($this->dir . '/modules'), ['.', '..'])), 'nothing created');
        }
    }

    public function testAFileInTheWayIsAlsoAnExistingModule(): void
    {
        touch($this->dir . '/modules/Taken');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('exists already');

        ModuleInstaller::unzip($this->zip(['composer.json' => '{}']), $this->dir . '/modules', 'Taken');
    }

    public function testIsZip(): void
    {
        self::assertTrue(ModuleInstaller::isZip('a.zip'));
        self::assertTrue(ModuleInstaller::isZip('http://h/x.Zip'));
        self::assertFalse(ModuleInstaller::isZip('a.zip.tar'));
        self::assertFalse(ModuleInstaller::isZip('https://h/?file=a.zip'));
        self::assertFalse(ModuleInstaller::isZip(''));
    }

    /** @param array<string, ?string> $files null: a directory entry */
    private function zip(array $files): string
    {
        $file = $this->dir . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        foreach ($files as $path => $content) {
            $content === null ? $zip->addEmptyDir(rtrim($path, '/')) : $zip->addFromString($path, $content);
        }
        $zip->close();

        return $file;
    }
}
