<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Node\NodeManifest;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Shared options of the node:* commands working on an installed manifest.
 */
abstract class AbstractNodeCommand extends Command
{
    protected function addDirOption(): static
    {
        return $this->addOption('dir', 'd', InputOption::VALUE_REQUIRED, 'Install directory of node:install', NodeManifest::DEFAULT_DIR);
    }

    protected function addNodesArgument(): static
    {
        return $this->addArgument('nodes', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'Node names (node-1, node-2, ...), all by default');
    }

    protected function manifest(InputInterface $input): NodeManifest
    {
        return NodeManifest::load(NodeManifest::resolveDir((string) $input->getOption('dir')));
    }

    /** @return list<string> */
    protected function selectedNodes(InputInterface $input, NodeManifest $manifest): array
    {
        $all = array_keys($manifest->nodePorts());
        $selected = $input->hasArgument('nodes') ? (array) $input->getArgument('nodes') : [];
        if ($selected === []) {
            return $all;
        }

        $unknown = array_diff($selected, $all);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(sprintf('Unknown node(s): %s. Installed: %s', implode(', ', $unknown), implode(', ', $all)));
        }

        return array_values($selected);
    }
}
