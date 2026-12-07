<?php declare(strict_types=1);

namespace Tests\Core;

use PHPUnit\Framework\TestCase;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\Connection\WebDriverConnection;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\Events\SessionNotCreatedEvent;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class SessionNotCreatedTest extends TestCase
{
    public function testAModuleHearsOfASessionTheHubDidNotCreate(): void
    {
        $dispatcher = new EventDispatcher();
        $heard = [];
        $dispatcher->addListener(BeforeCreateSessionEvent::class, static function () use (&$heard): void {
            $heard[] = 'before';
        });
        $dispatcher->addListener(SessionNotCreatedEvent::class, static function (SessionNotCreatedEvent $e) use (&$heard): void {
            $heard[] = $e;
        });

        $capabilities = SessionFactory::chromeCapabilities();
        // nothing listens on the discard port: the new session request fails
        $connection = new WebDriverConnection('http://127.0.0.1:9');

        try {
            (new SessionFactory($dispatcher, $connection))->create($capabilities);
            self::fail('A session without a hub');
        } catch (\Throwable $e) {
        }

        self::assertCount(2, $heard);
        self::assertSame('before', $heard[0]);
        self::assertInstanceOf(SessionNotCreatedEvent::class, $heard[1]);
        self::assertSame($capabilities, $heard[1]->capabilities);
        self::assertSame($e, $heard[1]->error);
    }
}
