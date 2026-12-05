<?php declare(strict_types=1);

namespace Silent\Console\Support;

/**
 * Reads class names from PHP files with the tokenizer, so files are never included.
 */
final class PhpClass
{
    /** Fully qualified name of the first class declared in a PHP file, without loading it */
    public static function nameInFile(string $file): ?string
    {
        $tokens = \PhpToken::tokenize((string) file_get_contents($file));
        $namespace = '';
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->is(T_NAMESPACE)) {
                $next = self::nextMeaningful($tokens, $i);
                if ($next !== null && $tokens[$next]->is([T_NAME_QUALIFIED, T_STRING])) {
                    $namespace = $tokens[$next]->text;
                }
                continue;
            }

            if ($tokens[$i]->is(T_CLASS)) {
                // skip "Foo::class" and anonymous "new class"
                $prev = self::prevMeaningful($tokens, $i);
                if ($prev !== null && $tokens[$prev]->is([T_DOUBLE_COLON, T_NEW])) {
                    continue;
                }

                $next = self::nextMeaningful($tokens, $i);
                if ($next !== null && $tokens[$next]->is(T_STRING)) {
                    return ltrim($namespace . '\\' . $tokens[$next]->text, '\\');
                }
            }
        }

        return null;
    }

    /** @param \PhpToken[] $tokens */
    private static function nextMeaningful(array $tokens, int $i): ?int
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            if (!$tokens[$j]->isIgnorable()) {
                return $j;
            }
        }

        return null;
    }

    /** @param \PhpToken[] $tokens */
    private static function prevMeaningful(array $tokens, int $i): ?int
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            if (!$tokens[$j]->isIgnorable()) {
                return $j;
            }
        }

        return null;
    }
}
