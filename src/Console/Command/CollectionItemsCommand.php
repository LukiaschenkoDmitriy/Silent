<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\ModuleCollection\Column;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'collection:items', description: 'The items of a collection of a module')]
final class CollectionItemsCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('collection', InputArgument::REQUIRED, 'Its name (bin/silent collection:list)')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Print the items as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $collections = CollectionListCommand::collections($this->finder);
        $collection = $collections->get((string) $input->getArgument('collection'));
        $items = $collections->items($collection);
        if ($input->getOption('json')) {
            $output->writeln((string) json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return Command::SUCCESS;
        }
        if ($items === []) {
            $io->note("$collection->label: none");

            return Command::SUCCESS;
        }
        $columns = array_values(array_filter($collection->columns(), static fn (Column $c): bool => !$c->hidden));
        $rows = [];
        foreach ($items as $item) {
            $row = [$item['id']];
            foreach ($columns as $column) {
                $row[] = self::format($column, $item[$column->name] ?? null);
            }
            $rows[] = $row;
        }
        $io->table(['id', ...array_map(static fn (Column $c): string => $c->toArray()['label'], $columns)], $rows);

        return Command::SUCCESS;
    }

    private static function format(Column $column, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return match ($column->type) {
            'duration' => sprintf('%d:%05.2f', intdiv((int) $value, 60000), fmod((float) $value, 60000) / 1000),
            'date' => is_numeric($value) ? date('Y-m-d H:i', (int) $value) : (string) $value,
            'size' => self::size((int) $value),
            'number' => is_numeric($value) ? number_format((float) $value, is_float($value) ? 2 : 0, '.', ' ') : (string) $value,
            'bool' => $value ? 'yes' : 'no',
            default => is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }

    private static function size(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $i => $unit) {
            if ($bytes < 1024 ** ($i + 1) || $unit === 'GB') {
                return $i === 0 ? "$bytes B" : sprintf('%.1f %s', $bytes / 1024 ** $i, $unit);
            }
        }

        return "$bytes B";
    }
}
