<?php declare(strict_types=1);

namespace Tests\Fixtures\ModuleAction;

use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\AsAction;
use Silent\Core\ModuleAction\ModuleAction;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\Params\Priority;
use Tests\Fixtures\Params\Shade;

/** Returns a value of every kind ActionResult::export() turns into JSON */
#[AsAction('fixture.export')]
final class ExportingStep extends ModuleAction
{
    public static function resultClass(): ?string
    {
        return ExportResult::class;
    }

    public function run(WebDriverInterface $webdriver, ActionContext $context): mixed
    {
        $object = new \stdClass();
        $object->name = 'n';
        $object->when = new \DateTimeImmutable('2026-05-06T07:08:09.123Z');

        return [
            'priority' => Priority::High,
            'shade' => Shade::Dark,
            'object' => $object,
            'closure' => static fn () => 1,
            'inf' => INF,
            'nan' => NAN,
            'float' => 1.5,
            'json' => new class implements \JsonSerializable {
                public function jsonSerialize(): mixed
                {
                    return ['priority' => Priority::Low];
                }
            },
            'list' => [Shade::Light, null, true],
        ];
    }
}
