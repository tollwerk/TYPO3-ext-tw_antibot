<?php

/**
 * Discards the values of a submission whose form is closed, before EXT:form maps them and stores its uploads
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

use Jkphl\Antibot\Domain\Exceptions\RuntimeException;
use Jkphl\Antibot\Ports\Exceptions\InvalidArgumentException;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Form\FormGuards;
use Tollwerk\TwAntibot\Protection\Guard;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Event\BeforeRenderableIsValidatedEvent;

/**
 * Discards the values of a submission whose form is closed, before EXT:form maps them and stores its uploads
 *
 * A submission that is not accepted goes back to its step, and EXT:form maps the values of that step all the same:
 * an upload lands in the storage although no finisher runs, not even the one that deletes uploads. A banned client
 * could fill the storage that way, as often as it likes. The verdict is made before, when the step is resolved.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
#[AsEventListener('tollwerk/tw-antibot/discard-closed-values')]
final readonly class DiscardClosedValues
{
    /**
     * Constructor
     *
     * @param FormGuards $guards Guards of the forms
     */
    public function __construct(private FormGuards $guards) {}

    /**
     * Discard the value of an element if the form is closed
     *
     * @param BeforeRenderableIsValidatedEvent $event Event
     *
     * @return void
     *
     * @throws InvalidArgumentException If a field of the form has an invalid name
     * @throws InvalidOptionException If an option of the form is unknown or in a shape that cannot be read
     * @throws RuntimeException If the checks are set up twice
     */
    public function __invoke(BeforeRenderableIsValidatedEvent $event): void
    {
        if (null === $event->value) {
            return;
        }

        $guard = $this->guards->guard($event->formRuntime->getFormDefinition(), $event->request);
        if (!($guard instanceof Guard) || (!$guard->isBanned() && true !== $guard->verdict()?->isClosed())) {
            return;
        }

        $event->value = null;
    }
}
