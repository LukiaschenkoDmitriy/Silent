<?php declare(strict_types=1);

namespace FixtureModulesCode;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'fixture:code')]
final class CodeCommand extends Command
{
}
