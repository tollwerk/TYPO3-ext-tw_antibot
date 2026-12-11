<?php

/**
 * The settings of a site hold for all of its forms, with the defaults where a site sets nothing
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Unit\Protection;

use PHPUnit\Framework\Attributes\Test;
use Tollwerk\TwAntibot\Protection\Settings;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The settings of a site hold for all of its forms, with the defaults where a site sets nothing
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class SettingsTest extends UnitTestCase
{
    /**
     * Without a site, the defaults hold: a month of ban, at least three seconds and at most an hour
     *
     * @return void
     */
    #[Test]
    public function withoutASiteTheDefaultsHold(): void
    {
        self::assertEquals(new Settings(), Settings::fromSite(null));
        self::assertSame(2592000, Settings::fromSite(null)->banPeriod);
        self::assertSame(3, Settings::fromSite(null)->minimum);
        self::assertSame([], Settings::fromSite(null)->problems);
    }

    /**
     * A site sets the folder, the ban, the times and the order of methods
     *
     * @return void
     */
    #[Test]
    public function aSiteSetsItsSettings(): void
    {
        $settings = Settings::fromSite($this->site([
            'twAntibot' => [
                'storage' => 7,
                'contact' => ' antibot@example.org ',
                'ban' => false,
                'banPeriod' => 0,
                'methods' => 'post',
                'duplicateLifetime' => 600,
                'refusedPage' => 12,
                'time' => ['minimum' => 4, 'maximum' => 900, 'followup' => 2],
            ],
            'twBase' => ['mail' => ['contact' => 'hello@example.org']],
        ]));

        self::assertSame(7, $settings->storage);
        self::assertSame('antibot@example.org', $settings->contact);
        self::assertFalse($settings->ban);
        self::assertSame(0, $settings->banPeriod, 'A period of 0 means a ban until somebody lifts it');
        self::assertSame('POST', $settings->methods);
        self::assertSame(600, $settings->duplicateLifetime);
        self::assertSame(12, $settings->refusedPage);
        self::assertSame([4, 2, 900], [$settings->minimum, $settings->followup, $settings->maximum]);
        self::assertSame([], $settings->problems);
    }

    /**
     * Invalid settings fall back to their defaults, times out of the bounds of jkphl/antibot to the bounds, and both
     * are named
     *
     * @return void
     */
    #[Test]
    public function invalidSettingsFallBackAndAreNamed(): void
    {
        $settings = Settings::fromSite($this->site([
            'twAntibot' => [
                'banPeriod' => -5,
                'methods' => 'GET - PUT',
                'duplicateLifetime' => 5,
                'time' => ['minimum' => 1, 'maximum' => 0, 'followup' => 0],
            ],
        ]));

        self::assertSame(2592000, $settings->banPeriod);
        self::assertSame('GET-POST', $settings->methods);
        self::assertSame(86400, $settings->duplicateLifetime);
        self::assertSame([3, 1, 3], [$settings->minimum, $settings->followup, $settings->maximum]);
        self::assertCount(7, $settings->problems);
    }

    /**
     * Without an address of its own, the notice offers the contact address for mails
     *
     * @return void
     */
    #[Test]
    public function theContactFallsBackToTheAddressForMails(): void
    {
        $site = $this->site([
            'twAntibot' => ['contact' => ''],
            'twBase' => ['mail' => ['contact' => 'hello@example.org']],
        ]);

        self::assertSame('hello@example.org', Settings::fromSite($site)->contact);
    }

    /**
     * Site with settings
     *
     * @param array<string, mixed> $settings Tree of settings
     *
     * @return Site
     */
    private function site(array $settings): Site
    {
        return new Site('main', 1, ['base' => 'http://localhost/'], SiteSettings::createFromSettingsTree($settings));
    }
}
