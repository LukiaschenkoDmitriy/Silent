<?php declare(strict_types=1);

namespace Tests\Core\Module;

use PHPUnit\Framework\TestCase;
use Silent\Core\Module\Dashboard;
use Silent\Core\Module\Module;

final class DashboardTest extends TestCase
{
    public function testStatsAreKeptInOrder(): void
    {
        $cards = Dashboard::make()
            ->stat('Bot', 'Runs', description: '@b', tone: 'success', icon: 'check')
            ->stat('Queue', '0')
            ->cards();
        $this->assertSame([
            ['type' => 'stat', 'label' => 'Bot', 'value' => 'Runs', 'description' => '@b', 'tone' => 'success', 'icon' => 'check'],
            ['type' => 'stat', 'label' => 'Queue', 'value' => '0', 'description' => null, 'tone' => 'gray', 'icon' => null],
        ], $cards);
    }

    public function testAnUnknownToneOrIconIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Dashboard::make()->stat('X', '1', tone: 'purple');
    }

    public function testAnUnknownIconIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Dashboard::make()->stat('X', '1', icon: 'rocket');
    }

    public function testAModuleShowsNothingByDefault(): void
    {
        $this->assertNull(Module::dashboard());
    }
}
