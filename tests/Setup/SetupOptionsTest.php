<?php declare(strict_types=1);

namespace Tests\Setup;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\DI\Container;
use Silent\Core\Database\Database;
use Silent\Core\Env\Env;
use Silent\Core\Session\OwnedSessions;
use Silent\Core\Session\SessionStore;
use Silent\Core\WebDriver\Connection\WebDriverConnection;
use Silent\Core\WebDriver\Connection\WebDriverDBConnection;
use Silent\Core\Session\SessionFactory;
use Silent\Core\Setup\SetupOptions;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\Setup\OwnSessionSetup\OwnSessionSetup;
use Tests\Support\Grid;

/**
 * SetupOptions reuse and close only the session the Setup created: a session of someone else on the
 * grid (here one the test opens beside) stays as it is. Every session the test opens is closed.
 */
#[Group('hub')]
final class SetupOptionsTest extends TestCase
{
    private string $file;
    /** @var list<string> */
    private array $opened = [];

    protected function setUp(): void
    {
        if (!Grid::ready()) {
            self::markTestSkipped('No ready grid at ' . Grid::hub());
        }
        WebDriver::setHub(Grid::hub());
        $this->file = sys_get_temp_dir() . '/silent-sessions-' . bin2hex(random_bytes(4)) . '.json';
        OwnSessionSetup::$sessionsFile = $this->file;
    }

    protected function tearDown(): void
    {
        OwnSessionSetup::overrideOptions(null);
        OwnSessionSetup::$connection = null;
        foreach (array_unique($this->opened) as $id) {
            if (self::isOpen($id)) {
                (new WebDriverConnection(Grid::hub(), new OwnedSessions($this->file)))->closeById($id);
            }
        }
        if (isset($this->file) && is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testOnlyTheOwnSessionIsReusedOrClosed(): void
    {
        $other = $this->track((new SessionFactory(null, Grid::hub()))->create(SessionFactory::chromeCapabilities()));

        // nothing recorded: ONLY_REUSE fails, even with another session on the grid
        try {
            $this->runSetup(SetupOptions::ONLY_REUSE);
            self::fail('ONLY_REUSE without a session of the Setup');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('No open session of', $e->getMessage());
        }

        $first = $this->runSetup(SetupOptions::REUSE_OR_CREATE);
        self::assertNotSame($other, $first, 'took a session it did not create');
        self::assertSame($first, (new OwnedSessions($this->file))->get(OwnSessionSetup::class, Grid::hub()));

        self::assertSame($first, $this->runSetup(SetupOptions::REUSE_OR_CREATE));
        self::assertSame($first, $this->runSetup(SetupOptions::ONLY_REUSE));

        $replaced = $this->runSetup(SetupOptions::REPLACE);
        self::assertNotSame($first, $replaced);
        self::assertFalse(self::isOpen($first));
        self::assertTrue(self::isOpen($other), 'closed a session it did not create');

        // the own session closed elsewhere: a new one
        (new WebDriverConnection(Grid::hub(), new OwnedSessions($this->file)))->closeById($replaced);
        self::assertNotSame($replaced, $this->runSetup(SetupOptions::REUSE_OR_CREATE));
        self::assertTrue(self::isOpen($other));
    }

    /** The same with the sessions in the database */
    public function testOnlyTheOwnSessionIsReusedOrClosedWithTheDatabase(): void
    {
        $previous = Env::get(Database::ENV);
        if ($previous === null) {
            Env::set(Database::ENV, 'postgresql://silent:silent@localhost:5432/silent?serverVersion=17&charset=utf8');
        }
        SessionStore::reset();
        try {
            if (!SessionStore::available($error)) {
                self::markTestSkipped("No sessions table: $error");
            }
            $store = SessionStore::forDatabase();
            $file = $this->file;
            OwnSessionSetup::$connection = static fn () => new WebDriverDBConnection(Grid::hub(), $store, legacy: new OwnedSessions($file));

            $first = $this->runSetup(SetupOptions::REUSE_OR_CREATE);
            self::assertSame(OwnSessionSetup::class, $store->get($first)['owner'] ?? null);
            self::assertSame($first, $this->runSetup(SetupOptions::ONLY_REUSE));

            $replaced = $this->runSetup(SetupOptions::REPLACE);
            self::assertNotSame($first, $replaced);
            self::assertFalse(self::isOpen($first));
            self::assertNull($store->get($first));

            // closed elsewhere: the table follows the grid, a new one
            (new WebDriverConnection(Grid::hub(), new OwnedSessions($this->file)))->closeById($replaced);
            $new = $this->runSetup(SetupOptions::REUSE_OR_CREATE);
            self::assertNotSame($replaced, $new);
            self::assertNull($store->get($replaced));
            $store->remove($new);
        } finally {
            Env::set(Database::ENV, $previous ?? '');
            SessionStore::reset();
        }
    }

    private function runSetup(int $flags): string
    {
        OwnSessionSetup::overrideOptions($flags);

        return $this->track(OwnSessionSetup::boot(new Container())->getWebDriver());
    }

    private function track(WebDriverInterface $webdriver): string
    {
        return $this->opened[] = $webdriver->getSession()->sessionId;
    }

    private static function isOpen(string $id): bool
    {
        return (new WebDriverConnection(Grid::hub()))->find($id) !== null;
    }
}
