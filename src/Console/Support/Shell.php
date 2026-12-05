<?php declare(strict_types=1);

namespace Silent\Console\Support;

use Symfony\Component\Console\Output\OutputInterface;

/** Runs composer and git for module:install / module:remove, their output going to the console */
final class Shell
{
    /**
     * @param list<string> $command
     * @return int exit code
     */
    public static function run(array $command, string $cwd, ?OutputInterface $output = null): int
    {
        $output?->writeln(sprintf('<comment>$ %s</comment>', implode(' ', array_map(static fn (string $a): string => preg_match('/^[\w.:\/@=^~*-]+$/', $a) ? $a : escapeshellarg($a), $command))));
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot run ' . $command[0]);
        }

        // both streams to the console as they come (composer writes its progress to stderr)
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = $except = null;
            if (@stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($read as $pipe) {
                $chunk = (string) fread($pipe, 65536);
                if ($chunk !== '') {
                    $output?->write($chunk, false, OutputInterface::OUTPUT_RAW);
                }
            }
            if (feof($pipes[1]) && feof($pipes[2])) {
                break;
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process);
    }

    /** @param list<string> $command */
    public static function mustRun(array $command, string $cwd, ?OutputInterface $output = null): void
    {
        if (($code = self::run($command, $cwd, $output)) !== 0) {
            throw new \RuntimeException(sprintf('%s failed (exit code %d)', implode(' ', array_slice($command, 0, 2)), $code));
        }
    }

    /** @param list<string> $command */
    public static function capture(array $command, string $cwd): ?string
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($process)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0 ? trim($out) : null;
    }

    public static function composer(): string
    {
        return getenv('SILENT_COMPOSER') ?: 'composer';
    }
}
