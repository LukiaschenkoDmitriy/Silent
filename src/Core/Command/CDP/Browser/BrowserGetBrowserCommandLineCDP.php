<?php declare(strict_types=1);

namespace Silent\Core\Command\CDP\Browser;

use Silent\Core\Command\CDP\CDPCommand;

/**
 * The command line of the browser, as a list of arguments. Chrome only answers it when started with
 * --enable-automation (chromedriver's default; a session that excludes it gets an error).
 */
class BrowserGetBrowserCommandLineCDP extends CDPCommand {
    public function command(): string
    {
        return "Browser.getBrowserCommandLine";
    }

    public function transformResult(array $data): mixed
    {
        return $data['arguments'] ?? [];
    }
}
