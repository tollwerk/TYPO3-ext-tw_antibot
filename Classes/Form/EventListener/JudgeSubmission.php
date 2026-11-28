<?php

/**
 * Judges the submission of a protected form of EXT:form before its finishers run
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

use Doctrine\DBAL\Exception as DBALException;
use InvalidArgumentException as SplArgumentException;
use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use RuntimeException as SplRuntimeException;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Form\Finisher\RememberContent;
use Tollwerk\TwAntibot\Form\FormGuards;
use Tollwerk\TwAntibot\Protection\Guard;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent;
use TYPO3\CMS\Form\Exception as FormException;

/**
 * Judges the submission of a protected form of EXT:form before its finishers run
 *
 * Only a submission the form goes on to process is judged: the cached action of a plugin shows the form without
 * looking at the request, and a judgement there would refuse, and ban, a request the form never handles.
 *
 * The first step carries the protective fields and is judged by them. The step that completes the form is judged by
 * its content, over the values of all steps: those of the step sent from the request, the others from the form
 * state. A form with one step gets both at once.
 *
 * A submission that completes a form is not rendered again: it goes straight to the finishers, which send the mail.
 * A submission that is not accepted therefore goes back to the step it came from, which keeps the finishers from
 * running and the values in the form; the rendering then shows the notice, or the form again with fresh protective
 * fields if the submission expired. A banned client gets the notice, submission or not.
 *
 * The form state keeps the protective fields of an accepted first step. A person who goes back to it gets them
 * again, and may send it at once; fresh fields would refuse that as too early.
 *
 * A form that refuses repeated content remembers it in a finisher of its own, behind the others and before a
 * redirect: if a field is invalid or a finisher fails, the content does not count as received.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
#[AsEventListener('tollwerk/tw-antibot/judge-submission')]
final readonly class JudgeSubmission
{
    /**
     * Constructor
     *
     * @param FormGuards $guards Guards of the forms
     */
    public function __construct(private FormGuards $guards) {}

    /**
     * Judge the submission
     *
     * @param AfterCurrentPageIsResolvedEvent $event Event
     *
     * @return void
     *
     * @throws FormException If the form has no first step
     * @throws DBALException If a ban cannot be recorded
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option of the form is unknown or in a shape that cannot be read
     * @throws SplArgumentException If the values cannot become a request, or the finisher cannot be created
     * @throws RuntimeException If the checks are set up twice
     */
    public function __invoke(AfterCurrentPageIsResolvedEvent $event): void
    {
        $form = $event->formRuntime->getFormDefinition();
        $guard = $this->guards->guard($form, $event->request);
        if (!$guard instanceof Guard) {
            return;
        }

        if ($guard->isBanned()) {
            $event->currentPage = $event->lastDisplayedPage ?? $form->getPageByIndex(0);

            return;
        }

        $processed = $event->formRuntime->canProcessFormSubmission();
        $first = $processed && $this->guards->isFirstStep($form, $event->request, $event->lastDisplayedPage);
        $finished = $processed && !$event->currentPage instanceof Page;
        $verdict = $first ? $guard->judgeFields() : null;
        if ($finished && false !== $verdict?->isAccepted()) {
            $verdict = $guard->judgeContent($this->values($event));
        }

        if ($verdict instanceof \Tollwerk\TwAntibot\Protection\Verdict && !$verdict->isAccepted()) {
            $event->currentPage = $event->lastDisplayedPage ?? $form->getPageByIndex(0);

            return;
        }

        if ($first) {
            $this->guards->keep($event->formRuntime, $guard, $finished);
        }

        if (!$finished || !$guard->remembersContent()) {
            return;
        }

        $this->rememberAfterFinishers($form);
    }

    /**
     * Values of all elements of the form: those of the step sent from the request, the others from the form state
     *
     * @param AfterCurrentPageIsResolvedEvent $event Event
     *
     * @return array<string, mixed> Values by the identifier of the element
     *
     * @throws FormException If the form has no first step
     */
    private function values(AfterCurrentPageIsResolvedEvent $event): array
    {
        $form = $event->formRuntime->getFormDefinition();
        $arguments = $event->request->getArguments();
        $page = $event->lastDisplayedPage ?? $form->getPageByIndex(0);
        $sent = [];
        foreach ($page->getElementsRecursively() as $element) {
            $sent[$element->getIdentifier()] = true;
        }

        $values = [];
        foreach (array_keys($form->getElements()) as $identifier) {
            $identifier = (string) $identifier;
            if (RenderProtection::ELEMENT === $identifier) {
                continue;
            }

            $values[$identifier] = isset($sent[$identifier])
                ? $this->argument($arguments, $identifier)
                : $event->formRuntime->getFormState()?->getFormValue($identifier);
        }

        return $values;
    }

    /**
     * Value of an element in the arguments of the form, by its identifier, which may name a path with dots
     *
     * @param array<array-key, mixed> $arguments  Arguments of the form
     * @param string                  $identifier Identifier of the element
     *
     * @return mixed Null if the element sent nothing
     */
    private function argument(array $arguments, string $identifier): mixed
    {
        // A missing path, and an empty one, which no element has, mean that the element sent nothing
        try {
            return ArrayUtility::getValueByPath($arguments, $identifier, '.');
        } catch (SplRuntimeException) {
            return null;
        }
    }

    /**
     * Remember the content once the finishers succeeded, before a redirect, which ends the request
     *
     * @param FormDefinition $form Form
     *
     * @return void
     *
     * @throws SplArgumentException If the finisher cannot be created
     */
    private function rememberAfterFinishers(FormDefinition $form): void
    {
        $finishers = $form->getFinishers();
        $form->setOptions(['finishers' => []], true);

        // Like EXT:form itself, from the container, which injects the services of every finisher
        $remember = GeneralUtility::makeInstance(RememberContent::class);
        $remember->setFinisherIdentifier(RememberContent::IDENTIFIER);
        foreach ($finishers as $finisher) {
            if ($finisher instanceof RedirectFinisher && $remember instanceof RememberContent) {
                $form->addFinisher($remember);
                $remember = null;
            }

            $form->addFinisher($finisher);
        }

        if (!($remember instanceof RememberContent)) {
            return;
        }

        $form->addFinisher($remember);
    }
}
