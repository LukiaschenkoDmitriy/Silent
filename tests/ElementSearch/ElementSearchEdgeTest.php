<?php declare(strict_types=1);

namespace Tests\ElementSearch;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Element\Exception\NotFoundElementException;
use Silent\Core\Command\W3C\Element\Find\FindElementCommand;
use Silent\Core\Command\W3C\Element\Find\FindElementsCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementsInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindShadowElementInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindShadowElementsInCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementAttributeCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementRectCommand;
use Silent\Core\Command\W3C\Element\IsElementEnabledCommand;
use Silent\Core\Command\W3C\Element\IsElementSelectedCommand;
use Silent\Core\DTO\Element\FindConstants;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\DTO\Session\Session;
use Silent\Core\DTO\Window\WindowRect;
use Silent\Core\ElementSearch\Element;
use Silent\Core\ElementSearch\ElementSearch;
use Silent\Core\WebDriver\WebDriverInterface;
use Tests\Fixtures\ElementSearch\RecordingExecutor;

/** ElementSearch and Element over a recording executor: no browser */
final class ElementSearchEdgeTest extends TestCase
{
    private RecordingExecutor $executor;

    private function search(bool $lazy = true, ?\Closure $answer = null): ElementSearch
    {
        $this->executor = new RecordingExecutor($answer ?? static fn ($c): mixed => match (true) {
            $c instanceof FindElementCommand => $c->value === '#missing' ? new NotFoundElementException('#missing') : 'E1',
            $c instanceof FindElementsCommand => $c->value === '.none' ? [] : ['E1', 'E2'],
            $c instanceof FindElementInCommand, $c instanceof FindShadowElementInCommand => 'C1',
            $c instanceof FindElementsInCommand, $c instanceof FindShadowElementsInCommand => ['C1', 'C2'],
            $c instanceof IsElementEnabledCommand => true,
            $c instanceof IsElementSelectedCommand => false,
            $c instanceof GetElementRectCommand => new WindowRect(1, 2, 3, 4),
            $c instanceof GetElementAttributeCommand => null,
            $c instanceof ExecuteScriptCommand => 'js-result',
            default => 'text',
        });
        $webdriver = self::createStub(WebDriverInterface::class);
        $webdriver->method('getExecutor')->willReturn($this->executor);
        $webdriver->method('getSession')->willReturn(new Session(sessionId: 'S'));

        return new ElementSearch($webdriver, $lazy);
    }

    public function testNotFoundIsNull(): void
    {
        self::assertNull($this->search()->findElementByCSS('#missing'));
        self::assertSame(['POST /session/S/element'], $this->executor->requests());
    }

    public function testNoElementsIsAnEmptyList(): void
    {
        self::assertSame([], $this->search()->findElementsByCSS('.none'));
    }

    public function testEveryStrategyHelper(): void
    {
        $search = $this->search();
        $search->findElementByXPath('//a');
        $search->findElementByTag('a');
        $search->findElementByText('Go');
        $search->findElementByPartialText('G');
        $search->findElementsByXPath('//a');
        $search->findElementsByTag('a');
        $search->findElementsByText('Go');
        $search->findElementsByPartialText('G');

        self::assertSame(
            ['xpath', 'tag name', 'link text', 'partial link text', 'xpath', 'tag name', 'link text', 'partial link text'],
            array_map(static fn ($c): string => $c->strategy->value, $this->executor->commands),
        );
    }

    public function testLazyElementsAskNothingUntilUsedAndCacheTheirState(): void
    {
        $element = $this->search()->findElementByCSS('a');

        self::assertCount(1, $this->executor->commands);
        self::assertTrue($element->isElementEnabled());
        self::assertTrue($element->isElementEnabled());
        self::assertFalse($element->isElementSelected());
        self::assertSame('text', $element->getText());
        self::assertSame('text', $element->getText());
        self::assertSame(4, $element->getRect()->height);
        self::assertSame(4, $element->getRect()->height);
        self::assertCount(5, $this->executor->commands, 'one command per state');
    }

    public function testEagerElementsLoadEveryState(): void
    {
        $search = $this->search(lazy: false);
        $elements = $search->findElementsByCSS('a');

        self::assertCount(2, $elements);
        self::assertCount(1 + 2 * 7, $this->executor->commands);

        $search->enableLazyLoading();
        $search->findElementByCSS('a');
        self::assertCount(1 + 2 * 7 + 1, $this->executor->commands);

        $search->disableLazyLoading();
        $search->findElementByCSS('a');
        self::assertCount(1 + 2 * 7 + 1 + 8, $this->executor->commands);
    }

