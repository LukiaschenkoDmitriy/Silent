<?php declare(strict_types=1);

namespace FixtureModulesInstalled;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'fixture:installed')]
final class InstalledCommand extends Command
{
}
