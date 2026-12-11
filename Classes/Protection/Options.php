<?php

/**
 * Checks a form asks for, on top of the settings of the site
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

use Tollwerk\TwAntibot\Exception\InvalidOptionException;

/**
 * Checks a form asks for, on top of the settings of the site
 *
 * Every check that judges content is off until a form asks for it: a heuristic nobody chose is a heuristic nobody
 * can answer for. Field names are the names within the form, such as "message"; the guard adds the scope the form
 * submits under. The keys of the array are those of the rendering option "antibot" of EXT:form:
 *
 * - honeypots: fields no browser fills in, as name => type
 * - plausibility: word and character counts per field: minWords, maxWords, minLength, maxLength
 * - links: {parameters: fields, or field => number of links, maximum: number of links of the fields without one}
 * - repeatedLinks: {parameters: fields that must not carry the same link}
 * - equality: {parameters: fields, tolerance: number of equal values}
 * - parameterSet: {expected: field names, tolerateUnexpected: bool, requireComplete: bool}
 * - duplicates: {parameters: fields, lifetime: seconds}
 * - stopwords: {parameters: fields}
 * - bannedValues: {parameters: fields}, whose values are checked against the bans of values
 * - methods: order of request methods, such as "GET-POST"
 * - times: {minimum, maximum, followup} in seconds
 * - ban: whether a refused submission bans the client
 * - withoutBan: checks of content that refuse without a ban, of those in WITHOUT_BAN and "stopwords"
 * - session: whether the names of the fields depend on the session
 * - secrets: fields whose values the record of a ban leaves out, such as passwords
 * - level: level of the heading of the notice, from 1 to 6
 *
 * An unknown key, or a check in a shape other than the one above, throws: a misspelt check would otherwise be off
 * without a word. An invalid value, such as a limit that is no whole number, falls back to its default and is named in
 * the problems, which the factory of the guards logs.
 *
 * @phpstan-type Plausibility array<string, array<string, integer>>
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final readonly class Options
{
    /**
     * Honeypots of a form that just asks for protection
     *
     * @var array<string, string>
     */
    public const array HONEYPOTS = ['email' => 'email', 'homepage' => 'url'];

    /**
     * Checks of content that refuse without a ban unless a form says otherwise, as a person may fail them as well
     *
     * @var list<string>
     */
    public const array WITHOUT_BAN = ['plausibility', 'links', 'repeatedLinks', 'equality'];

    /**
     * Rules of plausibility a rule may have
     *
     * @var list<string>
     */
    private const array PLAUSIBILITY = ['minWords', 'maxWords', 'minLength', 'maxLength'];

    /**
     * Keys of the options, and of the checks that take a map those of the map
     *
     * @var array<string, list<string>>
     */
    private const array KEYS = [
        'honeypots' => [],
        'plausibility' => [],
        'links' => ['parameters', 'maximum'],
        'repeatedLinks' => ['parameters'],
        'equality' => ['parameters', 'tolerance'],
        'parameterSet' => ['expected', 'tolerateUnexpected', 'requireComplete'],
        'duplicates' => ['parameters', 'lifetime'],
        'stopwords' => ['parameters'],
        'bannedValues' => ['parameters'],
        'methods' => [],
        'times' => ['minimum', 'maximum', 'followup'],
        'ban' => [],
        'withoutBan' => [],
        'session' => [],
        'secrets' => [],
        'level' => [],
    ];

    /**
     * Checks that take a map
     *
     * @var list<string>
     */
    private const array MAPS = [
        'links',
        'repeatedLinks',
        'equality',
        'parameterSet',
        'duplicates',
        'stopwords',
        'bannedValues',
    ];

    /**
     * Constructor
     *
     * @param array<string, string>  $honeypots          Honeypots, as name => type
     * @param Plausibility           $plausibility       Word and character counts per field
     * @param array<string, integer> $links              Number of links a field may carry, by field
     * @param list<string>           $repeatedLinks      Fields that must not carry the same link
     * @param list<string>           $equality           Fields that must not carry the same value
     * @param integer                $equalityTolerance  Number of fields that may carry the same value
     * @param list<string>           $expected           Field names a submission carries; none if empty
     * @param boolean                $tolerateUnexpected Whether a submission may carry further fields
     * @param boolean                $requireComplete    Whether a submission must carry all expected fields
     * @param list<string>           $duplicates         Fields whose content must not repeat an earlier submission
     * @param integer                $duplicateLifetime  Seconds an accepted submission is remembered
     * @param list<string>           $stopwords          Fields that must not carry a stopword
     * @param list<string>           $bannedValues       Fields that must not carry a banned value
     * @param string                 $methods            Order of request methods, such as "GET-POST"; any if empty
     * @param integer                $minimum            Seconds before a form may come back
     * @param integer                $maximum            Seconds a form stays valid
     * @param integer                $followup           Seconds before a form may come back again
     * @param boolean                $ban                Whether a refused submission bans the client
     * @param list<string>           $withoutBan         Checks of content that refuse without a ban
     * @param boolean                $timing             Whether the times are checked
     * @param boolean                $session            Whether the names of the fields depend on the session
     * @param list<string>           $secrets            Fields whose values the record of a ban leaves out
     * @param integer                $level              Level of the heading of the notice, from 1 to 6
     * @param list<string>           $problems           Invalid options and settings, replaced by their defaults
     */
    public function __construct(
        public array $honeypots = self::HONEYPOTS,
        public array $plausibility = [],
        public array $links = [],
        public array $repeatedLinks = [],
        public array $equality = [],
        public int $equalityTolerance = 1,
        public array $expected = [],
        public bool $tolerateUnexpected = false,
        public bool $requireComplete = false,
        public array $duplicates = [],
        public int $duplicateLifetime = 86400,
        public array $stopwords = [],
        public array $bannedValues = [],
        public string $methods = 'GET-POST',
        public int $minimum = 3,
        public int $maximum = 3600,
        public int $followup = 1,
        public bool $ban = true,
        public array $withoutBan = self::WITHOUT_BAN,
        public bool $timing = true,
        public bool $session = true,
        public array $secrets = [],
        public int $level = 2,
        public array $problems = [],
    ) {}

    /**
     * Whether the form asks for a check of its content
     *
     * @return boolean
     */
    public function checksContent(): bool
    {
        return [] !== [
            ...$this->plausibility,
            ...$this->links,
            ...$this->repeatedLinks,
            ...$this->equality,
            ...$this->expected,
            ...$this->duplicates,
            ...$this->stopwords,
            ...$this->bannedValues,
        ];
    }

    /**
     * Options from the rendering option of a form, on top of the settings of a site
     *
     * @param array<array-key, mixed> $options  Options of the form
     * @param Settings                $settings Settings of the site
     *
     * @return self
     *
     * @throws InvalidOptionException If an option is unknown or in a shape that cannot be read
     */
    public static function fromArray(array $options, Settings $settings): self
    {
        self::assertShape($options);
        $checked = new OptionValues();
        $equality = self::map($options['equality'] ?? null);
        $set = self::map($options['parameterSet'] ?? null);
        $duplicates = self::map($options['duplicates'] ?? null);
        $timing = !\is_array($options['times'] ?? null)
            ? $checked->flag($options['times'] ?? null, true, 'times')
            : true;
        $times = self::map($options['times'] ?? null);
        [$minimum, $followup, $maximum] = $checked->times(
            [$times['minimum'] ?? null, $times['followup'] ?? null, $times['maximum'] ?? null],
            [$settings->minimum, $settings->followup, $settings->maximum],
            'times',
        );

        return new self(
            honeypots: self::honeypots($options['honeypots'] ?? null, $checked),
            plausibility: self::plausibility($options['plausibility'] ?? null, $checked),
            links: self::links(self::map($options['links'] ?? null), $checked),
            repeatedLinks: self::names(self::map($options['repeatedLinks'] ?? null)['parameters'] ?? null),
            equality: self::names($equality['parameters'] ?? null),
            equalityTolerance: $checked->integer($equality['tolerance'] ?? null, 1, 1, 'equality.tolerance'),
            expected: self::names($set['expected'] ?? null),
            tolerateUnexpected: $checked->flag(
                $set['tolerateUnexpected'] ?? null,
                false,
                'parameterSet.tolerateUnexpected',
            ),
            requireComplete: $checked->flag($set['requireComplete'] ?? null, false, 'parameterSet.requireComplete'),
            duplicates: self::names($duplicates['parameters'] ?? null),
            duplicateLifetime: $checked->integer(
                $duplicates['lifetime'] ?? null,
                $settings->duplicateLifetime,
                60,
                'duplicates.lifetime',
            ),
            stopwords: self::names(self::map($options['stopwords'] ?? null)['parameters'] ?? null),
            bannedValues: self::names(self::map($options['bannedValues'] ?? null)['parameters'] ?? null),
            methods: $checked->methods($options['methods'] ?? null, $settings->methods, 'methods'),
            minimum: $minimum,
            maximum: $maximum,
            followup: $followup,
            ban: $checked->flag($options['ban'] ?? null, $settings->ban, 'ban'),
            withoutBan: self::withoutBan($options['withoutBan'] ?? null),
            timing: $timing,
            session: $checked->flag($options['session'] ?? null, true, 'session'),
            secrets: self::names($options['secrets'] ?? null),
            level: $checked->level($options['level'] ?? null, 'level'),
            problems: [...$settings->problems, ...$checked->problems()],
        );
    }

    /**
     * Assert that the options are known and the checks in their shape
     *
     * @param array<array-key, mixed> $options Options of the form
     *
     * @return void
     *
     * @throws InvalidOptionException If an option is unknown or in a shape that cannot be read
     */
    private static function assertShape(array $options): void
    {
        foreach ($options as $key => $value) {
            $keys = self::KEYS[$key] ?? null;
            if (null === $keys) {
                throw new InvalidOptionException(
                    \sprintf('The option "%s" is unknown; known are %s', $key, implode(', ', array_keys(self::KEYS))),
                    1795880881,
                );
            }

            if (!\in_array($key, self::MAPS, true) && !\is_array($value)) {
                continue;
            }

            self::assertMap((string) $key, $value, $keys);
        }
    }

    /**
     * Assert that an option is a map with known keys
     *
     * @param string       $key   Option
     * @param mixed        $value Value
     * @param list<string> $keys  Keys the map may have; any if empty
     *
     * @return void
     *
     * @throws InvalidOptionException If the option is no map, or has an unknown key
     */
    private static function assertMap(string $key, mixed $value, array $keys): void
    {
        $list = \is_array($value) && [] !== $value && array_is_list($value);
        if (!\is_array($value) || ($list && !\in_array($key, ['secrets', 'withoutBan'], true))) {
            throw new InvalidOptionException(\sprintf('The option "%s" takes a map of names', $key), 1795880882);
        }

        $unknown = [] === $keys ? [] : array_diff(array_map(strval(...), array_keys($value)), $keys);
        if ([] !== $unknown) {
            throw new InvalidOptionException(\sprintf(
                'The option "%s" knows no "%s"; it knows %s',
                $key,
                implode('", "', $unknown),
                implode(', ', $keys),
            ), 1795880883);
        }
    }

    /**
     * Value as an array
     *
     * @param mixed $value Value
     *
     * @return array<array-key, mixed> Empty if the value is no array
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * Honeypots as name => type
     *
     * @param mixed        $value   Value; the default honeypots if null, none if false
     * @param OptionValues $checked Problems found
     *
     * @return array<string, string>
     */
    private static function honeypots(mixed $value, OptionValues $checked): array
    {
        if (!\is_array($value)) {
            return $checked->flag($value, true, 'honeypots') ? self::HONEYPOTS : [];
        }

        $honeypots = [];
        foreach ($value as $name => $type) {
            if (!\is_string($type) || '' === trim($type)) {
                $checked->problem(\sprintf('honeypots.%s has no type such as "email", it is left out', $name));

                continue;
            }

            $honeypots[(string) $name] = trim($type);
        }

        return $honeypots;
    }

    /**
     * Names of fields
     *
     * @param mixed $value One name or a list of them
     *
     * @return list<string> Trimmed, without empty ones
     */
    private static function names(mixed $value): array
    {
        $names = \is_string($value) ? [$value] : self::map($value);

        return array_values(array_filter(
            array_map(static fn(mixed $name): string => \is_scalar($name) ? trim((string) $name) : '', $names),
            static fn(string $name): bool => '' !== $name,
        ));
    }

    /**
     * Checks of content that refuse without a ban
     *
     * @param mixed $value One check or a list of them; the default if null, none if empty
     *
     * @return list<string>
     *
     * @throws InvalidOptionException If a check is unknown
     */
    private static function withoutBan(mixed $value): array
    {
        if (null === $value) {
            return self::WITHOUT_BAN;
        }

        $checks = self::names($value);
        $known = [...self::WITHOUT_BAN, 'stopwords'];
        $unknown = array_diff($checks, $known);
        if ([] !== $unknown) {
            throw new InvalidOptionException(\sprintf(
                'The option "withoutBan" knows no "%s"; it knows %s',
                implode('", "', $unknown),
                implode(', ', $known),
            ), 1796977956);
        }

        return $checks;
    }

    /**
     * Number of links per field
     *
     * The fields come as a list, whose fields share the maximum of the check, or with a maximum of their own, such as
     * {name: 0, message: 1}: a link has no business in a name, but may have one in a message.
     *
     * @param array<array-key, mixed> $links   Fields under "parameters", and the maximum of those without their own
     * @param OptionValues            $checked Problems found
     *
     * @return array<string, integer>
     */
    private static function links(array $links, OptionValues $checked): array
    {
        $maximum = $checked->integer($links['maximum'] ?? null, 1, 0, 'links.maximum');
        $parameters = $links['parameters'] ?? null;
        $limits = [];
        foreach (\is_array($parameters) ? $parameters : [$parameters] as $field => $limit) {
            if (\is_string($field)) {
                $limits[$field] = $checked->integer($limit, $maximum, 0, 'links.parameters.' . $field);

                continue;
            }

            foreach (self::names([$limit]) as $name) {
                $limits[$name] = $maximum;
            }
        }

        return $limits;
    }

    /**
     * Word and character counts per field
     *
     * @param mixed        $value   Value, as field => rule => limit
     * @param OptionValues $checked Problems found
     *
     * @return Plausibility
     *
     * @throws InvalidOptionException If a field has no map of rules, or a rule is unknown
     */
    private static function plausibility(mixed $value, OptionValues $checked): array
    {
        $plausibility = [];
        foreach (self::map($value) as $field => $rules) {
            if (!\is_array($rules) || array_is_list($rules) && [] !== $rules) {
                throw new InvalidOptionException(
                    \sprintf('The field "%s" of "plausibility" takes a map of rules', $field),
                    1795880884,
                );
            }

            $limits = self::limits((string) $field, $rules, $checked);
            if ([] === $limits) {
                continue;
            }

            $plausibility[(string) $field] = $limits;
        }

        return $plausibility;
    }

    /**
     * Limits of the plausibility of a field
     *
     * @param string                  $field   Field
     * @param array<array-key, mixed> $rules   Rules, as rule => limit
     * @param OptionValues            $checked Problems found
     *
     * @return array<string, integer> Limits that are whole numbers of 0 or more, without a minimum above its maximum
     *
     * @throws InvalidOptionException If a rule is unknown
     */
    private static function limits(string $field, array $rules, OptionValues $checked): array
    {
        $limits = [];
        foreach ($rules as $rule => $limit) {
            if (!\in_array($rule, self::PLAUSIBILITY, true)) {
                throw new InvalidOptionException(\sprintf(
                    'The rule "%s" of "plausibility" is unknown; known are %s',
                    $rule,
                    implode(', ', self::PLAUSIBILITY),
                ), 1795880885);
            }

            $integer = OptionValues::toInteger($limit);
            if (null === $integer || $integer < 0) {
                $checked->problem(\sprintf(
                    'plausibility.%s.%s is no whole number of 0 or more, it is left out',
                    $field,
                    $rule,
                ));

                continue;
            }

            $limits[$rule] = $integer;
        }

        foreach ([['minWords', 'maxWords'], ['minLength', 'maxLength']] as [$min, $max]) {
            if (!isset($limits[$min], $limits[$max]) || $limits[$min] <= $limits[$max]) {
                continue;
            }

            $checked->problem(\sprintf('plausibility.%s.%s exceeds %s, both are left out', $field, $min, $max));
            unset($limits[$min], $limits[$max]);
        }

        return $limits;
    }
}
