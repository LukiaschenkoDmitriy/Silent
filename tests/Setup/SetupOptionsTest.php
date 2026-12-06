<?php declare(strict_types=1);

namespace Tests\Setup;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\DI\Container;
use Silent\Core\Session\OwnedSessions;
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
        foreach (array_unique($this->opened) as $id) {
            if (self::isOpen($id)) {
                WebDriver::closeSessionById($id, Grid::hub());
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
        WebDriver::closeSessionById($replaced, Grid::hub());
        self::assertNotSame($replaced, $this->runSetup(SetupOptions::REUSE_OR_CREATE));
        self::assertTrue(self::isOpen($other));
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
        foreach (WebDriver::getSessions(Grid::hub()) as $webdriver) {
            if ($webdriver->getSession()->sessionId === $id) {
                return true;
            }
        }

        return false;
    }
}
