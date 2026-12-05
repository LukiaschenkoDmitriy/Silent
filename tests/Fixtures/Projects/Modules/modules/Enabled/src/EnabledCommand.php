<?php declare(strict_types=1);

namespace FixtureModulesEnabled;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'fixture:enabled')]
final class EnabledCommand extends Command
{
}
