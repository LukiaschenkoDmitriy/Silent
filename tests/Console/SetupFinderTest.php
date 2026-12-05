<?php declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\TestCase;
use Silent\Console\Support\SetupFinder;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

final class SetupFinderTest extends TestCase
{
    private const PROJECTS = __DIR__ . '/../Fixtures/Projects';

    public function testFindScansSrcWithoutLoading(): void
    {
        self::assertSame(['FixtureOne\AppSetup', 'FixtureOne\Nested\NotASetup'], SetupFinder::find(self::PROJECTS . '/One'));
        self::assertSame(['FixtureTwo\ASetup', 'FixtureTwo\BSetup'], SetupFinder::find(self::PROJECTS . '/Two'));
        self::assertSame([], SetupFinder::find(self::PROJECTS . '/Empty'));
        self::assertFalse(class_exists('FixtureOne\AppSetup', false));
    }

    public function testResolveRegistersTheProjectAutoloadAndKeepsSubclasses(): void
    {
        self::assertSame('FixtureOne\AppSetup', SetupFinder::resolve(self::PROJECTS . '/One'));
        // modules/*/composer.json are registered too
        self::assertTrue(class_exists('FixtureOneExtra\ExtraModule'));
    }

    public function testResolveGivenClass(): void
    {
        self::assertSame('FixtureTwo\BSetup', SetupFinder::resolve(self::PROJECTS . '/Two', '\FixtureTwo\BSetup'));
    }

    public function testResolveSeveralNeedsAChoice(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Several Setup classes');

        SetupFinder::resolve(self::PROJECTS . '/Two');
    }

    public function testResolveSeveralAsksWhenInteractive(): void
    {
        $input = new ArrayInput([]);
        $input->setStream(self::stream("1\n"));
        $io = new SymfonyStyle($input, new BufferedOutput());

        self::assertSame('FixtureTwo\BSetup', SetupFinder::resolve(self::PROJECTS . '/Two', null, $io));
    }

    public function testResolveNoSetup(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No Setup class');

        SetupFinder::resolve(self::PROJECTS . '/Empty');
    }

    public function testResolveNotASetup(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('does not extend');

        SetupFinder::resolve(self::PROJECTS . '/One', 'FixtureOne\Plain');
    }

    /** @return resource */
    private static function stream(string $content)
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
