<?php

/**
 * Renders a protected form of EXT:form with its protective fields, or the notice in its place
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Form\EventListener;

use InvalidArgumentException as SplArgumentException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Form\FormGuards;
use Tollwerk\TwAntibot\Protection\Guard;
use Tollwerk\TwAntibot\Protection\Verdict;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Exception\TypeDefinitionNotFoundException;
use TYPO3\CMS\Form\Domain\Exception\TypeDefinitionNotValidException;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Renders a protected form of EXT:form with its protective fields, or the notice in its place
 *
 * Every way a form reaches the frontend, the content element, the view helper "formvh:render" or a plugin of its own,
 * ends in the renderer, which dispatches this event for the form before it resolves the template. Exchanging the
 * template here replaces the whole form with the notice, which takes the classes of the form and so its place in the
 * layout, and its id, which the action of the form jumps to. The protective fields join the first step as an element
 * of their own; after an expired submission, with an explanation that the form needs sending again.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
#[AsEventListener('tollwerk/tw-antibot/render-protection')]
final readonly class RenderProtection
{
    /**
     * Identifier of the element with the protective fields
     *
     * @var string
     */
    public const string ELEMENT = 'antibot-fields';

    /**
     * Template of the notice
     *
     * @var string
     */
    public const string NOTICE = 'AntibotBlocked';

    /**
     * Constructor
     *
     * @param FormGuards $guards Guards of the forms
     */
    public function __construct(private FormGuards $guards) {}

    /**
     * Add the protective fields, or show the notice
     *
     * @param BeforeRenderableIsRenderedEvent $event Event
     *
     * @return void
     *
     * @throws TypeDefinitionNotFoundException If the configuration of EXT:form lacks the element
     * @throws TypeDefinitionNotValidException If the element is configured wrongly
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option of the form is unknown or in a shape that cannot be read
     * @throws PropagateResponseException If a refused submission has a page of its own, with the redirect to it
     * @throws SplArgumentException If the redirect cannot be created
     * @throws RuntimeException If the checks are set up twice
     */
    public function __invoke(BeforeRenderableIsRenderedEvent $event): void
    {
        $form = $event->renderable;
        if (!$form instanceof FormDefinition) {
            return;
        }

        $guard = $this->guards->guard($form, $event->formRuntime->getRequest());
        if (!$guard instanceof Guard) {
            return;
        }

        // The form and its notice belong to one client alike
        $guard->keepPagePrivate();
        if ($guard->isBanned() || true === $guard->verdict()?->isClosed()) {
            $this->redirect($event->formRuntime, $guard);
            $this->close($form, $guard);

            return;
        }

        $this->arm($event->formRuntime, $form, $guard);
    }

    /**
     * Send a refused submission to the page the site keeps for it, the same with and without a ban
     *
     * A page that is hidden or missing has no address. A redirect would end on the home page without a word, so the
     * notice takes the place of the form.
     *
     * @param FormRuntime $runtime Runtime of the form
     * @param Guard       $guard   Guard
     *
     * @return void
     *
     * @throws PropagateResponseException If there is such a page
     * @throws SplArgumentException If the redirect cannot be created
     */
    private function redirect(FormRuntime $runtime, Guard $guard): void
    {
        $request = $runtime->getRequest();
        $content = $request->getAttribute('currentContentObject');
        if (
            Verdict::Refused !== $guard->verdict()
            || 0 === $guard->refusedPage()
            || !$content instanceof ContentObjectRenderer
        ) {
            return;
        }

        $url = $content->createUrl(['parameter' => $guard->refusedPage()]);
        if ('' === $url) {
            return;
        }

        throw new PropagateResponseException(
            new RedirectResponse(GeneralUtility::locationHeaderUrl($url, $request), 303),
            1797000000,
        );
    }

    /**
     * Show the notice in place of the form
     *
     * @param FormDefinition $form  Form
     * @param Guard          $guard Guard
     *
     * @return void
     */
    private function close(FormDefinition $form, Guard $guard): void
    {
        $attributes = $form->getRenderingOptions()['fluidAdditionalAttributes'] ?? null;
        $class = \is_array($attributes) ? $attributes['class'] ?? '' : '';
        $form->setRenderingOption('antibotContact', $guard->contact());
        $form->setRenderingOption('antibotRepeated', Verdict::Repeated === $guard->verdict());
        $form->setRenderingOption('antibotRefused', Verdict::Refused === $guard->verdict());
        $form->setRenderingOption('antibotClass', \is_string($class) ? $class : '');
        $form->setRenderingOption('antibotLevel', $guard->level());
        $form->setRenderingOption('templateName', self::NOTICE);
    }

    /**
     * Add the protective fields to the first step
     *
     * @param FormRuntime    $runtime Runtime of the form
     * @param FormDefinition $form    Form
     * @param Guard          $guard   Guard
     *
     * @return void
     *
     * @throws TypeDefinitionNotFoundException If the configuration of EXT:form lacks the element
     * @throws TypeDefinitionNotValidException If the element is configured wrongly
     */
    private function arm(FormRuntime $runtime, FormDefinition $form, Guard $guard): void
    {
        $page = $runtime->getCurrentPage();
        if (!$page instanceof Page || 0 !== $page->getIndex()) {
            return;
        }

        // Coming back from a later step, the request carries no fields and is not judged
        $kept = $guard->verdict() instanceof Verdict ? null : $this->guards->kept($runtime);
        $element = $form->getElementByIdentifier(self::ELEMENT) ?? $page->createElement(self::ELEMENT, 'AntibotFields');
        $element->setRenderingOption(FormGuards::OPTION, $kept ?? $guard->fields());
        $element->setRenderingOption('antibotExpired', Verdict::Expired === $guard->verdict());
    }
}
