<?php declare(strict_types=1);

namespace Tests\ElementSearch;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\DI\Container;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\ElementSearch\ElementSearch;
use Silent\Core\Scope\Scope;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\Setup\SetupFixture\SetupFixture;
use Tests\Support\Grid;
use Tests\Support\Pages;

#[Group('hub')]
class ElementSearchTest extends TestCase {
    private ElementSearch $search;
    private Scope $scope;
    private CoreSetup $setup;
    private ?WebDriverInterface $webdriver = null;
    protected function setUp(): void
    {
        if (!Grid::ready()) {
            self::markTestSkipped('No ready grid at ' . Grid::hub());
        }
        // a session of its own, closed in tearDown: never one of the grid that is not the test's
        $this->setup = SetupFixture::boot(new Container());
        $this->webdriver = $this->setup->setWebDriver($this->setup->newSession());
        $this->scope = new Scope($this->setup->getWebDriver());
        $this->search = new ElementSearch($this->setup->getWebDriver(), true);
    }

    public function testElementSearch() {
        $this->scope->navigation->to(Pages::a());

        $html = $this->search->findElement(FindStrategy::CSS_SELECTOR, "html");

        $this->assertEquals("html", $html->getName());
        $this->assertEquals("pl", $html->getAttribute("lang"));

        $body = $html->findElement(FindStrategy::CSS_SELECTOR, "body");

        $this->assertEquals("body", $body->getName());

        $this->assertEquals(600, $body->getElementProperty("clientHeight"));
        $this->assertEquals(["interrupted" => false], $body->runElementFunction("scroll", [10, 20]));
        $this->assertEquals("[object HTMLBodyElement]", $body->runJsCodeOnElement(".toLocaleString()"));

        $body->setElementProperty("classList", ["test1 test2"]);
        $this->assertEquals(["test1", "test2"], $body->getElementProperty("classList"));
    }

    protected function tearDown(): void
    {
        $this->webdriver?->closeSession();
    }
}