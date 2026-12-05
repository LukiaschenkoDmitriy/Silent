<?php declare(strict_types=1);

namespace Silent\Console\Support;

use Silent\Core\Setup\CoreSetup;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Setup classes of a project: the CoreSetup subclasses in src/ */
final class SetupFinder
{
    /** @return list<string> classes in <dir>/src that look like a Setup (not loaded) */
    public static function find(string $dir): array
    {
        if (!is_dir("$dir/src")) {
            return [];
        }

        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$dir/src", \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (!str_contains($code, 'CoreSetup') && !str_contains($code, 'SetupInterface')) {
                continue;
            }
            if (($class = PhpClass::nameInFile($file->getPathname())) !== null) {
                $found[] = $class;
            }
        }
        sort($found);

        return $found;
    }

    /**
     * The Setup to use: $class when given, else the only one in src/, else a choice on $io.
     * Pass $io only when the input is interactive. Registers the project autoload first.
     *
     * @return class-string<CoreSetup>
     */
    public static function resolve(string $dir, ?string $class = null, ?SymfonyStyle $io = null): string
    {
        $candidates = $class !== null ? [ltrim($class, '\\')] : self::find($dir);
        if ($candidates === []) {
            throw new \RuntimeException("No Setup class in $dir/src: create one with core:install, or pass the class name");
        }

        ProjectAutoload::register($dir);

        $loadable = array_values(array_filter($candidates, static fn (string $c): bool => is_subclass_of($c, CoreSetup::class)));
        if ($loadable === []) {
            throw new \RuntimeException(sprintf(
                '%s is not loadable or does not extend %s: check the composer autoload and run composer dump-autoload',
                implode(', ', $candidates),
                CoreSetup::class,
            ));
        }

        if (count($loadable) === 1) {
            return $loadable[0];
        }
        if ($io === null) {
            throw new \RuntimeException('Several Setup classes, pass one: ' . implode(', ', $loadable));
        }

        return (string) $io->choice('Which setup?', $loadable, $loadable[0]);
    }
}
