<?php declare(strict_types=1);

namespace Tests\Fixtures\Module\SpyModule;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Chrome\ChromeSwitches;
use Silent\Core\Module\Module;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** Records the steps SessionFactory takes, in order */
final class SpyModule extends Module
{
    /** @var list<string> */
    public static array $calls = [];

    public function listeners(EventDispatcherInterface $dispatcher): void
    {
        self::$calls[] = 'listeners';
        $dispatcher->addListener(BeforeCreateSessionEvent::class, static function (BeforeCreateSessionEvent $e): void {
            self::$calls[] = 'before:' . implode(' ', $e->chromeOptions->getArgs());
        });
        $dispatcher->addListener(AfterCreateSessionEvent::class, static function (AfterCreateSessionEvent $e): void {
            self::$calls[] = 'after:' . $e->session->sessionId;
        });
    }

    public static function capabilities(Capabilities $capabilities, ChromeOptions $options): void
    {
        self::$calls[] = 'capabilities';
        $options->setSwitch(ChromeSwitches::WindowSize, ['900,700']);
    }
}
