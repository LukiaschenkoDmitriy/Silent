<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Env\Env;

final class EnvTest extends TestCase
{
    private const NAME = 'SILENT_TEST_ENV_VALUE';

    protected function tearDown(): void
    {
        unset($_ENV[self::NAME], $_SERVER[self::NAME]);
        putenv(self::NAME);
    }

    public function testSetIsSeenEverywhere(): void
    {
        Env::set(self::NAME, 'one');

        self::assertSame('one', Env::get(self::NAME));
        self::assertSame('one', $_ENV[self::NAME]);
        self::assertSame('one', $_SERVER[self::NAME]);
        self::assertSame('one', getenv(self::NAME));
    }

    public function testGetDefaultForMissingAndEmpty(): void
    {
        self::assertSame('d', Env::get(self::NAME, 'd'));

        Env::set(self::NAME, '');
        self::assertSame('d', Env::get(self::NAME, 'd'));
        self::assertNull(Env::get(self::NAME));
    }

    public function testLoadReadsEnvThenLocalAndKeepsRealEnvironment(): void
    {
        $dir = sys_get_temp_dir() . '/silent-env-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/.env", "SILENT_TEST_ENV_A=from-env\nSILENT_TEST_ENV_B=from-env\nSILENT_TEST_ENV_C=from-env\n");
        file_put_contents("$dir/.env.local", "SILENT_TEST_ENV_B=from-local\n");
        // the real environment, or an override set before the Setup boots (SessionPicker does that)
        Env::set('SILENT_TEST_ENV_C', 'real');

        try {
            Env::load($dir);

            self::assertSame('from-env', Env::get('SILENT_TEST_ENV_A'));
            self::assertSame('from-local', Env::get('SILENT_TEST_ENV_B'));
            self::assertSame('real', Env::get('SILENT_TEST_ENV_C'));
        } finally {
            foreach (['A', 'B', 'C'] as $s) {
                unset($_ENV["SILENT_TEST_ENV_$s"], $_SERVER["SILENT_TEST_ENV_$s"]);
                putenv("SILENT_TEST_ENV_$s");
            }
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }
}
