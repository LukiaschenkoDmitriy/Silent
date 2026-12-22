<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Console\Support\EnvFile;
use Silent\Console\Support\PhpClass;
use Silent\Console\Support\ProjectAutoload;
use Silent\Console\Support\Shell;
use Symfony\Component\Console\Output\BufferedOutput;

final class SupportEdgeTest extends TestCase
{
    private const AUTOLOAD_PROJECT = __DIR__ . '/../Fixtures/Console/AutoloadProject';

    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'silent-edge-');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        putenv('SILENT_COMPOSER');
    }

    // EnvFile

    public function testSetOnAnEmptyFile(): void
    {
        self::assertTrue(EnvFile::set($this->file, 'A', 'b'));
        self::assertSame("A=b\n", file_get_contents($this->file));
    }

    public function testSetReplacesOnlyTheFirstExactKey(): void
    {
        file_put_contents($this->file, "AB=1\nA=2\nA=3\n#A=4\n");

        EnvFile::set($this->file, 'A', 'x');

        self::assertSame("AB=1\nA=x\nA=3\n#A=4\n", file_get_contents($this->file));
    }

    public function testValuesThatNeedQuotes(): void
    {
        EnvFile::set($this->file, 'EMPTY', '');
        EnvFile::set($this->file, 'URL', 'postgresql://u:p@h:5432/db');
        EnvFile::set($this->file, 'HASH', 'a#b');

        self::assertSame("EMPTY=\nURL=postgresql://u:p@h:5432/db\nHASH=\"a#b\"\n", file_get_contents($this->file));
        self::assertSame('', EnvFile::get($this->file, 'EMPTY'));
        self::assertSame('a#b', EnvFile::get($this->file, 'HASH'));
    }

    public function testReplacementWithDollarAndBackslashIsLiteral(): void
    {
        file_put_contents($this->file, "P=old\n");

        EnvFile::set($this->file, 'P', '$1 \\0');

        // preg_replace back-references are not expanded
        self::assertSame("P=\"\$1 \\\\0\"\n", file_get_contents($this->file));
    }

    public function testKeyWithRegexCharacters(): void
    {
        file_put_contents($this->file, "A.B=1\nAXB=2\n");

        EnvFile::set($this->file, 'A.B', '3');

        self::assertSame("A.B=3\nAXB=2\n", file_get_contents($this->file));
        self::assertSame('2', EnvFile::get($this->file, 'AXB'));
    }

    public function testGetStripsSingleAndDoubleQuotesAndSpaces(): void
    {
        file_put_contents($this->file, "S='single'\nD=\"double\"\nT= spaced \t\n");

        self::assertSame('single', EnvFile::get($this->file, 'S'));
        self::assertSame('double', EnvFile::get($this->file, 'D'));
        self::assertSame('spaced', EnvFile::get($this->file, 'T'));
    }

    public function testDirectoryIsNotAnEnvFile(): void
    {
        self::assertFalse(EnvFile::set(sys_get_temp_dir(), 'A', 'b'));
        self::assertNull(EnvFile::get(sys_get_temp_dir(), 'A'));
    }

    // known bug: EnvFile::get (src/Console/Support/EnvFile.php:39) trims the quotes but does not undo addcslashes() of set(): set('Q', 'say "hi"') reads back as 'say \"hi\"'
    #[Group('known-bug')]
    public function testQuotedValueRoundTrips(): void
    {
        EnvFile::set($this->file, 'Q', 'say "hi" \\o/');

        self::assertSame('say "hi" \\o/', EnvFile::get($this->file, 'Q'));
    }

    // known bug: EnvFile::get (src/Console/Support/EnvFile.php:39) keeps the "\r" of a CRLF .env: A=1\r\n reads as "1\r"
    #[Group('known-bug')]
    public function testCrlfLineEndings(): void
    {
        file_put_contents($this->file, "A=1\r\nB=2\r\n");

        self::assertSame('1', EnvFile::get($this->file, 'A'));
    }

    // PhpClass

    public function testEmptyAndNonClassFiles(): void
    {
        file_put_contents($this->file, '');
        self::assertNull(PhpClass::nameInFile($this->file));

        file_put_contents($this->file, "<?php\nnamespace A;\ninterface I {}\ntrait T {}\nenum E {}\n");
        self::assertNull(PhpClass::nameInFile($this->file));

        file_put_contents($this->file, "just text, class Foo is mentioned here\n");
        self::assertNull(PhpClass::nameInFile($this->file));
    }

    public function testModifiersAttributesAndBracedNamespace(): void
    {
        file_put_contents($this->file, "<?php\nnamespace A\\B {\n#[\\Attribute]\nfinal readonly class C {}\n}\n");
        self::assertSame('A\B\C', PhpClass::nameInFile($this->file));

        file_put_contents($this->file, "<?php\nnamespace One;\n\$x = static::class;\nabstract class Base {}\nclass Second {}\n");
        self::assertSame('One\Base', PhpClass::nameInFile($this->file), 'the first class wins');

        file_put_contents($this->file, "<?php\nnamespace   /* c */  Spaced ;\nclass /* c */ K {}\n");
        self::assertSame('Spaced\K', PhpClass::nameInFile($this->file));
    }

    public function testFileIsNotIncluded(): void
    {
        file_put_contents($this->file, "<?php\nnamespace NotLoaded;\nthrow new \\Exception('included');\nclass Boom {}\n");

        self::assertSame('NotLoaded\Boom', PhpClass::nameInFile($this->file));
        self::assertFalse(class_exists('NotLoaded\Boom', false));
    }

    // Shell

    public function testCaptureTrimsOutputAndFailsWithNull(): void
    {
        self::assertSame('a b', Shell::capture(['printf', "  a b\n\n"], sys_get_temp_dir()));
        self::assertSame('', Shell::capture(['true'], sys_get_temp_dir()));
        self::assertNull(Shell::capture(['false'], sys_get_temp_dir()));
        self::assertSame(realpath(sys_get_temp_dir()), Shell::capture(['pwd', '-P'], sys_get_temp_dir()), 'runs in $cwd');
    }

    public function testRunEchoesTheCommandAndItsOutput(): void
    {
        $output = new BufferedOutput();

        self::assertSame(0, Shell::run(['sh', '-c', 'echo out; echo err >&2', 'arg with space'], sys_get_temp_dir(), $output));

        $text = $output->fetch();
        self::assertStringContainsString("\$ sh -c 'echo out; echo err >&2' 'arg with space'", $text);
        self::assertStringContainsString('out', $text);
        self::assertStringContainsString('err', $text);
    }

    public function testRunReturnsTheExitCodeAndReadsNoStdin(): void
    {
        self::assertSame(3, Shell::run(['sh', '-c', 'exit 3'], sys_get_temp_dir()));
        // stdin is /dev/null: cat ends at once
        self::assertSame(0, Shell::run(['cat'], sys_get_temp_dir()));
    }

    public function testMustRun(): void
    {
        Shell::mustRun(['true'], sys_get_temp_dir());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('sh -c failed (exit code 2)');

        Shell::mustRun(['sh', '-c', 'exit 2', 'x'], sys_get_temp_dir());
    }

    public function testComposerBinary(): void
    {
        putenv('SILENT_COMPOSER');
        self::assertSame('composer', Shell::composer());

        putenv('SILENT_COMPOSER=/opt/composer.phar');
        self::assertSame('/opt/composer.phar', Shell::composer());
    }

    // ProjectAutoload

    public function testRegistersTheProjectItsModulesAndSilentModulePackages(): void
    {
        self::assertFalse(class_exists('FixtureConsoleAutoload\App'));

        ProjectAutoload::register(self::AUTOLOAD_PROJECT . '/');
        ProjectAutoload::register(self::AUTOLOAD_PROJECT); // the second time: nothing

        self::assertTrue(class_exists('FixtureConsoleAutoload\App'));
        self::assertTrue(class_exists('FixtureConsoleAutoloadMod\ModThing'), 'path lists of psr-4');
        self::assertTrue(class_exists('FixtureConsoleAutoloadVendor\VThing'), 'composer package of type silent-module');
        self::assertFalse(class_exists('FixtureConsoleAutoloadLib\LThing'), 'other packages are not registered');
    }

    public function testRegisterAProjectWithoutComposerJson(): void
    {
        $dir = sys_get_temp_dir() . '/silent-noproject-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            ProjectAutoload::register($dir);
            self::assertTrue(true, 'no exception');
        } finally {
            rmdir($dir);
        }
    }
}
