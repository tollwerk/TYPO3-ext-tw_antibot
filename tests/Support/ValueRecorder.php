<?php

/**
 * Listener that records the values EXT:form maps, after tw_antibot had its say about them
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Support;

use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Event\BeforeRenderableIsValidatedEvent;

/**
 * Listener that records the values EXT:form maps, after tw_antibot had its say about them
 *
 * EXT:form maps uploads through the same event, which the testing framework cannot send; a text shows the same.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class ValueRecorder
{
    /**
     * Values by the identifier of the element
     *
     * @var array<string, mixed>
     */
    public static array $values = [];

    /**
     * Record the value of an element
     *
     * @param BeforeRenderableIsValidatedEvent $event Event
     *
     * @return void
     */
    public function __invoke(BeforeRenderableIsValidatedEvent $event): void
    {
        if ($event->renderable instanceof Page) {
            return;
        }

        self::$values[$event->renderable->getIdentifier()] = $event->value;
    }
}
