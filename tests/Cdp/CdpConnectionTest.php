<?php declare(strict_types=1);

namespace Tests\Cdp;

use PHPUnit\Framework\TestCase;
use Silent\Core\Cdp\CdpClosedException;
use Silent\Core\Cdp\CdpConnection;
use Silent\Core\Cdp\CdpException;
use Silent\Core\Command\CDP\Browser\BrowserGetVersionCDP;
use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\CDP\Page\PageNavigateCDP;
use Silent\Core\DTO\CDP\Browser\BrowserVersion;
use Silent\Core\HttpExecutor\HttpExecutor;
use Silent\Core\WebSocket\WebSocket;

final class CdpConnectionTest extends TestCase
{
    private FakeCdpServer $server;
    private ?CdpConnection $cdp = null;

    protected function setUp(): void
    {
        $this->server = new FakeCdpServer();
    }

    protected function tearDown(): void
    {
        $this->cdp?->close();
        $this->server->stop();
    }

    private function connect(bool $serializer = true): CdpConnection
    {
        return $this->cdp = CdpConnection::connect($this->server->url(), $serializer ? (new HttpExecutor('http://localhost:1'))->serializer() : null, 5.0);
    }

    /** @param list<array<string, mixed>> $events */
    private static function events(array $events): array
    {
        return ['events' => $events];
    }

    public function testCallWithMethodName(): void
    {
        $result = $this->connect()->call('Test.echo', ['a' => 1, 'text' => 'юнікод']);

        self::assertSame(['method' => 'Test.echo', 'params' => ['a' => 1, 'text' => 'юнікод'], 'sessionId' => null], $result);
    }

    public function testCallWithCommandObject(): void
    {
        $cdp = $this->connect();

        self::assertSame(['tz' => 'Europe/Kyiv'], $cdp->call(new CdpCall('Test.echo', ['tz' => 'Europe/Kyiv']))['params']);

        // nulls are skipped, as over HTTP
        $echo = new class ('https://example.com') extends PageNavigateCDP {
            public function command(): string
            {
                return 'Test.echo';
            }
        };
        self::assertSame(['url' => 'https://example.com'], $cdp->call($echo)['params']);
    }

    public function testCallWithoutSerializer(): void
    {
        $cdp = $this->connect(false);

        self::assertSame(['tz' => 'UTC'], $cdp->call(new CdpCall('Test.echo', ['tz' => 'UTC']))['params']);
    }

    public function testResultIsDenormalized(): void
    {
        $version = $this->connect()->call(new BrowserGetVersionCDP());

        self::assertInstanceOf(BrowserVersion::class, $version);
        self::assertSame('Chrome/156.0.0.0', $version->product);
    }

    public function testErrorThrows(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('Test.fail: boom');

        $this->connect()->call('Test.fail');
    }

    public function testUnknownMethodThrowsAndTheConnectionStaysUsable(): void
    {
        $cdp = $this->connect();
        try {
            $cdp->call('Nope.nope');
            self::fail('No exception');
        } catch (CdpException $e) {
            self::assertStringContainsString("'Nope.nope' wasn't found", $e->getMessage());
        }

        self::assertSame('Test.echo', $cdp->call('Test.echo')['method']);
    }

    public function testCallTimesOut(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('no answer within');

        $this->connect()->call('Test.silent', [], null, 0.3);
    }

    public function testEventsMetDuringCallAreQueuedAndDispatchedByPoll(): void
    {
        $cdp = $this->connect();
        $seen = [];
        $cdp->on('Test.event', static function (array $params, ?string $session) use (&$seen): void {
            $seen[] = [$params['n'], $session];
        });

        $cdp->call('Test.eventsFirst', self::events([
            ['method' => 'Test.event', 'params' => ['n' => 1]],
            ['method' => 'Test.event', 'params' => ['n' => 2], 'sessionId' => 'S1'],
            ['method' => 'Other.event'],
        ]));
        self::assertSame([], $seen, 'call() never runs listeners');

        self::assertSame(3, $cdp->poll());
        self::assertSame([[1, null], [2, 'S1']], $seen);
        self::assertSame(0, $cdp->poll(0.05));
    }

