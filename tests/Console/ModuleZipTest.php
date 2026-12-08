<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Entity\InstalledModule;

#[RequiresPhpExtension('zip')]
final class ModuleZipTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/silent-zip-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/modules', 0775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testAZipIsASource(): void
    {
        self::assertSame(InstalledModule::SOURCE_ZIP, ModuleInstaller::sourceOf('/tmp/proxy.zip', $this->dir));
        self::assertSame(InstalledModule::SOURCE_ZIP, ModuleInstaller::sourceOf('https://github.com/acme/proxy-module/archive/refs/heads/main.zip', $this->dir));
        self::assertSame(InstalledModule::SOURCE_GIT, ModuleInstaller::sourceOf('https://github.com/acme/proxy-module.git', $this->dir));
    }

    public function testTheTopDirectoryOfAGithubArchiveIsTheRoot(): void
    {
        $zip = $this->zip([
            'proxy-module-main/composer.json' => '{"autoload": {"psr-4": {"Acme\\\\Proxy\\\\": "src/"}}}',
            'proxy-module-main/src/Proxy.php' => '<?php',
        ]);

        $dir = ModuleInstaller::unzip($zip, $this->dir . '/modules', null, 'main.zip');

        self::assertSame($this->dir . '/modules/ProxyModule', $dir);
        self::assertFileExists("$dir/composer.json");
        self::assertFileExists("$dir/src/Proxy.php");
    }

    public function testTheNameComesFromComposerJsonThenFromTheOption(): void
    {
        $zip = $this->zip(['composer.json' => '{"name": "acme/silent-module-cookie-banner"}', 'src/A.php' => '<?php']);

        self::assertSame($this->dir . '/modules/CookieBanner', ModuleInstaller::unzip($zip, $this->dir . '/modules'));
        self::assertSame($this->dir . '/modules/Other', ModuleInstaller::unzip($zip, $this->dir . '/modules', 'Other'));
    }

    public function testNothingIsWrittenOutsideNorOverAModule(): void
    {
        $zip = $this->zip(['x/composer.json' => '{}', 'x/../../evil.php' => '<?php']);
        try {
            ModuleInstaller::unzip($zip, $this->dir . '/modules', 'Evil');
            self::fail('A path out of the archive was unpacked');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('outside', $e->getMessage());
        }
        self::assertDirectoryDoesNotExist($this->dir . '/modules/Evil');

        mkdir($this->dir . '/modules/Taken');
        file_put_contents($this->dir . '/modules/Taken/keep.txt', 'mine');
        try {
            ModuleInstaller::unzip($this->zip(['composer.json' => '{}']), $this->dir . '/modules', 'Taken');
            self::fail('An existing module was unpacked over');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('exists already', $e->getMessage());
        }
        self::assertSame('mine', file_get_contents($this->dir . '/modules/Taken/keep.txt'));
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $file = $this->dir . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE);
        foreach ($files as $path => $content) {
            $zip->addFromString($path, $content);
        }
        $zip->close();

        return $file;
    }
}
