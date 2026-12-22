<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsMapper;
use Tests\Fixtures\Params\Backend;
use Tests\Fixtures\Params\DisplayParams;
use Tests\Fixtures\Params\EdgeParams;
use Tests\Fixtures\Params\NoConstructorParams;
use Tests\Fixtures\Params\NullableListParams;
use Tests\Fixtures\Params\Priority;
use Tests\Fixtures\Params\Shade;
use Tests\Fixtures\Params\Size;

/** ParamsMapper: what each kind of param takes, what it refuses, and the errors by path */
final class ParamsMapperEdgeTest extends TestCase
{
    /** @return array<string, string> the errors of mapping $raw, [] when it maps */
    private static function errors(string $class, mixed $raw): array
    {
        try {
            ParamsMapper::map($class, $raw);
        } catch (InvalidParamsException $e) {
            return $e->errors;
        }

        return [];
    }

    /** @return iterable<string, array{array<string, mixed>, string, mixed}> */
    public static function accepted(): iterable
    {
        yield 'int' => [['level' => 4], 'level', 4];
        yield 'int as string' => [['level' => '5'], 'level', 5];
        yield 'int with spaces' => [['level' => ' 2 '], 'level', 2];
        yield 'int as whole float' => [['level' => 1.0], 'level', 1];
        yield 'int at min' => [['level' => 1], 'level', 1];
        yield 'negative int' => [['timeout' => '-7'], 'timeout', -7];
        yield 'nullable int null' => [['timeout' => null], 'timeout', null];
        yield 'float as string' => [['ratio' => '0.25'], 'ratio', 0.25];
        yield 'float from int' => [['ratio' => 2], 'ratio', 2.0];
        yield 'float with spaces' => [['ratio' => ' 1e2 '], 'ratio', 100.0];
        yield 'int enum' => [['priority' => 2], 'priority', Priority::High];
        yield 'int enum as string' => [['priority' => '2'], 'priority', Priority::High];
        yield 'nullable enum null' => [['fallback' => null], 'fallback', null];
        yield 'non-nullable null: the default' => [['priority' => null], 'priority', Priority::Low];
        yield 'bool true' => [['flag' => true], 'flag', true];
        yield 'bool "yes"' => [['flag' => 'yes'], 'flag', true];
        yield 'bool "on"' => [['flag' => 'on'], 'flag', true];
        yield 'bool 1' => [['flag' => 1], 'flag', true];
        yield 'bool "off"' => [['flag' => 'off'], 'flag', false];
        yield 'bool "0"' => [['flag' => '0'], 'flag', false];
        yield 'bool empty string' => [['flag' => ''], 'flag', false];
        yield 'string from int' => [['shown' => 5], 'shown', '5'];
        yield 'string from float' => [['shown' => 1.5], 'shown', '1.5'];
        yield 'empty string' => [['shown' => ''], 'shown', ''];
        yield 'nullable string null' => [['note' => null], 'note', null];
        yield 'one value for a list' => [['ports' => '8080'], 'ports', [8080]];
        yield 'list of int strings' => [['ports' => ['1', 2, '3']], 'ports', [1, 2, 3]];
        yield 'empty list' => [['ports' => []], 'ports', []];
        yield 'list of enums' => [['priorities' => [2, '1']], 'priorities', [Priority::High, Priority::Low]];
        yield 'list of objects' => [['sizes' => [['width' => '3', 'height' => 4]]], 'sizes', [new Size(3, 4)]];
    }

