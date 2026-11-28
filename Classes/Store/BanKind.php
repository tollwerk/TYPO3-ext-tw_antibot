<?php

/**
 * Kind of a ban: what it bans
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Store;

/**
 * Kind of a ban: what it bans
 *
 * The values are stored in the column "property" of a ban.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
enum BanKind: int
{
    /**
     * Address of a client, which a refused submission bans
     */
    case Address = 0;

    /**
     * Value of a field, such as an e-mail address, which an editor bans in every field that a form checks for it
     */
    case Value = 1;
}
