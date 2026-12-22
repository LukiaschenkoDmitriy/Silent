<?php declare(strict_types=1);

namespace FixtureConsoleKernelGood;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'fixture:good')]
final class GoodCommand extends Command
{
}
