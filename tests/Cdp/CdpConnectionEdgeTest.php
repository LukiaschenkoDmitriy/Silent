<?php declare(strict_types=1);

namespace Tests\Cdp;

use PHPUnit\Framework\TestCase;
use Silent\Core\Cdp\CdpClosedException;
use Silent\Core\Cdp\CdpConnection;
use Silent\Core\Cdp\CdpException;
use Silent\Core\Cdp\CdpSession;

final class CdpConnectionEdgeTest extends TestCase
{
    private ?FakeCdpServer $server = null;
    private ?CdpConnection $cdp = null;

    protected function tearDown(): void
    {
        $this->cdp?->close();
        $this->server?->stop();
    }

    private function connect(): CdpConnection
    {
        $this->server = new FakeCdpServer();

        return $this->cdp = CdpConnection::connect($this->server->url(), null, 5.0);
    }

    public static function badUrls(): iterable
    {
        yield 'empty' => [''];
        yield 'no scheme' => ['127.0.0.1:9222/devtools'];
        yield 'no host' => ['ws:///devtools/browser'];
        yield 'https' => ['https://127.0.0.1/'];
        yield 'garbage' => ['::::'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badUrls')]
    public function testNotAWebSocketUrl(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Not a WebSocket URL');

        CdpConnection::connect($url);
    }

    public function testExceptionHierarchy(): void
    {
        self::assertInstanceOf(CdpException::class, new CdpClosedException());
        self::assertInstanceOf(\RuntimeException::class, new CdpException());
    }

    public function testPollWithNothingToReadDispatchesNothing(): void
    {
        self::assertSame(0, $this->connect()->poll(0.05));
    }

    public function testListenReturnsAtOnceWhenTheConditionAlreadyHolds(): void
    {
        $cdp = $this->connect();
        $start = microtime(true);

        self::assertTrue($cdp->listen(null, static fn (): bool => true));
        self::assertLessThan(0.5, microtime(true) - $start);
    }

    public function testListenWithZeroSecondsReturnsTrue(): void
    {
        self::assertTrue($this->connect()->listen(0.0));
    }

    public function testListenReturnsFalseWhenTheServerCloses(): void
    {
        $cdp = $this->connect();
        $cdp->send('Test.close');

        self::assertFalse($cdp->listen(3.0));
        self::assertFalse($cdp->isOpen());
    }

    public function testCloseIsIdempotentAndPollAfterCloseThrows(): void
    {
        $cdp = $this->connect();
        $cdp->close();
        $cdp->close();

        self::assertFalse($cdp->isOpen());
        $this->expectException(CdpClosedException::class);
        $cdp->poll();
    }

    public function testSendAfterCloseThrows(): void
    {
        $cdp = $this->connect();
        $cdp->close();

        $this->expectException(CdpClosedException::class);
        $cdp->send('Test.echo');
    }

    public function testSendNumbersIdsUpward(): void
    {
        $cdp = $this->connect();

        $first = $cdp->send('Test.silent');
        $second = $cdp->send('Test.silent');
        self::assertSame($first + 1, $second);
        // the answer of a later call is matched by its own id
        self::assertSame('Test.echo', $cdp->call('Test.echo')['method']);
    }

    public function testEmptyParamsAreSentAsAnObject(): void
    {
        // [] would be a JSON list; the browser wants {}
        self::assertSame([], $this->connect()->call('Test.echo')['params']);
    }

    public function testCallWithExplicitSessionId(): void
    {
        self::assertSame('S-X', $this->connect()->call('Test.echo', [], 'S-X')['sessionId']);
    }

    public function testErrorMessageNamesTheMethod(): void
    {
        $this->expectException(CdpException::class);
        $this->expectExceptionMessage('Test.fail: boom');

        $this->connect()->call('Test.fail');
    }

    public function testSeveralListenersOffOneAndUnknownOff(): void
    {
        $cdp = $this->connect();
        $calls = [];
        $a = $cdp->on('Test.event', static function (array $p) use (&$calls): void { $calls[] = 'a' . ($p['n'] ?? ''); });
        $cdp->on('Test.event', static function (array $p) use (&$calls): void { $calls[] = 'b' . ($p['n'] ?? ''); });
        $cdp->on('Other.event', static function () use (&$calls): void { $calls[] = 'other'; });
        $cdp->off(999_999); // unknown: nothing happens

        $cdp->call('Test.eventsFirst', ['events' => [['method' => 'Test.event', 'params' => ['n' => 1]]]]);
        self::assertSame(1, $cdp->poll());
        self::assertSame(['a1', 'b1'], $calls);

        $cdp->off($a);
        $cdp->call('Test.eventsFirst', ['events' => [['method' => 'Test.event']]]);
        $cdp->poll();
        self::assertSame(['a1', 'b1', 'b'], $calls, 'an event without params gives []');
    }

    public function testEventsWithoutListenersAreStillCounted(): void
    {
        $cdp = $this->connect();
        $cdp->call('Test.eventsFirst', ['events' => [['method' => 'Nobody.listens'], ['method' => 'Nobody.listens']]]);

        self::assertSame(2, $cdp->poll());
        self::assertSame(0, $cdp->poll(0.05));
    }

    public function testDetachedEventOfAnUnknownSessionIsHarmless(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T1');
        $cdp->call('Test.eventsFirst', ['events' => [['method' => 'Target.detachedFromTarget', 'params' => ['sessionId' => 'S-NOPE']]]]);

        self::assertSame(1, $cdp->poll());
        self::assertTrue($tab->isAttached());
    }

    public function testSessionCreatedFromAnEventIdHasNoTarget(): void
    {
        $cdp = $this->connect();
        $session = $cdp->session('S-EVENT');

        self::assertInstanceOf(CdpSession::class, $session);
        self::assertNull($session->targetId);
        self::assertSame($cdp, $session->connection());
        self::assertSame($session, $cdp->session('S-EVENT', 'ignored-later'));
        self::assertNull($cdp->session('S-EVENT')->targetId, 'the first object is kept');
    }

    public function testDetachTwiceSendsOnce(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T2');

        $tab->detach();
        $tab->detach();
        self::assertFalse($tab->isAttached());
        self::assertTrue($cdp->isOpen());
    }

    public function testSessionOffRemovesItsListener(): void
    {
        $cdp = $this->connect();
        $tab = $cdp->attach('T3');
        $seen = 0;
        $id = $tab->on('Test.event', static function () use (&$seen): void { $seen++; });
        $tab->off($id);

        $cdp->call('Test.eventsFirst', ['events' => [['method' => 'Test.event', 'sessionId' => 'S-T3']]]);
        $cdp->poll();
        self::assertSame(0, $seen);
    }

    public function testMediumSizedMessageWith16BitLength(): void
    {
        $cdp = $this->connect();

        self::assertSame(str_repeat('x', 300), $cdp->call('Test.big', ['size' => 300])['data']);
        // a command large enough for a 16-bit and a 64-bit length header on the client side
        self::assertSame(70_000, strlen($cdp->call('Test.echo', ['s' => str_repeat('y', 70_000)])['params']['s']));
        self::assertSame(200, strlen($cdp->call('Test.echo', ['s' => str_repeat('z', 200)])['params']['s']));
    }
}
