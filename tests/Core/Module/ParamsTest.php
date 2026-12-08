<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Module;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamField;
use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\Module\Params\ParamsSchema;
use Tests\Fixtures\Params\Backend;
use Tests\Fixtures\Params\DisplayParams;
use Tests\Fixtures\Params\RequiredParams;
use Tests\Fixtures\Params\Size;

final class ParamsTest extends TestCase
{
    public function testChoicesAreAskedEachTime(): void
    {
        $describe = static fn (): array => ParamsSchema::describe(\Tests\Fixtures\Params\ChoiceParams::class)[0];
        self::assertSame(['a' => 'A', 'b' => 'B'], $describe()['options']);
        self::assertSame('string', $describe()['type']);

        \Tests\Fixtures\Params\ChoiceParams::$names = ['c'];
        self::assertSame(['c' => 'C'], $describe()['options']);
        self::assertSame('zz', ParamsMapper::map(\Tests\Fixtures\Params\ChoiceParams::class, ['name' => 'zz'])->name);
    }

    public function testSchemaFromTheConstructor(): void
    {
        $fields = [];
        foreach (ParamsSchema::fields(DisplayParams::class) as $field) {
            $fields[$field->name] = $field;
        }

        self::assertSame(['backend', 'required', 'speed', 'window', 'domains', 'script', 'retries'], array_keys($fields));
        self::assertSame(ParamField::ENUM, $fields['backend']->type);
        self::assertSame(['xorg' => 'Xorg', 'xvfb' => 'Xvfb'], $fields['backend']->options);
        self::assertSame('Server', $fields['backend']->label);
        self::assertSame('xorg', $fields['backend']->default);
        self::assertSame('Fail the session without a display', $fields['required']->description);
        self::assertSame('Required', $fields['required']->label);
        self::assertSame(ParamField::NUMBER, $fields['speed']->type);
        self::assertSame(10, $fields['speed']->max);
        self::assertSame(ParamField::OBJECT, $fields['window']->type);
        self::assertTrue($fields['window']->nullable);
        self::assertSame(['width', 'height'], array_map(static fn (ParamField $f): string => $f->name, $fields['window']->fields ?? []));
        self::assertSame(ParamField::LIST, $fields['domains']->type);
        self::assertSame(ParamField::STRING, $fields['domains']->items?->type);
        self::assertSame(ParamField::TEXT, $fields['script']->type);
        self::assertFalse($fields['retries']->required);
    }

    public function testRequiredWithoutDefaultAndNotNullable(): void
    {
        [$recording, $note] = ParamsSchema::fields(RequiredParams::class);

        self::assertTrue($recording->required);
        self::assertFalse($note->required);
        self::assertTrue($note->nullable);
    }

    public function testDescribeAsJson(): void
    {
        $backend = ParamsSchema::describe(DisplayParams::class)[0];

        self::assertSame(['name' => 'backend', 'type' => 'enum', 'label' => 'Server', 'required' => false, 'nullable' => false,
            'description' => 'Which X server', 'options' => ['xorg' => 'Xorg', 'xvfb' => 'Xvfb'], 'default' => 'xorg', 'hasDefault' => true], $backend);
        self::assertArrayNotHasKey('class', $backend);
        // a null default is still a default
        self::assertArrayHasKey('default', ParamsSchema::describe(DisplayParams::class)[3]);
    }

    public function testMapsWithDefaultsAndCoercion(): void
    {
        $params = ParamsMapper::map(DisplayParams::class, [
            'backend' => 'xvfb',
            'required' => 'true',
            'speed' => '1.5',
            'window' => ['width' => '1280', 'height' => 900],
            'domains' => 'example.com',
            'retries' => 3.0,
        ]);

        self::assertSame(Backend::Xvfb, $params->backend);
        self::assertTrue($params->required);
        self::assertSame(1.5, $params->speed);
        self::assertEquals(new Size(1280, 900), $params->window);
        self::assertSame(['example.com'], $params->domains);
        self::assertSame('', $params->script);
        self::assertSame(3, $params->retries);
    }

    public function testNothingGivenIsTheDefaults(): void
    {
        self::assertEquals(new DisplayParams(), ParamsMapper::map(DisplayParams::class, null));
        self::assertEquals(new DisplayParams(), ParamsMapper::map(DisplayParams::class, []));
    }

    public function testEveryErrorByPath(): void
    {
        try {
            ParamsMapper::map(DisplayParams::class, [
                'backend' => 'wayland',
                'required' => 'maybe',
                'speed' => 20,
                'window' => ['width' => 0],
                'domains' => ['a' => 'b'],
            ]);
            self::fail('no exception');
        } catch (InvalidParamsException $e) {
            self::assertSame([
                'backend' => 'one of xorg, xvfb',
                'required' => 'true or false',
                'speed' => 'at most 10',
                'window.width' => 'at least 1',
                'window.height' => 'required',
                'domains' => 'a list ([...])',
            ], $e->errors);
            self::assertStringContainsString('backend: one of xorg, xvfb', $e->getMessage());
        }
    }

    public function testRequiredParam(): void
    {
        $this->expectException(InvalidParamsException::class);
        $this->expectExceptionMessage('recording: required');

        ParamsMapper::map(RequiredParams::class, []);
    }

    public function testTheConstructorSaysNoToo(): void
    {
        try {
            ParamsMapper::map(DisplayParams::class, ['retries' => 9]);
            self::fail('no exception');
        } catch (InvalidParamsException $e) {
            self::assertSame(['' => 'more than 5 retries only when required'], $e->errors);
        }
    }

    public function testUpgradeAnOlderShape(): void
    {
        self::assertEquals(new Size(800, 600), ParamsMapper::map(DisplayParams::class, ['size' => [800, 600]])->window);
    }

    public function testNormalizeKeepsTheKeysGivenInTheirTypes(): void
    {
        self::assertSame(
            ['required' => true, 'window' => ['width' => 1280, 'height' => 900]],
            ParamsMapper::normalize(DisplayParams::class, ['required' => 'yes', 'size' => ['1280', '900']]),
        );
    }

    public function testUnknownKeys(): void
    {
        self::assertSame(['mode'], ParamsMapper::unknown(DisplayParams::class, ['mode' => 'x', 'speed' => 2]));
    }

    public function testToArray(): void
    {
        self::assertSame(
            ['backend' => 'xvfb', 'required' => false, 'speed' => 1.0, 'window' => ['width' => 2, 'height' => 3], 'domains' => [], 'script' => '', 'retries' => 2],
            ParamsMapper::toArray(new DisplayParams(backend: Backend::Xvfb, window: new Size(2, 3))),
        );
    }

    public function testParamsOfAModule(): void
    {
        $module = new class extends Module {
            public static function paramsClass(): ?string
            {
                return DisplayParams::class;
            }
        };
        $module->setParams(['speed' => 2]);
        self::assertSame(2.0, $module->params()?->speed);

        $module->setParams(['speed' => 3]);
        self::assertSame(3.0, $module->params()?->speed);

        self::assertNull((new Module())->params());
    }
}
