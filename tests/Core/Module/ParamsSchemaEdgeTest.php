<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Params\Param;
use Silent\Core\Module\Params\ParamField;
use Silent\Core\Module\Params\ParamsSchema;
use Tests\Fixtures\Params\BadMarkupParams;
use Tests\Fixtures\Params\BadRelevantWhenParams;
use Tests\Fixtures\Params\EdgeParams;
use Tests\Fixtures\Params\InstanceChoicesParams;
use Tests\Fixtures\Params\MissingChoicesParams;
use Tests\Fixtures\Params\MixedParams;
use Tests\Fixtures\Params\NoConstructorParams;
use Tests\Fixtures\Params\NullableListParams;
use Tests\Fixtures\Params\NumberChoiceParams;
use Tests\Fixtures\Params\Priority;
use Tests\Fixtures\Params\Size;
use Tests\Fixtures\Params\UnionParams;
use Tests\Fixtures\Params\UntypedParams;

/** ParamsSchema, ParamField and Param: what clients are told of each kind of param */
final class ParamsSchemaEdgeTest extends TestCase
{
    /** @return array<string, ParamField> */
    private static function fields(string $class): array
    {
        $fields = [];
        foreach (ParamsSchema::fields($class) as $field) {
            $fields[$field->name] = $field;
        }

        return $fields;
    }

    public function testEveryKindOfField(): void
    {
        $f = self::fields(EdgeParams::class);

        self::assertSame(ParamField::INTEGER, $f['level']->type);
        self::assertSame([1, 5, '1..5', 3], [$f['level']->min, $f['level']->max, $f['level']->example, $f['level']->default]);

        self::assertTrue($f['timeout']->nullable);
        self::assertFalse($f['timeout']->required);
        self::assertTrue($f['timeout']->hasDefault);
        self::assertNull($f['timeout']->default);
        self::assertSame(ParamField::NUMBER, $f['ratio']->type);

        self::assertSame(ParamField::ENUM, $f['priority']->type);
        self::assertSame([1 => 'Not urgent', 2 => 'Urgent'], $f['priority']->options, 'label() of the enum');
        self::assertSame(1, $f['priority']->default, 'an enum default by its value');
        self::assertSame(Priority::class, $f['priority']->class);
        self::assertTrue($f['fallback']->nullable);

        self::assertSame(ParamField::LIST, $f['ports']->type);
        self::assertSame(ParamField::INTEGER, $f['ports']->items?->type);
        self::assertSame(ParamField::INTEGER, $f['counts']->items?->type, 'items: integer is int');
        self::assertSame(ParamField::ENUM, $f['priorities']->items?->type);
        self::assertSame([1 => 'Not urgent', 2 => 'Urgent'], $f['priorities']->items?->options);
        self::assertSame(ParamField::OBJECT, $f['sizes']->items?->type);
        self::assertSame(['width', 'height'], array_map(static fn (ParamField $x): string => $x->name, $f['sizes']->items?->fields ?? []));
        self::assertSame(Size::class, $f['sizes']->items?->class);
        self::assertTrue($f['sizes']->items?->required);

        self::assertSame(ParamField::BOOLEAN, $f['flag']->type);
        self::assertSame('flag', $f['shown']->relevantWhen);
        self::assertNull($f['shown']->markup);
        self::assertSame(['priority=1|2', 'markdown'], [$f['scenario']->relevantWhen, $f['scenario']->markup]);
        self::assertSame(ParamField::STRING, $f['scenario']->type, 'markup alone does not make a text');
        self::assertSame([ParamField::TEXT, '@note'], [$f['message']->type, $f['message']->markup]);
        self::assertFalse($f['note']->required);
    }

