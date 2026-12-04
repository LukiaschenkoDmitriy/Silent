<?php declare(strict_types=1);

namespace Silent\Console\Module;

use Silent\Core\Module\ModuleInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds modules available to a project:
 *   - local:  <projectDir>/modules/<Module>/
 *   - vendor: composer packages of type "silent-module" (from vendor/composer/installed.json)
 *
 * ContainerLoader resolves a module root as dirname(<class file>, 2), so a module class always
 * lives one directory below the root (src/<Name>.php for generated modules). Those files are
 * scanned, and every non-abstract class implementing ModuleInterface is reported.
 */
final class ModuleFinder
{
    public const MODULES_DIR = 'modules';
    public const COMPOSER_TYPE = 'silent-module';

    public function __construct(
        #[Autowire(param: 'silent.project_dir')]
        private readonly string $projectDir,
    ) {}

    /** @return ModuleInfo[] */
    public function find(): array
    {
        $modules = [];

        foreach (glob($this->projectDir . '/' . self::MODULES_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            array_push($modules, ...$this->inspect($dir, ModuleInfo::SOURCE_LOCAL));
        }

        foreach ($this->vendorDirs() as $dir) {
            array_push($modules, ...$this->inspect($dir, ModuleInfo::SOURCE_VENDOR));
        }

        usort($modules, static fn (ModuleInfo $a, ModuleInfo $b): int => [$a->source, $a->class] <=> [$b->source, $b->class]);

        return $modules;
    }

    /** @return ModuleInfo[] */
    private function inspect(string $dir, string $source): array
    {
        $modules = [];

        foreach (glob($dir . '/*/*.php') ?: [] as $file) {
            if (basename(dirname($file)) === 'config') {
                continue;
            }

            $class = $this->classInFile($file);
            if ($class === null) {
                continue;
            }

            if (!class_exists($class)) {
                // Only report it when the file really looks like a module, to keep plain classes out
                if ($this->looksLikeModule($file)) {
                    $modules[] = new ModuleInfo($class, $dir, $source, error: 'class is not autoloaded');
                }
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->implementsInterface(ModuleInterface::class)) {
                continue;
            }

            try {
                $description = $class::getDescription();
                $modules[] = new ModuleInfo($class, $dir, $source, $description);
            } catch (\Throwable $e) {
                $modules[] = new ModuleInfo($class, $dir, $source, error: 'getDescription() failed: ' . $e->getMessage());
            }
        }

        return $modules;
    }

    /** @return string[] */
    private function vendorDirs(): array
    {
        $installed = $this->projectDir . '/vendor/composer/installed.json';
        if (!is_file($installed)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($installed), true);
        $packages = $data['packages'] ?? $data ?? [];
        $dirs = [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            if (($package['type'] ?? null) !== self::COMPOSER_TYPE || !isset($package['install-path'])) {
                continue;
            }

            $dir = realpath(dirname($installed) . '/' . $package['install-path']);
            if ($dir !== false) {
                $dirs[] = $dir;
            }
        }

        return $dirs;
    }

    private function classInFile(string $file): ?string
    {
        $tokens = \PhpToken::tokenize((string) file_get_contents($file));
        $namespace = '';
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->is(T_NAMESPACE)) {
                $next = $this->nextMeaningful($tokens, $i);
                if ($next !== null && $tokens[$next]->is([T_NAME_QUALIFIED, T_STRING])) {
                    $namespace = $tokens[$next]->text;
                }
                continue;
            }

            if ($tokens[$i]->is(T_CLASS)) {
                // skip "Foo::class" and anonymous "new class"
                $prev = $this->prevMeaningful($tokens, $i);
                if ($prev !== null && $tokens[$prev]->is([T_DOUBLE_COLON, T_NEW])) {
                    continue;
                }

                $next = $this->nextMeaningful($tokens, $i);
                if ($next !== null && $tokens[$next]->is(T_STRING)) {
                    return ltrim($namespace . '\\' . $tokens[$next]->text, '\\');
                }
            }
        }

        return null;
    }

    private function looksLikeModule(string $file): bool
    {
        $code = (string) file_get_contents($file);

        return str_contains($code, 'Silent\Core\Module\Module') || str_contains($code, 'ModuleInterface');
    }

    /** @param \PhpToken[] $tokens */
    private function nextMeaningful(array $tokens, int $i): ?int
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            if (!$tokens[$j]->isIgnorable()) {
                return $j;
            }
        }

        return null;
    }

    /** @param \PhpToken[] $tokens */
    private function prevMeaningful(array $tokens, int $i): ?int
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (!$tokens[$j]->isIgnorable()) {
                return $j;
            }
        }

        return null;
    }
}
