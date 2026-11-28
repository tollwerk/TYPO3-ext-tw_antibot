<?php

/**
 * Time of the request for jkphl/antibot, from the clock of TYPO3 that stands still during a request
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Protection;

use Jkphl\Antibot\Ports\Contract\ClockInterface;
use Override;
use TYPO3\CMS\Core\Clock\RequestClock;

/**
 * Time of the request for jkphl/antibot, from the clock of TYPO3 that stands still during a request
 *
 * The checks of timing and the ends of bans take the real time of the request, not the aspect "date" of the context:
 * a preview with a simulated time sets that aspect, which would sign the fields with the simulated time, ban an editor
 * who sends the form for a test, and delete every ban that ends before it.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class RequestTime implements ClockInterface
{
    /**
     * Constructor
     *
     * @param RequestClock $clock Clock of TYPO3, at the start of the request
     */
    public function __construct(private RequestClock $clock) {}

    /**
     * Time of the request
     *
     * @return integer Unix timestamp
     */
    #[Override]
    public function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
