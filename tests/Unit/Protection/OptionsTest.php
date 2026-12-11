<?php

/**
 * A form asks for checks with an array, on top of the settings of its site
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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tollwerk\TwAntibot\Exception\InvalidOptionException;
use Tollwerk\TwAntibot\Protection\Options;
use Tollwerk\TwAntibot\Protection\Settings;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A form asks for checks with an array, on top of the settings of its site
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class OptionsTest extends UnitTestCase
{
    /**
     * A form that just asks for protection gets honeypots and the settings of its site, and no check of content
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function aFormWithoutOptionsGetsHoneypotsAndTheSettings(): void
    {
        $settings = new Settings(
            ban: false,
            minimum: 5,
            maximum: 600,
            followup: 2,
            methods: 'POST',
            duplicateLifetime: 120,
        );
        $options = Options::fromArray([], $settings);

        self::assertSame(Options::HONEYPOTS, $options->honeypots);
        self::assertSame([], $options->plausibility);
        self::assertSame([], $options->links);
        self::assertSame([], $options->duplicates);
        self::assertSame([], $options->stopwords);
        self::assertFalse($options->ban);
        self::assertSame(5, $options->minimum);
        self::assertSame(600, $options->maximum);
        self::assertSame(2, $options->followup);
        self::assertSame('POST', $options->methods);
        self::assertSame(120, $options->duplicateLifetime);
        self::assertTrue($options->timing);
        self::assertTrue($options->session);
        self::assertSame([], $options->problems);
    }

    /**
     * The checks of content take the field names of the form
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function aFormAsksForChecksOfContent(): void
    {
        $options = Options::fromArray([
            'honeypots' => ['website' => 'url'],
            'plausibility' => ['message' => ['minWords' => '5', 'maxLength' => 5000], 'name' => []],
            'links' => ['parameters' => ['message', ' ', 'subject'], 'maximum' => 0],
            'repeatedLinks' => ['parameters' => ['name', 'message']],
            'equality' => ['parameters' => 'name', 'tolerance' => 2],
            'parameterSet' => [
                'expected' => ['name', 'address[city]'],
                'tolerateUnexpected' => '1',
                'requireComplete' => true,
            ],
            'duplicates' => ['parameters' => ['message'], 'lifetime' => 600],
            'stopwords' => ['parameters' => ['name', 'message']],
            'bannedValues' => ['parameters' => ['email']],
            'methods' => ' get - post ',
            'times' => ['minimum' => '5', 'maximum' => 60, 'followup' => 2],
            'ban' => '0',
            'level' => '3',
        ], new Settings());

        self::assertSame(['website' => 'url'], $options->honeypots);
        self::assertSame(['message' => ['minWords' => 5, 'maxLength' => 5000]], $options->plausibility);
        self::assertSame(['message' => 0, 'subject' => 0], $options->links, 'A maximum of 0 means no links');
        self::assertSame(['name', 'message'], $options->repeatedLinks);
        self::assertSame(['name'], $options->equality);
        self::assertSame(2, $options->equalityTolerance);
        self::assertSame(['name', 'address[city]'], $options->expected);
        self::assertTrue($options->tolerateUnexpected);
        self::assertTrue($options->requireComplete);
        self::assertSame(['message'], $options->duplicates);
        self::assertSame(600, $options->duplicateLifetime);
        self::assertSame(['name', 'message'], $options->stopwords);
        self::assertSame(['email'], $options->bannedValues);
        self::assertSame(3, $options->level);
        self::assertSame('GET-POST', $options->methods);
        self::assertSame([5, 2, 60], [$options->minimum, $options->followup, $options->maximum]);
        self::assertFalse($options->ban);
        self::assertSame([], $options->problems);
    }

    /**
     * A field may have a maximum of links of its own; one without, or with an invalid one, gets that of the check
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function aFieldMayHaveItsOwnMaximumOfLinks(): void
    {
        $options = Options::fromArray([
            'links' => [
                'parameters' => ['name' => 0, 'subject' => '1', 'website' => 'many', 'message', 'note' => null],
                'maximum' => 2,
            ],
        ], new Settings());

        self::assertSame(
            ['name' => 0, 'subject' => 1, 'website' => 2, 'message' => 2, 'note' => 2],
            $options->links,
        );
        self::assertCount(1, $options->problems);
        self::assertStringContainsString('links.parameters.website', $options->problems[0]);
        self::assertTrue($options->checksContent());
        self::assertTrue(new Options(repeatedLinks: ['name'])->checksContent());
        self::assertSame(
            ['message' => 1],
            Options::fromArray(['links' => ['parameters' => 'message']], new Settings())->links,
        );
    }

    /**
     * Invalid values fall back to their defaults and are named, instead of becoming 0 or being changed without a word
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function invalidValuesFallBackAndAreNamed(): void
    {
        $options = Options::fromArray([
            'honeypots' => ['website' => 'url', 'empty' => ''],
            'plausibility' => ['message' => ['minWords' => 5, 'maxLength' => null], 'name' => ['minLength' => 'k']],
            'links' => ['parameters' => ['message'], 'maximum' => -1],
            'equality' => ['parameters' => ['name'], 'tolerance' => 'many'],
            'duplicates' => ['parameters' => ['message'], 'lifetime' => 10],
            'methods' => 'GET,POST',
            'times' => ['minimum' => 0, 'maximum' => 7200, 'followup' => 3.5],
            'ban' => 'perhaps',
            'level' => 7,
        ], new Settings());

        self::assertSame(['website' => 'url'], $options->honeypots);
        self::assertSame(['message' => ['minWords' => 5]], $options->plausibility, 'An empty limit refuses nothing');
        self::assertSame(['message' => 1], $options->links);
        self::assertSame(1, $options->equalityTolerance);
        self::assertSame(86400, $options->duplicateLifetime);
        self::assertSame('GET-POST', $options->methods);
        self::assertSame([3, 1, 3600], [$options->minimum, $options->followup, $options->maximum]);
        self::assertTrue($options->ban);
        self::assertSame(2, $options->level);
        self::assertCount(12, $options->problems);
        self::assertStringContainsString('times.maximum is 7200', implode("\n", $options->problems));
    }

    /**
     * An unknown option, an unknown rule and a check in another shape throw: a typo would switch the check off
     *
     * @param array<string, mixed> $options Options of the form
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    #[DataProvider('misspelt')]
    public function misspeltOptionsThrow(array $options): void
    {
        $this->expectException(InvalidOptionException::class);
        Options::fromArray($options, new Settings());
    }

    /**
     * Options with a typo or in another shape
     *
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function misspelt(): iterable
    {
        yield 'unknown option' => [['stopword' => ['parameters' => ['message']]]];
        yield 'unknown check without a ban' => [['withoutBan' => ['honeypots']]];
        yield 'unknown rule' => [['plausibility' => ['message' => ['minword' => 5]]]];
        yield 'rules without a field' => [['plausibility' => ['minWords' => 5]]];
        yield 'unknown key of a check' => [['links' => ['parameters' => ['message'], 'max' => 1]]];
        yield 'maximum of repeated links' => [['repeatedLinks' => ['parameters' => ['message'], 'maximum' => 1]]];
        yield 'list instead of a map' => [['links' => ['message']]];
        yield 'name instead of a map' => [['stopwords' => 'message']];
        yield 'list of duplicates' => [['duplicates' => ['subject']]];
        yield 'unknown time' => [['times' => ['minimum' => 5, 'maximun' => 60]]];
    }

    /**
     * A form may do without the check of times and without the session in the names of its fields, also as TypoScript
     * writes it
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function aFormMayLeaveOutTimesAndSession(): void
    {
        foreach ([false, 0, '0', 'false'] as $off) {
            $options = Options::fromArray(['times' => $off, 'session' => $off], new Settings());
            self::assertFalse($options->timing);
            self::assertFalse($options->session);
        }

        foreach ([true, '1', ''] as $on) {
            $options = Options::fromArray(['times' => $on, 'session' => $on], new Settings());
            self::assertTrue($options->timing);
            self::assertTrue($options->session);
        }

        self::assertTrue(Options::fromArray(['times' => ['minimum' => 5]], new Settings())->timing);
    }

    /**
     * A form may do without honeypots
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown
     */
    #[Test]
    public function aFormMayDoWithoutHoneypots(): void
    {
        self::assertSame([], Options::fromArray(['honeypots' => []], new Settings())->honeypots);
        self::assertSame([], Options::fromArray(['honeypots' => false], new Settings())->honeypots);
        self::assertSame([], Options::fromArray(['honeypots' => '0'], new Settings())->honeypots);
    }
}
