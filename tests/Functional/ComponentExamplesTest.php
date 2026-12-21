<?php

/**
 * Each example of a component of tw_antibot renders: traps out of reach, the notice readable
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerExceptionInterface;
use Tollwerk\TwKaleidoskop\Example\ExampleRenderer;
use Tollwerk\TwKaleidoskop\Example\Examples;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use UnexpectedValueException;

/**
 * Each example of a component of tw_antibot renders: traps out of reach, the notice readable
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class ComponentExamplesTest extends FunctionalTestCase
{
    /**
     * Extensions under test
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $testExtensionsToLoad = [
        'tollwerk/tw-base',
        'tollwerk/tw-kaleidoskop',
        'tollwerk/tw-antibot',
    ];

    /**
     * Extensions of the core that tw_base needs
     *
     * @var array<non-empty-string>
     */
    #[Override]
    protected array $coreExtensionsToLoad = ['filemetadata'];

    /**
     * Every example of every component
     *
     * @return iterable<string, array{string, string}>
     *
     * @throws UnexpectedValueException If a file with examples is invalid
     */
    public static function examples(): iterable
    {
        foreach (Examples::find(\dirname(__DIR__, 2) . '/Resources/Private/Components') as $component => $file) {
            foreach (array_keys(Examples::fromFile($file)->examples) as $example) {
                yield $component . '#' . $example => [$component, $example];
            }
        }
    }

    /**
     * Visible inputs are traps inside a hidden container, out of the order of focus and without autofill; the notice
     * is an alert with text, and its links have text
     *
     * @param string $component Component
     * @param string $example   Example
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example is missing
     */
    #[Test]
    #[DataProvider('examples')]
    public function exampleRenders(string $component, string $example): void
    {
        $html = $this->get(ExampleRenderer::class)->render($component, $example);
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html, LIBXML_NOERROR);
        self::assertNotSame('', trim($html));

        foreach ($document->querySelectorAll('input:not([type="hidden"])') as $trap) {
            self::assertInstanceOf(Element::class, $trap);
            self::assertInstanceOf(Element::class, $trap->closest('[hidden]'), 'A trap outside a hidden container');
            self::assertSame('-1', $trap->getAttribute('tabindex'));
            self::assertSame('off', $trap->getAttribute('autocomplete'));
            self::assertSame('', $trap->getAttribute('value'));
        }

        foreach ($document->querySelectorAll('.AntibotNotice__heading, a') as $element) {
            self::assertNotSame('', trim($element->textContent ?? ''));
        }
    }

    /**
     * The notice offers the contact address as a link, and leaves the paragraph out without one
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example is missing
     */
    #[Test]
    public function theNoticeOffersTheContactAddress(): void
    {
        $renderer = $this->get(ExampleRenderer::class);
        $contact = HTMLDocument::createFromString(
            '<!DOCTYPE html><html lang="en"><body>' . $renderer->render('twc:antibot.notice', 'contact'),
            LIBXML_NOERROR,
        );
        $plain = HTMLDocument::createFromString(
            '<!DOCTYPE html><html lang="en"><body>' . $renderer->render('twc:antibot.notice', 'plain'),
            LIBXML_NOERROR,
        );

        self::assertSame('mailto:hello@example.org', $contact->querySelector('a')?->getAttribute('href'));
        self::assertNull($plain->querySelector('a'));
        self::assertCount(1, $plain->querySelectorAll('p'));
    }

    /**
     * The notice takes the focus when its page loads, under a heading, and takes the place of a form
     *
     * An alert in the markup of a page that loads is not announced: the notice always comes with a whole page.
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example is missing
     */
    #[Test]
    public function theNoticeTakesTheFocusUnderAHeading(): void
    {
        $renderer = $this->get(ExampleRenderer::class);
        $plain = HTMLDocument::createFromString(
            '<!DOCTYPE html><html lang="en"><body>' . $renderer->render('twc:antibot.notice', 'plain'),
            LIBXML_NOERROR,
        );
        $placed = HTMLDocument::createFromString(
            '<!DOCTYPE html><html lang="en"><body>' . $renderer->render('twc:antibot.notice', 'placed'),
            LIBXML_NOERROR,
        );

        $notice = $plain->querySelector('.AntibotNotice');
        self::assertInstanceOf(Element::class, $notice);
        self::assertTrue($notice->hasAttribute('autofocus'));
        self::assertSame('-1', $notice->getAttribute('tabindex'));
        self::assertFalse($notice->hasAttribute('role'));
        self::assertFalse($notice->hasAttribute('id'), 'No empty id');
        self::assertNotNull($plain->querySelector('h2.AntibotNotice__heading'));

        self::assertSame('contact-1', $placed->querySelector('.AntibotNotice.Contact')?->getAttribute('id'));
        self::assertNotNull($placed->querySelector('h3.AntibotNotice__heading'));
    }

    /**
     * An address with quotes and angle brackets stays an address: in the link and its text
     *
     * @return void
     *
     * @throws ContainerExceptionInterface If a service is missing
     * @throws UnexpectedValueException If an example is missing
     */
    #[Test]
    public function theNoticeEscapesTheContactAddress(): void
    {
        $html = $this->get(ExampleRenderer::class)->render('twc:antibot.notice', 'quoted');
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html lang="en"><body>' . $html, LIBXML_NOERROR);

        $link = $document->querySelector('a');
        self::assertInstanceOf(Element::class, $link);
        self::assertSame('mailto:"Ada <office>"@example.org', $link->getAttribute('href'));
        self::assertSame('"Ada <office>"@example.org', $link->textContent);
        self::assertNull($document->querySelector('office'));
    }
}
