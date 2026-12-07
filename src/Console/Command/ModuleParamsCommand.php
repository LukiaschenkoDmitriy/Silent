<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\Params\ParamField;
use Silent\Core\Module\Params\ParamsSchema;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'module:params', description: 'The params a module takes: name, type, default and what each does')]
final class ModuleParamsCommand extends AbstractModuleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('module', InputArgument::REQUIRED, 'Module class, short name or package')
            ->setHelp(<<<'HELP'
                  <info>bin/silent module:params IsolatedDisplay</info>

                Then: <info>bin/silent module:on IsolatedDisplay -p backend=xvfb -p required=true</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $class = $this->moduleClass((string) $input->getArgument('module'));
        if (!class_exists($class) || !is_subclass_of($class, ModuleInterface::class)) {
            $io->error("$class does not load (composer dump-autoload?)");

            return Command::FAILURE;
        }
        $paramsClass = $class::paramsClass();
        if ($paramsClass === null) {
            $io->note(sprintf('%s says nothing of its params (no paramsClass()): see its doc comment', self::short($class)));

            return Command::SUCCESS;
        }

        $rows = [];
        foreach (ParamsSchema::fields($paramsClass) as $field) {
            self::rows($field, '', $rows);
        }
        $io->title(self::short($class) . ' params');
        $io->table(['Param', 'Type', 'Default', 'Description'], $rows);

        return Command::SUCCESS;
    }

    /** @param list<list<string>> $rows */
    private static function rows(ParamField $field, string $prefix, array &$rows): void
    {
        $rows[] = [
            $prefix . $field->name . ($field->required ? ' *' : ''),
            self::type($field),
            $field->hasDefault ? (string) json_encode($field->default, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
            trim($field->label . ($field->description !== null ? ': ' . $field->description : '')),
        ];
        foreach ($field->fields ?? [] as $child) {
            self::rows($child, $prefix . $field->name . '.', $rows);
        }
    }

    private static function type(ParamField $field): string
    {
        $type = match ($field->type) {
            ParamField::ENUM => implode('|', array_map('strval', array_keys($field->options ?? []))),
            ParamField::LIST => 'list<' . self::type($field->items ?? new ParamField('item', ParamField::STRING, 'Item')) . '>',
            default => $field->type,
        };
        if ($field->min !== null || $field->max !== null) {
            $type .= sprintf(' %s..%s', $field->min ?? '', $field->max ?? '');
        }

        return $field->nullable ? "?$type" : $type;
    }
}
