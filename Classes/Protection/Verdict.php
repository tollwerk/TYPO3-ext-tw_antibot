<?php

/**
 * Judgement of a submission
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

/**
 * Judgement of a submission
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
enum Verdict
{
    /**
     * The submission passed every check; the form goes on with its own validation
     */
    case Accepted;

    /**
     * The submission came too late, or under the protective fields of another session or configuration of the form; the
     * form is shown again with what was entered and fresh fields, and nobody is banned
     */
    case Expired;

    /**
     * The submission repeats content accepted before, such as after a double click; the notice says it arrived, and
     * nobody is banned
     */
    case Repeated;

    /**
     * The submission failed a check or came without the protective fields; the client is banned if the form says so and
     * the check is none that refuses without a ban, and the notice is the same either way
     */
    case Refused;

    /**
     * The client was banned before
     */
    case Banned;

    /**
     * Whether the form may process the submission
     *
     * @return boolean
     */
    public function isAccepted(): bool
    {
        return self::Accepted === $this;
    }

    /**
     * Whether the form is closed and the notice takes its place
     *
     * An expired submission is neither accepted nor closed: the form comes back for another try.
     *
     * @return boolean
     */
    public function isClosed(): bool
    {
        return \in_array($this, [self::Repeated, self::Refused, self::Banned], true);
    }
}
