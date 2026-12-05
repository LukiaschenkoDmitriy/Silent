<?php declare(strict_types=1);

namespace Silent\Console\Node;

use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads node files and writes the node configs and scripts.
 *
 * Layout of the install directory:
 *   selenium-server-<version>.jar
 *   chrome-<version>/chromedriver-<platform>/chromedriver
 *   chrome-<version>/chrome-<platform>/chrome          (only for a Chrome for Testing browser)
 *   nodes/node-<n>.toml
 *   silent-nodes.json                                  (NodeManifest)
 *   start.sh, stop.sh, status.sh, logs/
 */
final class NodeInstaller
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly ChromeForTesting $chrome,
        private readonly SeleniumReleases $selenium,
        private readonly ChromedriverPatcher $patcher,
    ) {}

    /**
     * Downloads what the manifest needs, patches chromedriver, writes node configs, scripts and the manifest.
     * Sets $manifest->driver and, for Chrome for Testing, $manifest->binary.
     *
     * @return list<array{0: string, 1: string, 2: int, 3: string}> node, address, sessions, config
     */
    public function provision(NodeManifest $manifest, SymfonyStyle $io, bool $force = false): array
    {
        $platform = ChromeForTesting::platform();
        $exe = str_starts_with($platform, 'win') ? '.exe' : '';

        $io->section('Downloads');
        if (!$this->download($this->selenium->jarUrl($manifest->seleniumVersion), $manifest->dir . '/' . $manifest->jar(), $io, $force)) {
            $io->text(sprintf(' %s <comment>already downloaded</comment>', $manifest->jar()));
        }

        $manifest->driver = $manifest->chromeDir() . "/chromedriver-$platform/chromedriver$exe";
        // an unpatched install must not reuse a patched driver
        $redownload = $force || (!$manifest->patched && is_file($manifest->driver) && $this->patcher->isPatched($manifest->driver));
        $this->fetchZip($io, $this->chrome->downloadUrl($manifest->milestone, 'chromedriver', $platform), $manifest->chromeDir(), $redownload);

        if ($manifest->browser === 'cft') {
            $this->fetchZip($io, $this->chrome->downloadUrl($manifest->milestone, 'chrome', $platform), $manifest->chromeDir(), $force);
            $manifest->binary = $manifest->chromeDir() . '/' . self::cftBinary($platform);
        }

        foreach (['chromedriver' => $manifest->driver, 'Chrome' => $manifest->binary] as $name => $path) {
            if (!is_file($path)) {
                throw new \RuntimeException("$name not found at $path");
            }
        }

        if ($manifest->patched) {
            if ($this->patcher->isPatched($manifest->driver)) {
                $io->text(' chromedriver <comment>already patched</comment>');
            } else {
                $result = $this->patcher->patch($manifest->driver);
                $io->text(sprintf(
                    ' chromedriver patched: %d cdc_ globals removed, %d references renamed to %s',
                    $result['assignments'],
                    $result['references'],
                    $result['replacement'],
                ));
            }
        }

        return $this->writeNodes($manifest);
    }

    /**
     * @return list<array{0: string, 1: string, 2: int, 3: string}>
     */
    public function writeNodes(NodeManifest $manifest): array
    {
        foreach (glob($manifest->dir . '/nodes/node-*.toml') ?: [] as $old) {
            unlink($old);
        }

        $configs = [];
        $rows = [];
        foreach ($manifest->nodePorts() as $node => $port) {
            $config = "nodes/$node.toml";
            $this->write(
                $manifest->dir . '/' . $config,
                $this->nodeConfig($manifest->network(), $port, $manifest->sessions, $manifest->driver, $manifest->stereotype()),
            );
            $configs[] = $config;
            $rows[] = [$node, $manifest->nodeUrl($node), $manifest->sessions, $config];
        }

        $this->scripts($manifest->dir, $manifest->jar(), $configs, $manifest->display);
        $manifest->save();

        return $rows;
    }

    public static function cftBinary(string $platform): string
    {
        return match (true) {
            str_starts_with($platform, 'mac') => "chrome-$platform/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing",
            str_starts_with($platform, 'win') => "chrome-$platform/chrome.exe",
            default => "chrome-$platform/chrome",
        };
    }

    private function fetchZip(SymfonyStyle $io, string $url, string $targetDir, bool $force): void
    {
        $zip = $targetDir . '/' . basename((string) parse_url($url, PHP_URL_PATH));
        $extracted = $targetDir . '/' . basename($zip, '.zip');

        if (!$force && is_dir($extracted)) {
            $io->text(sprintf(' %s <comment>already installed</comment>', basename($extracted)));
            return;
        }

        $this->download($url, $zip, $io, true);
        $this->unzip($zip, $targetDir);
        unlink($zip);
    }

    /** Downloads $url to $target, unless it is already there */
    public function download(string $url, string $target, OutputInterface $output, bool $force = false): bool
    {
        if (!$force && is_file($target) && filesize($target) > 0) {
            return false;
        }

        $this->mkdir(dirname($target));
        $tmp = $target . '.part';
        $file = fopen($tmp, 'wb') ?: throw new \RuntimeException("Cannot write $tmp");

        $progress = new ProgressBar($output);
        $progress->setFormat(' %message% %current_size%/%max_size% [%bar%] %percent:3s%%');
        $progress->setMessage(basename($url));
        $progress->setPlaceholderFormatter('current_size', static fn (ProgressBar $bar): string => self::bytes($bar->getProgress()));
        $progress->setPlaceholderFormatter('max_size', static fn (ProgressBar $bar): string => self::bytes($bar->getMaxSteps()));

        try {
            $response = $this->http->request('GET', $url, [
                'on_progress' => static function (int $downloaded, int $total) use ($progress): void {
                    if ($total > 0 && $progress->getMaxSteps() !== $total) {
                        $progress->setMaxSteps($total);
                    }
                    $progress->setProgress($downloaded);
                },
            ]);
            foreach ($this->http->stream($response) as $chunk) {
                fwrite($file, $chunk->getContent());
            }
        } catch (\Throwable $e) {
            fclose($file);
            @unlink($tmp);
            throw new \RuntimeException(sprintf('Download of %s failed: %s', $url, $e->getMessage()), 0, $e);
        }

        fclose($file);
        $progress->finish();
        $output->writeln('');
        rename($tmp, $target);

        return true;
    }

    /** Extracts a zip keeping unix file modes (chrome and chromedriver must stay executable) */
    public function unzip(string $zip, string $targetDir): void
    {
        $archive = new \ZipArchive();
        if ($archive->open($zip) !== true) {
            throw new \RuntimeException("Cannot open $zip");
        }
        $this->mkdir($targetDir);
        if (!$archive->extractTo($targetDir)) {
            throw new \RuntimeException("Cannot extract $zip to $targetDir");
        }

        for ($i = 0; $i < $archive->numFiles; $i++) {
            if ($archive->getExternalAttributesIndex($i, $system, $attributes) && $system === \ZipArchive::OPSYS_UNIX) {
                $mode = ($attributes >> 16) & 0777;
                $path = $targetDir . '/' . $archive->getNameIndex($i);
                if ($mode !== 0 && file_exists($path) && !is_link($path)) {
                    chmod($path, $mode);
                }
            }
        }
        $archive->close();
    }

    /**
     * @param array<string, mixed> $stereotype
     */
    public function nodeConfig(
        GridNetwork $network,
        int $port,
        int $sessions,
        string $driver,
        array $stereotype,
    ): string {
        $stereotypeJson = json_encode($stereotype, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return <<<TOML
            # Generated by bin/silent node:install
            [events]
            publish = "tcp://{$network->eventsHost}:4442"
            subscribe = "tcp://{$network->eventsHost}:4443"

            [server]
            # The address the hub calls this node at
            host = "{$network->nodeHost}"
            port = $port

            [node]
            detect-drivers = false
            max-sessions = $sessions
            session-timeout = 86400

            [[node.driver-configuration]]
            display-name = "chrome"
            webdriver-executable = "$driver"
            max-sessions = $sessions
            stereotype = '$stereotypeJson'

            TOML;
    }

    /** @param list<string> $configs node config paths relative to the install dir */
    public function scripts(string $dir, string $jar, array $configs, ?string $display): void
    {
        $nodes = implode(' ', array_map(static fn (string $c): string => basename($c, '.toml'), $configs));
        $displayLine = $display !== null ? sprintf("export DISPLAY=\"\${SILENT_NODE_DISPLAY:-%s}\"\n", $display) : '';

        $this->write($dir . '/start.sh', <<<SH
            #!/bin/sh
            # Starts the Selenium nodes in the background. Logs: logs/<node>.log
            set -e
            cd "\$(dirname "\$0")"
            mkdir -p logs run
            {$displayLine}for node in $nodes; do
                if [ -f "run/\$node.pid" ] && kill -0 "\$(cat "run/\$node.pid")" 2>/dev/null; then
                    echo "\$node is already running (pid \$(cat "run/\$node.pid"))"
                    continue
                fi
                nohup java -jar "$jar" node --config "nodes/\$node.toml" > "logs/\$node.log" 2>&1 &
                echo \$! > "run/\$node.pid"
                echo "\$node started (pid \$!)"
            done

            SH, 0755);

        $this->write($dir . '/stop.sh', <<<SH
            #!/bin/sh
            # Stops the Selenium nodes started by start.sh
            cd "\$(dirname "\$0")"
            for pidfile in run/*.pid; do
                [ -f "\$pidfile" ] || continue
                node=\$(basename "\$pidfile" .pid)
                if kill "\$(cat "\$pidfile")" 2>/dev/null; then echo "\$node stopped"; fi
                rm -f "\$pidfile"
            done

            SH, 0755);
    }

    public function write(string $path, string $content, ?int $mode = null): void
    {
        $this->mkdir(dirname($path));
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException("Cannot write $path");
        }
        if ($mode !== null) {
            chmod($path, $mode);
        }
    }

    private function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }
    }

    private static function bytes(int $bytes): string
    {
        return $bytes >= 1048576 ? sprintf('%.1f MB', $bytes / 1048576) : sprintf('%d KB', intdiv($bytes, 1024));
    }
}
