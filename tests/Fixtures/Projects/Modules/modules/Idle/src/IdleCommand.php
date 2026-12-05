<?php declare(strict_types=1);

namespace FixtureModulesIdle;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'fixture:idle')]
final class IdleCommand extends Command
{
}
