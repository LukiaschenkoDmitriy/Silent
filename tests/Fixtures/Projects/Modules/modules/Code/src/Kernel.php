<?php declare(strict_types=1);

namespace FixtureModulesCode;

// not a module, and its parent is not installed: finding modules must not load it
final class Kernel extends \Not\Installed\BaseKernel
{
}