    public function testListenersOfOneSessionAndOff(): void
    {
        $cdp = $this->connect();
        $all = $s1 = 0;
        $allId = $cdp->on('Test.event', static function () use (&$all): void { $all++; });
        $cdp->on('Test.event', static function () use (&$s1): void { $s1++; }, 'S1');

        $cdp->call('Test.emitAfter', self::events([
            ['method' => 'Test.event', 'sessionId' => 'S1'],
            ['method' => 'Test.event', 'sessionId' => 'S2'],
            ['method' => 'Test.event'],
        ]));
        $cdp->listen(2.0, static fn (): bool => $all === 3);
        self::assertSame([3, 1], [$all, $s1]);

        $cdp->off($allId);
        $cdp->call('Test.emitAfter', self::events([['method' => 'Test.event', 'sessionId' => 'S1']]));
        $cdp->listen(2.0, static fn (): bool => $s1 === 2);
        self::assertSame([3, 2], [$all, $s1]);
    }

    public function testListenForADurationAndUntil(): void
    {
        $cdp = $this->connect();

        $start = microtime(true);
        self::assertTrue($cdp->listen(0.3));
        self::assertEqualsWithDelta(0.3, microtime(true) - $start, 0.15);

        $start = microtime(true);
        self::assertTrue($cdp->listen(5.0, static fn (): bool => true));
        self::assertLessThan(0.1, microtime(true) - $start);
    }

    public function testSendDoesNotWaitAndItsAnswerIsNotAnEvent(): void
    {
        $cdp = $this->connect();
        $events = 0;
        $cdp->on('Test.echo', static function () use (&$events): void { $events++; });

        $id = $cdp->send('Test.echo');
        self::assertSame($id + 1, $cdp->send('Test.echo'));

        $cdp->listen(0.3);
        self::assertSame(0, $events);
        self::assertSame('Test.echo', $cdp->call('Test.echo')['method']);
    }

    public function testLargeMessages(): void
    {
        $cdp = $this->connect();

        foreach ([125, 126, 65535, 65536, 3_000_000] as $size) {
            self::assertSame($size, strlen($cdp->call('Test.big', ['size' => $size])['data']), "result of $size bytes");
        }
        // the client side of 16 and 64 bit lengths
        $text = str_repeat('y', 70_000);
        self::assertSame($text, $cdp->call('Test.echo', ['text' => $text])['params']['text']);
    }

    public function testFragmentedMessage(): void
    {
        self::assertSame('in three frames', $this->connect()->call('Test.fragmented', ['text' => 'in three frames'])['data']);
    }

    public function testPingIsAnsweredWithPong(): void
    {
        self::assertSame('are you there', $this->connect()->call('Test.ping', ['payload' => 'are you there'])['pong']);
    }

    public function testClientFramesAreMasked(): void
    {
        $cdp = $this->connect();
        $cdp->call('Test.echo');
        $cdp->close();

        self::assertSame(0, $this->server->wait(), 'the server exits with 3 on an unmasked frame');
    }

    public function testCloseFrameFromTheServer(): void
    {
        $cdp = $this->connect();
        $cdp->send('Test.close');

        self::assertFalse($cdp->listen(3.0), 'listen() returns false when the connection closes');
    }

