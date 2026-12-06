<?php declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Database\Database;
use Silent\Core\Env\Env;
use Silent\Core\Session\OwnedSessions;
use Silent\Core\Session\SessionFactory;
use Silent\Core\Session\SessionStore;
use Silent\Core\WebDriver\Connection\WebDriverConnection;
use Silent\Core\WebDriver\Connection\WebDriverDBConnection;
use Silent\Core\WebDriver\WebDriver;
use Tests\Support\Grid;

/**
 * WebDriverDBConnection keeps the sessions table in step with the grid. Needs a ready grid and the
 * migrated database of SILENT_DATABASE_URL (else the Postgres of docker-compose.yml); works in a
 * project of its own and closes every session it opens.
 */
#[Group('hub')]
#[Group('db')]
final class SessionConnectionTest extends TestCase
{
    private const DEFAULT_URL = 'postgresql://silent:silent@localhost:5432/silent?serverVersion=17&charset=utf8';

    private ?string $previousUrl = null;
    private string|false $previousProject = false;
    private string $project;
    private string $file;
    private SessionStore $store;
    /** @var list<string> */
    private array $opened = [];

    protected function setUp(): void
    {
        if (!Grid::ready()) {
            self::markTestSkipped('No ready grid at ' . Grid::hub());
        }
        $this->previousUrl = Env::get(Database::ENV);
        if ($this->previousUrl === null) {
            Env::set(Database::ENV, self::DEFAULT_URL);
        }
        SessionStore::reset();
        if (!SessionStore::available($error)) {
            self::markTestSkipped("No sessions table: $error");
        }

        $this->previousProject = getenv('SILENT_PROJECT');
        $this->project = 'silent-test-' . bin2hex(random_bytes(4));
        putenv("SILENT_PROJECT=$this->project");
        $this->file = sys_get_temp_dir() . "/$this->project.json";
        $this->store = SessionStore::forDatabase();
    }

    protected function tearDown(): void
    {
        if (!isset($this->project)) {
            return;
        }
        $grid = new WebDriverConnection(Grid::hub(), new OwnedSessions($this->file));
        foreach (array_unique($this->opened) as $id) {
            if ($grid->find($id) !== null) {
                $grid->closeById($id);
            }
            $this->store->remove($id);
        }
        Database::entityManager()->getConnection()->delete(SessionStore::TABLE, ['project' => $this->project]);
        if (is_file($this->file)) {
            unlink($this->file);
        }
        putenv($this->previousProject === false ? 'SILENT_PROJECT' : "SILENT_PROJECT=$this->previousProject");
        Env::set(Database::ENV, $this->previousUrl ?? '');
        SessionStore::reset();
    }

    public function testCreatedSessionsAreRecordedOwnedAndForgotten(): void
    {
        $connection = $this->db();
        $webdriver = (new SessionFactory(null, $connection))->create(SessionFactory::chromeCapabilities());
        $id = $this->opened[] = $webdriver->getSession()->sessionId;

        $row = $this->store->get($id);
        self::assertNotNull($row);
        self::assertSame($this->project, $row['project']);
        self::assertNull($row['owner']);
        self::assertSame($webdriver->getSession()->capabilities->seCdp, $row['capabilities']['se:cdp'] ?? null);

        $webdriver->getConnection()->own('Tests\Owner');
        $owned = $this->db()->ownedBy('Tests\Owner');
        self::assertSame($id, $owned?->id());
        self::assertSame($this->project, $owned->project);
        // the session as the table has it: it works
        $reused = new WebDriver($this->db()->withSession($owned->session));
        self::assertSame($webdriver->getSession()->capabilities->seCdp, $reused->getSession()->capabilities->seCdp);
        self::assertIsString($reused->currentWindow());

        $reused->closeSession();
        self::assertNull($this->store->get($id));
        self::assertNull($this->db()->find($id));
    }

    public function testSessionsClosedOrOpenedElsewhereFollowTheGrid(): void
    {
        $connection = $this->db();
        $mine = $this->opened[] = (new SessionFactory(null, $connection))->create(SessionFactory::chromeCapabilities())->getSession()->sessionId;
        $connection->own('Tests\Owner');

        // a session of another program: it comes in without an owner
        $grid = new WebDriverConnection(Grid::hub(), new OwnedSessions($this->file));
        $other = $this->opened[] = (new SessionFactory(null, $grid))->create(SessionFactory::chromeCapabilities())->getSession()->sessionId;
        self::assertNull($this->store->get($other));
        $info = $this->db()->find($other);
        self::assertNotNull($info);
        self::assertNull($info->owner);
        self::assertNotNull($this->store->get($other));

        // my session closed without the database: it leaves the table on the next read
        $grid->closeById($mine);
        self::assertNotNull($this->store->get($mine));
        $ids = array_map(static fn ($i): string => $i->id(), $this->db()->sessions());
        self::assertNotContains($mine, $ids);
        self::assertContains($other, $ids);
        self::assertNull($this->store->get($mine));
        self::assertNull($this->db()->ownedBy('Tests\Owner'));
    }

    public function testTheSessionOfVarSessionsJsonMovesIntoTheTable(): void
    {
        $owned = new OwnedSessions($this->file);
        $grid = new WebDriverConnection(Grid::hub(), $owned);
        $id = $this->opened[] = (new SessionFactory(null, $grid))->create(SessionFactory::chromeCapabilities())->getSession()->sessionId;
        $grid->own('Tests\Owner');

        $db = new WebDriverDBConnection(Grid::hub(), $this->store, legacy: $owned);
        self::assertSame($id, $db->ownedBy('Tests\Owner')?->id());
        self::assertNull($owned->get('Tests\Owner', Grid::hub()));
        self::assertSame('Tests\Owner', $this->store->get($id)['owner'] ?? null);
        self::assertSame($id, $db->ownedBy('Tests\Owner')?->id());
    }

    public function testConnectPicksTheDatabase(): void
    {
        self::assertInstanceOf(WebDriverDBConnection::class, WebDriver::connect(Grid::hub()));
    }

    private function db(): WebDriverDBConnection
    {
        return new WebDriverDBConnection(Grid::hub(), $this->store, legacy: new OwnedSessions($this->file));
    }
}