    public function testRefreshStatesAsksAgain(): void
    {
        $element = $this->search()->findElementByCSS('a');
        $element->getName();
        $element->refreshStates();
        $element->getName();

        self::assertCount(1 + 1 + 7, $this->executor->commands);
    }

    public function testActionsGoToTheElement(): void
    {
        $element = $this->search()->findElementByCSS('a');
        $element->click();
        $element->clearValue();
        $element->changeValue('typed');
        $element->getCSSValue('color');

        self::assertSame([
            'POST /session/S/element',
            'POST /session/S/element/E1/click',
            'POST /session/S/element/E1/clear',
            'POST /session/S/element/E1/value',
            'GET /session/S/element/E1/css/color',
        ], $this->executor->requests());
        self::assertSame(FindConstants::ELEMENT, $element->getType());
    }

    public function testChildrenAreSearchedInTheElement(): void
    {
        $element = $this->search()->findElementByCSS('a');

        self::assertSame(FindConstants::ELEMENT, $element->findElementByCSS('b')->getType());
        self::assertCount(2, $element->findElementsByXPath('.//b'));
        self::assertSame(['POST /session/S/element', 'POST /session/S/element/E1/element', 'POST /session/S/element/E1/elements'], $this->executor->requests());
    }

    public function testChildNotFoundIsNull(): void
    {
        $search = $this->search(answer: static fn ($c): mixed => $c instanceof FindElementCommand ? 'E1' : new \RuntimeException('no such element'));
        $element = $search->findElementByCSS('a');

        self::assertNull($element->findElementByTag('b'));
        self::assertNull($element->findShadowElementByTag('b'));
    }

    public function testJsOnTheElementIsBuiltWithItsReference(): void
    {
        $element = $this->search()->findElementByCSS('a');

        self::assertSame('js-result', $element->getElementProperty('value'));
        $element->setElementProperty('value', ['a' => "q\"uote"]);
        $element->runElementFunction('scrollIntoView', [true]);

        $scripts = array_map(static fn ($c) => $c->script, array_slice($this->executor->commands, 1));
        self::assertSame([
            'return arguments[0].value;',
            'return arguments[0].value = {"a":"q\"uote"};',
            'return arguments[0].scrollIntoView(...[true]);',
        ], $scripts);
        self::assertSame([[FindConstants::ELEMENT => 'E1']], $this->executor->commands[1]->args);
    }

    // known bug: Element::getAttribute (src/Core/ElementSearch/Element.php:104) is typed string, but an absent attribute is null (W3CGetElementScope::elementAttribute returns ?string): TypeError
    #[Group('known-bug')]
    public function testMissingAttributeDoesNotThrow(): void
    {
        $element = $this->search()->findElementByCSS('a');

        self::assertContains($element->getAttribute('data-missing'), [null, '']);
    }

    // known bug: Element::findShadowElement(s) (src/Core/ElementSearch/Element.php:230, 244) type what they find as SHADOW_ROOT, but /shadow/{id}/element answers element references: JS then gets {"shadow-6066-...": id} for an element
    #[Group('known-bug')]
    public function testAnElementFoundInAShadowRootIsAnElement(): void
    {
        $element = $this->search()->findElementByCSS('host');

        self::assertSame(FindConstants::ELEMENT, $element->findShadowElementByCSS('b')->getType());
    }

    public function testShadowHelpersUseEveryStrategy(): void
    {
        $element = $this->search()->findElementByCSS('host');
        $element->findShadowElementByXPath('x');
        $element->findShadowElementByText('t');
        $element->findShadowElementByPartialText('p');
        $element->findShadowElementsByCSS('c');
        $element->findShadowElementsByTag('g');
        $element->findShadowElementsByXPath('x');
        $element->findShadowElementsByText('t');
        self::assertCount(2, $element->findShadowElementsByPartialText('p'));

        self::assertSame('POST /session/S/shadow/E1/element', $this->executor->requests()[1]);
        self::assertSame('POST /session/S/shadow/E1/elements', $this->executor->requests()[4]);
    }

    public function testConstructingAnEagerElementDirectly(): void
    {
        $this->search();
        $element = new Element(
            (new \ReflectionProperty(ElementSearch::class, 'scope'))->getValue($this->search()),
            'X',
            FindConstants::SHADOW_ROOT,
            lazy: true,
        );

        self::assertSame(FindConstants::SHADOW_ROOT, $element->getType());
        self::assertSame([], $this->executor->commands);
    }
}
