<?php declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Actions\Actions;
use Silent\Core\Actions\Key;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Element\Find\FindElementCommand;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\Session\SessionFactory;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Support\Grid;

/** The Actions builder in a real Chrome: keys, clicks and the wheel reach the page */
#[Group('hub')]
final class ActionsHubTest extends TestCase
{
    private const PAGE = '<!DOCTYPE html><html><body style="margin:0;height:5000px">'
        . '<input id="field" style="position:fixed;left:10px;top:10px;width:200px">'
        . '<button id="button" style="position:fixed;left:10px;top:60px;width:100px;height:40px" onclick="this.dataset.clicks=(+this.dataset.clicks||0)+1">x</button>'
        . '</body></html>';

    private ?WebDriverInterface $webdriver = null;

    protected function setUp(): void
    {
        if (!Grid::ready()) {
            self::markTestSkipped('No ready grid at ' . Grid::hub());
        }
        $this->webdriver = (new SessionFactory(null, Grid::hub()))->create(SessionFactory::chromeCapabilities());
        $this->webdriver->executeW3C(new NavigateToCommand('data:text/html;charset=utf-8,' . rawurlencode(self::PAGE)));
    }

    protected function tearDown(): void
    {
        $this->webdriver?->closeSession();
    }

    public function testKeysClicksAndWheel(): void
    {
        $field = (string) $this->webdriver->executeW3C(new FindElementCommand(FindStrategy::CSS_SELECTOR, '#field'));

        Actions::create()
            ->mouse()->moveToElement($field)->click()
            ->keyboard()->type('Silent ż')->press(Key::BACKSPACE)->press(Key::SHIFT, 'x')
            ->mouse()->move(60, 80)->doubleClick()
            ->wheel()->scroll(300, 300, deltaY: 700)
            ->end()->pause(200)
            ->perform($this->webdriver);

        self::assertSame('Silent X', $this->script("return document.getElementById('field').value"));
        self::assertSame('2', $this->script("return document.getElementById('button').dataset.clicks"));
        self::assertGreaterThan(0, $this->script('return scrollY'));
    }

    private function script(string $code): mixed
    {
        return $this->webdriver->executeW3C(new ExecuteScriptCommand($code));
    }
}
