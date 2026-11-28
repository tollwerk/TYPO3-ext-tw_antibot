<?php

/**
 * Secret that the protective fields are signed with: the encryption key of TYPO3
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

use SensitiveParameter;
use Tollwerk\TwAntibot\Exception\MissingSecretException;

/**
 * Secret that the protective fields are signed with: the encryption key of TYPO3
 *
 * The container creates it with fromConfiguration() when a guard is first needed, not when it is compiled: the key
 * stays out of its cache. An empty key throws; TYPO3 itself would sign with it without a word.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class Secret
{
    /**
     * Constructor
     *
     * @param string $key Key, not empty
     *
     * @throws MissingSecretException If the key is empty
     */
    public function __construct(#[SensitiveParameter] public string $key)
    {
        if ('' === trim($key)) {
            throw new MissingSecretException(
                'TYPO3 has no encryption key in $GLOBALS[\'TYPO3_CONF_VARS\'][\'SYS\'][\'encryptionKey\']: '
                    . 'without it, anybody could compute the protective fields',
                1795881300,
            );
        }
    }

    /**
     * Secret from the configuration of TYPO3
     *
     * @return self
     *
     * @throws MissingSecretException If TYPO3 has no encryption key
     */
    public static function fromConfiguration(): self
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $system = \is_array($configuration) ? $configuration['SYS'] ?? null : null;
        $key = \is_array($system) ? $system['encryptionKey'] ?? null : null;

        return new self(\is_string($key) ? $key : '');
    }
}
