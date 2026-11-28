<?php

/**
 * Finisher that fails while a test asks it to, like a mail that cannot be sent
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

use Override;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;

/**
 * Finisher that fails while a test asks it to, like a mail that cannot be sent
 *
 * EXT:form creates finishers itself, so the test switches the failure with a static property.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class FailingFinisher extends AbstractFinisher
{
    /**
     * Whether the finisher fails
     *
     * @var boolean
     */
    public static bool $fails = false;

    /**
     * Fail if asked to
     *
     * @return void
     *
     * @throws FinisherException If asked to fail
     */
    #[Override]
    protected function executeInternal(): void
    {
        if (self::$fails) {
            throw new FinisherException('The mail could not be sent', 1795881200);
        }
    }
}
