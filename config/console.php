<?php declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Services of the bin/silent console, loaded only by ConsoleKernel.
 * Commands are tagged "console.command" through autoconfigure().
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure()
        ->private();

    $services->load("Silent\\Console\\", "../src/Console/")
        ->exclude([
            "../src/Console/ConsoleKernel.php",
            "../src/Console/Module/ModuleInfo.php",
            "../src/Console/Module/InstallResult.php",
            "../src/Console/Node/GridNetwork.php",
            "../src/Console/Node/NodeManifest.php",
        ]);

    $services->set(HttpClientInterface::class)
        ->factory([HttpClient::class, "create"]);
};
