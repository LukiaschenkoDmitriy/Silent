<?php declare(strict_types=1);

namespace Tests\Scope;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Command\W3C\Element\Exception\NotFoundElementException;
use Silent\Core\Command\W3C\Location\Exception\LocationNotSetException;
use Silent\Core\Command\W3C\Location\SetLocationCommand;
use Silent\Core\DI\Container;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\DTO\Location\Location;
use Silent\Core\DTO\Window\WindowRect;
use Silent\Core\DTO\Window\WindowType;
use Silent\Core\Scope\Scope;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\Setup\SetupFixture\SetupFixture;
use Tests\Support\Grid;
use Tests\Support\Pages;

#[Group('hub')]
class ScopeTest extends TestCase {
    private CoreSetup $setup;
    private ?WebDriverInterface $webdriver = null;
    private Scope $scope;
    protected function setUp(): void
    {
        if (!Grid::ready()) {
            self::markTestSkipped('No ready grid at ' . Grid::hub());
        }
        // a session of its own, closed in tearDown: never one of the grid that is not the test's
        $this->setup = SetupFixture::boot(new Container());
        $this->webdriver = $this->setup->setWebDriver($this->setup->newSession());
        $this->scope = new Scope($this->setup->getWebDriver());
    }

    public function testScopeNavigator() {
        $navigation = $this->scope->navigation;

        $navigation->to(Pages::a());

        $this->assertEquals(Pages::a(), $navigation->currentUrl());

        $navigation->to(Pages::b());

        $navigation->back();
        $this->assertEquals(Pages::a(), $navigation->currentUrl());
        $navigation->forward();
        $this->assertEquals(Pages::b(), $navigation->currentUrl());

        $navigation->refresh();

        $this->assertEquals(Pages::b(), $navigation->currentUrl());
    }

    public function testScopeWindow() {
        $window = $this->scope->window;

        // the size depends on the screen and the window manager of the node: only that they answer
        $this->assertGreaterThan(0, $window->fullscreen()->width);
        $this->assertGreaterThan(0, $window->maximize()->width);

        $handlesCount = count($window->getHandles());

        $window->create(WindowType::TAB);

        $this->assertEquals($handlesCount + 1, count($window->getHandles()));

        $window->create(WindowType::WINDOW);

        $this->assertEquals($handlesCount + 2, count($window->getHandles()));

        $this->assertEquals($window->setRect(new WindowRect(50, 50, 1000, 1000)), $window->getRect());

        $window->closeCurrent();

        $this->assertEquals(2, count($window->getHandles()));

        $handles = $window->getHandles();

        $window->switchTo($handles[1]);

        $this->assertEquals($handles[1], $window->getCurrent());

        $window->switchTo($handles[0]);

        $this->assertEquals($handles[0], $window->getCurrent());
    }

    public function testScreenshot() {
        $screenshot = $this->scope->screenshot;

        $file = sys_get_temp_dir() . '/silent-test-' . bin2hex(random_bytes(4)) . '.png';
        $screenshot->screenshot($file);

        $this->assertFileExists($file);
        $this->assertStringStartsWith("\x89PNG", (string) file_get_contents($file, length: 4));

        unlink($file);
    }

    public function testLocationException() {
        $location = $this->scope->location;

        $this->expectException(LocationNotSetException::class);
        $this->expectExceptionMessageIs(sprintf("Location is not set. Please set the location using the %s before using this command.", SetLocationCommand::class));

        $location->getLocation();
    }

    public function testLocationInvalidArgument() {
        $location = $this->scope->location;

        $this->expectException(\InvalidArgumentException::class);

        $location->setLocation(new Location(255.5, 255.5));
    }

    public function testLocation() {
        $location = $this->scope->location;

        $location->setLocation(new Location(55.5, 155.5));

        $this->assertEquals(new Location(55.5, 155.5), $location->getLocation());
    }

    public function testDocumentScriptException() {
        $document = $this->scope->document;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs("Template not found: " . __DIR__);

        $document->syncScript(__DIR__);
    }

    public function testDocument() {
        $document = $this->scope->document;

        $syncResult = $document->drySyncScript("return 5+5;");

        $this->assertEquals($syncResult, 10);

        $asyncResult = $document->dryAsyncScript("const [done] = arguments; done(5+12)");

        $this->assertEquals($asyncResult, 17);

        $result = $document->syncScript(__DIR__ . "/scripts/sync.js", ["var2" => 10]);

        $this->assertEquals($result, 30);

        $result = $document->asyncScript(__DIR__ . "/scripts/async.js", ["var1" => 5]);

        $this->assertEquals($result, 55);

        $this->scope->navigation->to(Pages::b());

        $this->assertEquals("Page B", $document->getTitle());

        $this->scope->navigation->to(Pages::a());

        $this->assertStringContainsString("Silent test page A", $document->getPageSource());
    }

    public function testElementInvalidSelector() {
        $this->scope->navigation->to(Pages::a());

        $element = $this->scope->element;

        $this->expectException(NotFoundElementException::class);
        $this->expectExceptionMessageIs("Failed to find an element with the given selector: bod2222y");

        $element->find->element(FindStrategy::CSS_SELECTOR, "bod2222y");
    }

    public function testGetElement() {
        $this->scope->navigation->to(Pages::a());

        $element = $this->scope->element;
        $htmlId = $element->find->element(FindStrategy::CSS_SELECTOR, "html");

        $this->assertEquals("html", $element->get->elementName($htmlId));
        $this->assertEquals("pl", $element->get->elementAttribute($htmlId, "lang"));
        $rect = $element->get->elementRect($htmlId);
        $this->assertEquals([0, 0], [$rect->x, $rect->y]);
        $this->assertGreaterThan(0, $rect->width);
        $this->assertEquals(600, $rect->height);
        $this->assertStringContainsString("Silent test page A", $element->get->elementText($htmlId));
        $this->assertEquals("block", $element->get->elementCSSValue($htmlId, "display"));
    }

    public function tearDown(): void
    {
        $this->webdriver?->closeSession();
    }
}