    public function testDescribeLeavesOutWhatIsNotSet(): void
    {
        $described = [];
        foreach (ParamsSchema::describe(EdgeParams::class) as $field) {
            $described[$field['name']] = $field;
        }

        self::assertSame(['name' => 'level', 'type' => 'integer', 'label' => 'Level', 'required' => false, 'nullable' => false,
            'example' => '1..5', 'default' => 3, 'hasDefault' => true, 'min' => 1, 'max' => 5], $described['level']);
        self::assertArrayNotHasKey('secret', $described['level']);
        self::assertArrayNotHasKey('class', $described['priority']);
        self::assertArrayNotHasKey('options', $described['ports']);
        self::assertSame('integer', $described['ports']['items']['type']);
        self::assertSame(['width', 'height'], array_column($described['sizes']['items']['fields'], 'name'));
        self::assertSame(['flag', 'priority=1|2', 'markdown', '@note'], [$described['shown']['relevantWhen'], $described['scenario']['relevantWhen'], $described['scenario']['markup'], $described['message']['markup']]);
        self::assertArrayNotHasKey('markup', $described['shown']);
        self::assertArrayNotHasKey('relevantWhen', $described['message']);
        foreach (['placeholder', 'visible', 'source', 'editor'] as $gone) {
            self::assertArrayNotHasKey($gone, $described['message']);
        }
        self::assertSame([], $described['ports']['default'], 'an empty list is a default');
        self::assertArrayHasKey('default', $described['note'], 'a null default is a default');
    }

    public function testARequiredFieldHasNoDefault(): void
    {
        $size = ParamsSchema::describe(NullableListParams::class)[0];

        self::assertTrue($size['required']);
        self::assertFalse($size['hasDefault']);
        self::assertArrayNotHasKey('default', $size);
        self::assertSame('object', $size['type']);

        $weights = ParamsSchema::describe(NullableListParams::class)[1];
        self::assertSame(['list', true, 'number'], [$weights['type'], $weights['nullable'], $weights['items']['type']]);
        self::assertSame('boolean', ParamsSchema::describe(NullableListParams::class)[2]['items']['type']);
    }

    public function testChoicesOfEveryShape(): void
    {
        $f = self::fields(NumberChoiceParams::class);

        self::assertSame(ParamField::INTEGER, $f['amount']->type, 'choices do not make an enum');
        self::assertSame([-1001 => 'Team', 42 => 'Me'], $f['chat']->options(), 'number keys stay values');
        self::assertSame([], $f['broken']->options(), 'a choices method that throws: none');
        self::assertSame(['x' => 'Ex', 'y' => 'Why'], $f['generated']->options());
        self::assertSame([], $f['odd']->options(), 'not iterable: none');
        self::assertSame([NumberChoiceParams::class, 'chats'], $f['chat']->choicesFrom);
        self::assertNull($f['chat']->options, 'asked each time, not kept');
    }

    // Bug: ParamField::options() takes a list of numbers ([100, 200]) as value => label, so the values become 0, 1
    #[Group('known-bug')]
    public function testChoicesAsAListOfNumbersAreValues(): void
    {
        self::assertSame([100 => '100', 200 => '200'], self::fields(NumberChoiceParams::class)['amount']->options());
    }

    public function testOptionsOfAnEnumWinOverChoices(): void
    {
        $field = new ParamField('x', ParamField::ENUM, 'X', options: ['a' => 'A'], choicesFrom: [NumberChoiceParams::class, 'chats']);

        self::assertSame(['a' => 'A'], $field->options());
        self::assertNull((new ParamField('x', ParamField::STRING, 'X'))->options());
    }

    public function testSecretInTheArray(): void
    {
        $field = new ParamField('token', ParamField::STRING, 'Token', secret: true);

        self::assertTrue($field->toArray()['secret']);
        self::assertArrayNotHasKey('secret', (new ParamField('t', ParamField::STRING, 'T'))->toArray());
    }

    /** @return iterable<string, array{class-string, string}> */
    public static function refusedClasses(): iterable
    {
        yield 'two types' => [UnionParams::class, 'one type'];
        yield 'mixed' => [MixedParams::class, 'no param of type mixed'];
        yield 'no type' => [UntypedParams::class, 'one type'];
        yield 'choices not there' => [MissingChoicesParams::class, 'choices "nowhere" is not a static method'];
        yield 'choices not static' => [InstanceChoicesParams::class, 'choices "names" is not a static method'];
        yield 'bad relevantWhen' => [BadRelevantWhenParams::class, 'Param relevantWhen: "a == b" is not name, !name, name=value or name=a|b'];
        yield 'bad markup' => [BadMarkupParams::class, 'Param markup: "bbcode" is not markdown, html or @param'];
    }

