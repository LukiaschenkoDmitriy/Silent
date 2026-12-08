<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

use Silent\Core\Module\Params\ParamsSchema;

/**
 * What a run gives to the steps after it: the public properties of the class it returns
 * (ModuleAction::resultClass()), each an output a later step can take as a param.
 *
 *   final class ReplayResult { public function __construct(
 *       /** Events replayed *\/ public readonly int $events,
 *       /** @var list<string> *\/ public readonly array $urls, ...
 *
 * Output: {name, type, label, description, path, items}: type string, integer, number, boolean, list
 * (items: the type of its items), object or any; path is where it is in the result (dots).
 */
final class ResultSchema
{
    /**
     * @param class-string $class
     * @return list<array{name: string, type: string, label: string, description: ?string, path: string, items?: string}>
     */
    public static function describe(string $class): array
    {
        $outputs = [];
        foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }
            $doc = (string) $property->getDocComment();
            if ($doc === '' && $property->isPromoted()) {
                $doc = (string) self::promotedDoc($property);
            }
            $output = [
                'name' => $property->getName(),
                'type' => 'any',
                'label' => ParamsSchema::words($property->getName()),
                'description' => self::docText($doc),
                'path' => $property->getName(),
            ];
            $type = $property->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            $output['type'] = match ($name) {
                'int' => 'integer',
                'float' => 'number',
                'string' => 'string',
                'bool' => 'boolean',
                'array' => preg_match('/@var\s+(?:list|array)<(?:[a-z]+,\s*)?(int|float|string|bool)>/', $doc, $m) ? 'list' : (preg_match('/@var\s+(?:list<|array<int,)/', $doc) ? 'list' : 'object'),
                default => 'any',
            };
            if ($output['type'] === 'list') {
                $output['items'] = match ($m[1] ?? null) {
                    'int' => 'integer',
                    'float' => 'number',
                    'string' => 'string',
                    'bool' => 'boolean',
                    default => 'any',
                };
            }
            unset($m);
            $outputs[] = $output;
        }

        return $outputs;
    }

    /** The doc comment a promoted property has before its parameter in the constructor */
    private static function promotedDoc(\ReflectionProperty $property): ?string
    {
        $constructor = $property->getDeclaringClass()->getConstructor();
        $file = $constructor?->getFileName();
        if ($file === false || $file === null) {
            return null;
        }
        $lines = array_slice(file($file) ?: [], $constructor->getStartLine() - 1, $constructor->getEndLine() - $constructor->getStartLine() + 1);
        $code = implode('', $lines);
        if (preg_match('#(/\*\*(?:(?!\*/).)*\*/)\s*(?:\#\[[^\]]*\]\s*)*(?:public|protected|private)?\s*(?:readonly\s+)?[?\w\\\\|]+\s+\$' . preg_quote($property->getName(), '#') . '\b#s', $code, $m)) {
            return $m[1];
        }

        return null;
    }

    private static function docText(string $doc): ?string
    {
        $doc = (string) preg_replace(['#^\s*/\*\*#', '#\*/\s*$#'], '', $doc);
        $text = [];
        foreach (explode("\n", $doc) as $line) {
            $line = trim(ltrim(trim($line), '*'));
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            $text[] = $line;
        }

        return $text === [] ? null : implode(' ', $text);
    }
}
