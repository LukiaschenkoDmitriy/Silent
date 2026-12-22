<?php declare(strict_types=1);

namespace Tests\Builder;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Silent\Core\Builder\JsFileBuilder;

class JsFileBuilderEdgeTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/Builder';

    public function testScalarsBooleansNullsAndListIndexes(): void
    {
        $script = JsFileBuilder::build(self::FIXTURES . '/scalars.js', [
            'flag' => false,
            'nothing' => null,
            'list' => ['a', 'b'],
        ]);

        $this->assertSame('const a = false; const b = null; const c = b;', $script);
    }

    public function testEmptyTemplateGivesEmptyScript(): void
    {
        $this->assertSame('', JsFileBuilder::build(self::FIXTURES . '/empty.js'));
    }

    public function testDirectoryIsNotATemplate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Template not found: ' . self::FIXTURES);

        JsFileBuilder::build(self::FIXTURES);
    }

    public function testFromStringWithoutPlaceholdersIsUnchanged(): void
    {
        $this->assertSame('return 1 + {2};', JsFileBuilder::buildFromString('return 1 + {2};'));
        $this->assertSame('', JsFileBuilder::buildFromString(''));
    }

    public function testFromStringFilters(): void
    {
        $template = "{{ s }}|{{s|raw}}|{{ s | json }}|{{ u|json }}|{{ o|json }}|{{ e|json }}";
        $out = JsFileBuilder::buildFromString($template, [
            's' => 'a/"b"',
            'u' => 'Привіт',
            'o' => ['x' => 1, 'y' => [true, null]],
            'e' => [],
        ]);

        $this->assertSame('a/"b"|a/"b"|"a/\"b\""|"Привіт"|{"x":1,"y":[true,null]}|[]', $out);
    }

    public function testFromStringNumbersAndTrue(): void
    {
        $this->assertSame('1.5 0 true', JsFileBuilder::buildFromString('{{ f }} {{ i }} {{ t }}', ['f' => 1.5, 'i' => 0, 't' => true]));
    }

    public function testStringableIsCastRaw(): void
    {
        $value = new class implements \Stringable {
            public function __toString(): string
            {
                return 'stringy';
            }
        };

        $this->assertSame('x=stringy', JsFileBuilder::buildFromString('x={{ v }}', ['v' => $value]));
    }

    public function testArrayWithoutJsonFilterIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Parameter 'v' is not scalar, use {{ v|json }}");

        JsFileBuilder::buildFromString('{{ v }}', ['v' => [1]]);
    }

    public function testObjectWithoutJsonFilterIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        JsFileBuilder::buildFromString('{{ v }}', ['v' => new \stdClass()]);
    }

    public function testMissingParameterNamesTheSource(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Missing parameter 'a.b' for template my-source");

        JsFileBuilder::buildFromString('{{ a.b }}', ['a' => 'scalar'], 'my-source');
    }

    public function testMissingParameterDefaultSource(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Missing parameter 'x' for template inline template");

        JsFileBuilder::buildFromString('{{ x }}');
    }

    public function testNullValueIsPresentNotMissing(): void
    {
        $this->assertSame('null', JsFileBuilder::buildFromString('{{ a.b|json }}', ['a' => ['b' => null]]));
    }

    public function testUnknownFilterAndBadNamesAreLeftAlone(): void
    {
        $template = '{{ a|upper }} {{ a-b }} {{}} {a}';

        $this->assertSame($template, JsFileBuilder::buildFromString($template, ['a' => 1]));
    }

    public function testJsonOfInvalidUtf8Throws(): void
    {
        $this->expectException(\JsonException::class);

        JsFileBuilder::buildFromString('{{ v|json }}', ['v' => "\xB1\x31"]);
    }

    public function testRepeatedPlaceholder(): void
    {
        $this->assertSame('7-7-7', JsFileBuilder::buildFromString('{{n}}-{{ n }}-{{  n  }}', ['n' => 7]));
    }
}