    /** @param array<string, mixed> $raw */
    #[DataProvider('accepted')]
    public function testAccepted(array $raw, string $name, mixed $expected): void
    {
        $params = ParamsMapper::map(EdgeParams::class, $raw);

        self::assertEquals($expected, $params->{$name});
        if (!is_object($expected) && !is_array($expected)) {
            self::assertSame($expected, $params->{$name});
        }
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, string>}> */
    public static function refused(): iterable
    {
        yield 'int above max' => [['level' => 6], ['level' => 'at most 5']];
        yield 'int below min' => [['level' => 0], ['level' => 'at least 1']];
        yield 'int as string above max' => [['level' => '9'], ['level' => 'at most 5']];
        yield 'fraction for int' => [['level' => 2.5], ['level' => 'a whole number']];
        yield 'decimal string for int' => [['level' => '2.0'], ['level' => 'a whole number']];
        yield 'empty string for int' => [['level' => ''], ['level' => 'a whole number']];
        yield 'bool for int' => [['level' => true], ['level' => 'a whole number']];
        yield 'array for int' => [['level' => [1]], ['level' => 'a whole number']];
        yield 'text for float' => [['ratio' => 'abc'], ['ratio' => 'a number']];
        yield 'bool for float' => [['ratio' => false], ['ratio' => 'a number']];
        yield 'unknown enum value' => [['priority' => 3], ['priority' => 'one of 1, 2']];
        yield 'enum by case name' => [['priority' => 'High'], ['priority' => 'one of 1, 2']];
        yield 'enum as float' => [['priority' => 1.5], ['priority' => 'one of 1, 2']];
        yield 'not a bool' => [['flag' => 'maybe'], ['flag' => 'true or false']];
        yield 'int 2 for bool' => [['flag' => 2], ['flag' => 'true or false']];
        yield 'bool for string' => [['shown' => true], ['shown' => 'a string']];
        yield 'array for string' => [['shown' => ['a']], ['shown' => 'a string']];
        yield 'map for a list' => [['ports' => ['a' => 1]], ['ports' => 'a list ([...])']];
        yield 'bad item of a list' => [['ports' => [1, 'x', 3]], ['ports[1]' => 'a whole number']];
        yield 'item out of range in a list' => [['priorities' => [1, 7]], ['priorities[1]' => 'one of 1, 2']];
        yield 'an object for a list of objects' => [['sizes' => ['width' => 1, 'height' => 2]], ['sizes' => 'a list ([...])']];
        yield 'bad object in a list' => [['sizes' => [['width' => 1, 'height' => 1], ['width' => 0]]], ['sizes[1].width' => 'at least 1', 'sizes[1].height' => 'required']];
        // the fields of the object are then told required too
        yield 'list for an object' => [['sizes' => [[1, 2]]], ['sizes[0]' => 'an object of params ({"name": value})', 'sizes[0].width' => 'required', 'sizes[0].height' => 'required']];
        // the fields of the object are then told required too
        yield 'string for an object' => [['sizes' => ['big']], ['sizes[0]' => 'an object of params ({"name": value})', 'sizes[0].width' => 'required', 'sizes[0].height' => 'required']];
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, string> $errors
     */
    #[DataProvider('refused')]
    public function testRefused(array $raw, array $errors): void
    {
        self::assertSame($errors, self::errors(EdgeParams::class, $raw));
    }

    /** @return iterable<string, array{mixed}> */
    public static function notAnObject(): iterable
    {
        yield 'a list' => [[1, 2]];
        yield 'a string' => ['level=3'];
        yield 'an int' => [3];
        yield 'true' => [true];
    }

    #[DataProvider('notAnObject')]
    public function testParamsThatAreNoObject(mixed $raw): void
    {
        self::assertSame(['' => 'an object of params ({"name": value})'], self::errors(EdgeParams::class, $raw));
    }

    public function testErrorsOfEveryParamAtOnce(): void
    {
        self::assertSame(
            ['level' => 'at most 5', 'ratio' => 'a number', 'ports[0]' => 'a whole number', 'sizes[0].height' => 'required'],
            self::errors(EdgeParams::class, ['level' => 99, 'ratio' => 'x', 'ports' => ['p'], 'sizes' => [['width' => 1]]]),
        );
    }

    public function testTheMessageNamesTheClassAndEachPath(): void
    {
        $e = new InvalidParamsException(EdgeParams::class, ['' => 'not built', 'a.b' => 'required']);

        self::assertSame('Invalid params (EdgeParams): not built; a.b: required', $e->getMessage());
        self::assertSame(EdgeParams::class, $e->class);
        self::assertInstanceOf(\InvalidArgumentException::class, $e);
    }

    public function testJsonObjectsAsStdClass(): void
    {
        $raw = json_decode('{"level": "2", "sizes": [{"width": 5, "height": 6}], "priority": 2}', false, flags: JSON_THROW_ON_ERROR);
        $params = ParamsMapper::map(EdgeParams::class, $raw);

        self::assertSame(2, $params->level);
        self::assertEquals([new Size(5, 6)], $params->sizes);
        self::assertSame(Priority::High, $params->priority);
    }

    public function testUnknownKeysAreLeftOut(): void
    {
        self::assertEquals(new EdgeParams(), ParamsMapper::map(EdgeParams::class, ['nope' => 1, 'other' => [1, 2]]));
        self::assertSame(['nope', 'other'], ParamsMapper::unknown(EdgeParams::class, ['nope' => 1, 'level' => 2, 'other' => 3]));
        self::assertSame([], ParamsMapper::unknown(EdgeParams::class, null));
        self::assertSame([], ParamsMapper::unknown(EdgeParams::class, [1, 2]), 'no object: nothing to tell');
        self::assertSame([], ParamsMapper::unknown(DisplayParams::class, ['size' => [1, 2]]), 'an older key upgrade() changes is known');
    }

    public function testRequiredObjectAndNullableList(): void
    {
        self::assertSame(['size' => 'required'], self::errors(NullableListParams::class, []));
        self::assertSame(['size' => 'required'], self::errors(NullableListParams::class, ['size' => null]), 'null for a non-nullable required param');

        $params = ParamsMapper::map(NullableListParams::class, ['size' => ['width' => 1, 'height' => 2], 'weights' => '1.5', 'switches' => ['true', 'no', 1]]);
        self::assertSame([1.5], $params->weights);
        self::assertSame([true, false, true], $params->switches);
        self::assertNull(ParamsMapper::map(NullableListParams::class, ['size' => ['width' => 1, 'height' => 2], 'weights' => null])->weights);
    }

    public function testAClassWithoutParams(): void
    {
        self::assertInstanceOf(NoConstructorParams::class, ParamsMapper::map(NoConstructorParams::class, ['x' => 1]));
        self::assertSame([], ParamsMapper::toArray(new NoConstructorParams()));
        self::assertSame([], ParamsMapper::normalize(NoConstructorParams::class, ['x' => 1]));
    }

    public function testRoundTrip(): void
    {
        $params = new EdgeParams(level: 4, timeout: 30, ratio: 0.5, priority: Priority::High, fallback: Priority::Low,
            ports: [80, 443], priorities: [Priority::High], sizes: [new Size(1, 2)], flag: true, shown: 's', note: 'n');
        $array = ParamsMapper::toArray($params);

        self::assertSame(['level' => 4, 'timeout' => 30, 'ratio' => 0.5, 'priority' => 2, 'fallback' => 1, 'ports' => [80, 443],
            'priorities' => [2], 'sizes' => [['width' => 1, 'height' => 2]], 'flag' => true, 'shown' => 's', 'scenario' => '',
            'message' => '', 'note' => 'n', 'counts' => []], $array);
        self::assertEquals($params, ParamsMapper::map(EdgeParams::class, $array));
        self::assertEquals($params, ParamsMapper::map(EdgeParams::class, json_decode((string) json_encode($array), true)));
    }

    public function testExport(): void
    {
        self::assertSame('xvfb', ParamsMapper::export(Backend::Xvfb));
        self::assertSame(2, ParamsMapper::export(Priority::High));
        self::assertSame('Dark', ParamsMapper::export(Shade::Dark), 'a pure enum by its name');
        self::assertSame(['a' => [1, 'Light']], ParamsMapper::export(['a' => [Priority::Low, Shade::Light]]));
        self::assertSame(['width' => 1, 'height' => 2], ParamsMapper::export(new Size(1, 2)));
        self::assertNull(ParamsMapper::export(null));
    }

    public function testNormalizeKeepsOnlyTheKeysGiven(): void
    {
        self::assertSame(['level' => 2, 'priority' => 2, 'ports' => [1]], ParamsMapper::normalize(EdgeParams::class, ['ports' => '1', 'priority' => '2', 'level' => '2', 'nope' => 1]));
        self::assertSame([], ParamsMapper::normalize(EdgeParams::class, null));
        self::assertSame(['note' => null], ParamsMapper::normalize(EdgeParams::class, ['note' => null]), 'null kept for a nullable one');

        $this->expectException(InvalidParamsException::class);
        ParamsMapper::normalize(EdgeParams::class, ['level' => 7]);
    }

    // Bug: ParamsMapper::value() maps a null item of a list to null, though the items are not nullable
    #[Group('known-bug')]
    public function testANullItemOfAListIsRefused(): void
    {
        self::assertArrayHasKey('ports[1]', self::errors(EdgeParams::class, ['ports' => [1, null]]));
    }

    // Bug: ParamsMapper::value() casts an int string past PHP_INT_MAX to PHP_INT_MAX, and a float past it to another int
    #[Group('known-bug')]
    public function testAnIntOutOfTheRangeOfPhpIsRefused(): void
    {
        self::assertSame(['timeout' => 'a whole number'], self::errors(EdgeParams::class, ['timeout' => '99999999999999999999']));
        self::assertSame(['timeout' => 'a whole number'], self::errors(EdgeParams::class, ['timeout' => 1.0E20]));
    }

    // Bug: ParamsMapper::value() casts an array given for an enum with (string): "Array to string conversion" warning
    #[Group('known-bug')]
    public function testAnArrayForAnEnumIsRefusedWithoutAWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $no, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $errors = self::errors(EdgeParams::class, ['priority' => [2]]);
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $warnings);
        self::assertSame(['priority' => 'one of 1, 2'], $errors);
    }
}
