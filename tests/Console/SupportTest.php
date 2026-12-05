<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\Support\EnvFile;
use Silent\Console\Support\PhpClass;

final class SupportTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'silent-test-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testClassNameInFile(): void
    {
        file_put_contents($this->file, "<?php\nnamespace A\\B;\n\$x = Foo::class;\n\$y = new class {};\nfinal class Real extends Base {}\n");
        self::assertSame('A\B\Real', PhpClass::nameInFile($this->file));

        file_put_contents($this->file, "<?php\nclass Global_ {}\n");
        self::assertSame('Global_', PhpClass::nameInFile($this->file));

        file_put_contents($this->file, "<?php\nfunction f() {}\n");
        self::assertNull(PhpClass::nameInFile($this->file));
    }

    public function testEnvFileSetReplacesInPlaceAndAppends(): void
    {
        file_put_contents($this->file, "# hub\nSILENT_HUB=http://old:4444\nOTHER=1");

        self::assertTrue(EnvFile::set($this->file, 'SILENT_HUB', 'http://new:4444'));
        self::assertTrue(EnvFile::set($this->file, 'NEW', 'with space $x'));

        self::assertSame("# hub\nSILENT_HUB=http://new:4444\nOTHER=1\nNEW=\"with space \$x\"\n", file_get_contents($this->file));
        self::assertSame('http://new:4444', EnvFile::get($this->file, 'SILENT_HUB'));
        self::assertSame('with space $x', EnvFile::get($this->file, 'NEW'));
        self::assertNull(EnvFile::get($this->file, 'MISSING'));
    }

    public function testEnvFileMissing(): void
    {
        self::assertFalse(EnvFile::set('/nonexistent/.env', 'A', 'b'));
        self::assertNull(EnvFile::get('/nonexistent/.env', 'A'));
    }
}
