<?php

/**
 * Settings of tw_antibot for a site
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

use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Settings of tw_antibot for a site
 *
 * They come from the site set "tollwerk/tw-antibot" and hold for every protected form of the site; a form may override
 * the times, the order of methods and whether a refusal bans. Without a site, as in a test, the defaults hold.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class Settings
{
    /**
     * Constructor
     *
     * @param integer      $storage           Folder for the records of bans
     * @param string       $contact           Address offered to a client whose form is closed; none if empty
     * @param boolean      $ban               Whether a refused submission bans the client
     * @param integer      $banPeriod         Seconds a ban lasts; until someone lifts it if 0
     * @param integer      $minimum           Seconds before a form may come back
     * @param integer      $maximum           Seconds a form stays valid
     * @param integer      $followup          Seconds before a form may come back again
     * @param string       $methods           Order of request methods, such as "GET-POST"; any if empty
     * @param integer      $duplicateLifetime Seconds an accepted submission is remembered
     * @param integer      $refusedPage       Page a refused submission is sent to; none if 0
     * @param list<string> $problems          Invalid settings, replaced by their defaults
     */
    public function __construct(
        public int $storage = 0,
        public string $contact = '',
        public bool $ban = true,
        public int $banPeriod = 2592000,
        public int $minimum = 3,
        public int $maximum = 3600,
        public int $followup = 1,
        public string $methods = 'GET-POST',
        public int $duplicateLifetime = 86400,
        public int $refusedPage = 0,
        public array $problems = [],
    ) {}

    /**
     * Settings of a site
     *
     * An invalid setting falls back to its default and is named in the problems. The times lie within the bounds of
     * jkphl/antibot: 3 seconds at least before a form may come back, 1 second before it may come back again, and
     * 3600 seconds at most that it stays valid.
     *
     * @param Site|null $site Site; the defaults if null
     *
     * @return self
     */
    public static function fromSite(?Site $site): self
    {
        $values = $site?->getSettings()->getAllFlat() ?? [];
        $defaults = new self();
        $checked = new OptionValues();
        $contact = self::text($values['twAntibot.contact'] ?? null);
        [$minimum, $followup, $maximum] = $checked->times(
            [
                $values['twAntibot.time.minimum'] ?? null,
                $values['twAntibot.time.followup'] ?? null,
                $values['twAntibot.time.maximum'] ?? null,
            ],
            [$defaults->minimum, $defaults->followup, $defaults->maximum],
            'twAntibot.time',
        );

        return new self(
            storage: $checked->integer(
                $values['twAntibot.storage'] ?? null,
                $defaults->storage,
                0,
                'twAntibot.storage',
            ),
            contact: '' === $contact ? self::text($values['twBase.mail.contact'] ?? null) : $contact,
            ban: $checked->flag($values['twAntibot.ban'] ?? null, $defaults->ban, 'twAntibot.ban'),
            banPeriod: $checked->integer(
                $values['twAntibot.banPeriod'] ?? null,
                $defaults->banPeriod,
                0,
                'twAntibot.banPeriod',
            ),
            minimum: $minimum,
            maximum: $maximum,
            followup: $followup,
            methods: $checked->methods($values['twAntibot.methods'] ?? null, $defaults->methods, 'twAntibot.methods'),
            duplicateLifetime: $checked->integer(
                $values['twAntibot.duplicateLifetime'] ?? null,
                $defaults->duplicateLifetime,
                60,
                'twAntibot.duplicateLifetime',
            ),
            refusedPage: $checked->integer(
                $values['twAntibot.refusedPage'] ?? null,
                $defaults->refusedPage,
                0,
                'twAntibot.refusedPage',
            ),
            problems: $checked->problems(),
        );
    }

    /**
     * Trimmed text of a value
     *
     * @param mixed $value Value
     *
     * @return string Empty if the value is no scalar
     */
    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? trim((string) $value) : '';
    }
}
