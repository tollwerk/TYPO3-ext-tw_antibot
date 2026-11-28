<?php

/**
 * Frontend user with a session of its own, as a visitor brings it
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

use TYPO3\CMS\Core\Exception;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Frontend user with a session of its own, as a visitor brings it
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class SessionUser extends FrontendUserAuthentication
{
    /**
     * Constructor
     *
     * @param UserSession $session Session of the visitor
     *
     * @throws Exception If the user has no type of login, which a frontend user has
     */
    public function __construct(UserSession $session)
    {
        parent::__construct();
        $this->userSession = $session;
    }
}