    /** @return iterable<string, array{string}> */
    public static function closings(): iterable
    {
        yield 'close frame' => ['Test.close'];
        yield 'dropped TCP' => ['Test.drop'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('closings')]
    public function testEventsBeforeTheCloseAreDelivered(string $method): void
    {
        $cdp = $this->connect();
        $seen = [];
        $cdp->on('Test.event', static function (array $p) use (&$seen): void { $seen[] = $p['n']; });

        $cdp->send($method, self::events([['method' => 'Test.event', 'params' => ['n' => 1]], ['method' => 'Test.event', 'params' => ['n' => 2]]]));

        self::assertFalse($cdp->listen(3.0));
        self::assertSame([1, 2], $seen);
        self::assertFalse($cdp->isOpen());
    }

    public function testEventsQueuedByCallSurviveAClose(): void
    {
        $cdp = $this->connect();
        $seen = 0;
        $cdp->on('Test.event', static function () use (&$seen): void { $seen++; });

        $cdp->call('Test.eventsFirst', self::events([['method' => 'Test.event']]));
        $cdp->send('Test.close');
        usleep(300_000);

        self::assertFalse($cdp->listen(3.0));
        self::assertSame(1, $seen);
    }

    public function testDroppedConnection(): void
    {
        $cdp = $this->connect();
        $cdp->send('Test.drop');

        self::assertFalse($cdp->listen(3.0));
        self::assertFalse($cdp->isOpen());

        $this->expectException(CdpClosedException::class);
        $cdp->call('Test.echo');
    }

    public function testCallAfterClose(): void
    {
        $cdp = $this->connect();
        $cdp->close();
        self::assertFalse($cdp->isOpen());

        $this->expectException(CdpClosedException::class);
        $cdp->call('Test.echo');
    }

    public function testHandshakeRefused(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('handshake refused');

        CdpConnection::connect($this->server->url('/refuse'), null, 5.0);
    }

    public function testNotAWebSocketUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CdpConnection::connect('http://127.0.0.1:1/');
    }

    public function testNothingListens(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('Cannot connect');

        CdpConnection::connect('ws://127.0.0.1:1/', null, 1.0);
    }

    public function testSessions(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T1');

        self::assertSame('S-T1', $tab->sessionId);
        self::assertSame('T1', $tab->targetId);
        self::assertSame($tab, $cdp->session('S-T1'), 'one object per session');
        self::assertTrue($tab->isAttached());

        // commands and listeners of the session carry its id
        self::assertSame('S-T1', $tab->call('Test.echo')['sessionId']);
        $seen = [];
        $tab->on('Test.event', static function (array $p, ?string $s) use (&$seen): void { $seen[] = $s; });
        $tab->send('Test.emitAfter', self::events([
            ['method' => 'Test.event', 'sessionId' => 'S-T1'],
            ['method' => 'Test.event', 'sessionId' => 'S-OTHER'],
        ]));
        $tab->listen(2.0, static fn (): bool => $seen !== []);
        $tab->listen(0.2);
        self::assertSame(['S-T1'], $seen);

        $tab->detach();
        self::assertFalse($tab->isAttached());
        self::assertTrue($cdp->isOpen(), 'detaching keeps the connection');
    }

    public function testSessionMarkedDetachedByTheBrowser(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T1');

        // as when the tab is closed: Target.detachedFromTarget arrives
        $cdp->call('Test.emitAfter', self::events([['method' => 'Target.detachedFromTarget', 'params' => ['sessionId' => 'S-T1']]]));
        $cdp->listen(2.0, static fn (): bool => !$tab->isAttached());

        self::assertFalse($tab->isAttached());
    }

    public function testSessionIsDetachedWhenTheConnectionCloses(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T1');
        $cdp->close();

        self::assertFalse($tab->isAttached());
        $tab->detach(); // nothing to do, no exception
    }

    public function testWebSocketWrapper(): void
    {
        $ws = new WebSocket($this->server->url(), (new HttpExecutor('http://localhost:1'))->serializer());

        self::assertSame('Chrome/156.0.0.0', $ws->execute(new BrowserGetVersionCDP())->product);
        self::assertNull($ws->execute(new CdpCall('Test.echo'), true));
        self::assertSame($ws->connection(), $ws->connection(), 'one connection while open');

        $ws->close();
        self::assertSame(0, $this->server->wait());
    }
}