    /** @param class-string $class */
    #[DataProvider('refusedClasses')]
    public function testClassesThatCannotBeDescribed(string $class, string $message): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        ParamsSchema::fields($class);
    }

    public function testAClassWithoutConstructorHasNoFields(): void
    {
        self::assertSame([], ParamsSchema::fields(NoConstructorParams::class));
        self::assertSame([], ParamsSchema::describe(NoConstructorParams::class));
    }

    public function testTheFieldsAreKept(): void
    {
        self::assertSame(ParamsSchema::fields(EdgeParams::class), ParamsSchema::fields(EdgeParams::class));
    }

    /** @return iterable<array{string, string}> */
    public static function names(): iterable
    {
        yield ['navigationTimeout', 'Navigation timeout'];
        yield ['NavigationTimeout', 'Navigation timeout'];
        yield ['navigation_timeout', 'Navigation timeout'];
        yield ['api-key', 'Api key'];
        yield ['a__b--c', 'A b c'];
        yield ['level2Up', 'Level2 up'];
        yield ['URL', 'Url'];
        yield ['x', 'X'];
        yield ['', ''];
    }

    #[DataProvider('names')]
    public function testWords(string $name, string $words): void
    {
        self::assertSame($words, ParamsSchema::words($name));
    }

    /** @return iterable<array{string}> */
    public static function goodRelevantWhen(): iterable
    {
        yield ['wait'];
        yield ['!wait'];
        yield ['does=link'];
        yield ['does=scenario|link'];
        yield ['_x1=a b'];
        yield ['!a=b'];
    }

    #[DataProvider('goodRelevantWhen')]
    public function testRelevantWhenForms(string $relevantWhen): void
    {
        self::assertSame($relevantWhen, (new Param(relevantWhen: $relevantWhen))->relevantWhen);
    }

    /** @return iterable<array{string}> */
    public static function badRelevantWhen(): iterable
    {
        yield [''];
        yield ['=x'];
        yield ['a='];
        yield ['a=b|'];
        yield ['a=|b'];
        yield ['1abc'];
        yield ['!!a'];
        yield ['a b'];
    }

    #[DataProvider('badRelevantWhen')]
    public function testRelevantWhenRefused(string $relevantWhen): void
    {
        $this->expectException(\LogicException::class);
        new Param(relevantWhen: $relevantWhen);
    }

    /** @return iterable<array{string}> */
    public static function goodMarkup(): iterable
    {
        yield ['markdown'];
        yield ['html'];
        yield ['@format'];
        yield ['@_x1'];
    }

    #[DataProvider('goodMarkup')]
    public function testMarkupForms(string $markup): void
    {
        self::assertSame($markup, (new Param(markup: $markup))->markup);
    }

    /** @return iterable<array{string}> */
    public static function badMarkup(): iterable
    {
        yield [''];
        yield ['plain'];
        yield ['Markdown'];
        yield ['HTML'];
        yield ['@'];
        yield ['@1x'];
        yield ['@a b'];
        yield ['format'];
        yield ['markdown|html'];
    }

    #[DataProvider('badMarkup')]
    public function testMarkupRefused(string $markup): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("Param markup: \"$markup\" is not markdown, html or @param");
        new Param(markup: $markup);
    }

    public function testKindOfAType(): void
    {
        self::assertSame(['type' => ParamField::TEXT], ParamsSchema::kind('x', 'string', new Param(multiline: true)));
        self::assertSame(ParamField::LIST, ParamsSchema::kind('x', 'array', new Param())['type']);
        self::assertSame(ParamField::STRING, ParamsSchema::kind('x', 'array', new Param())['items']->type, 'items default to string');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('x items: no param of type No\Such');
        ParamsSchema::kind('x', 'array', new Param(items: 'No\Such'));
    }
}
