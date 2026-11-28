<?php

/**
 * Values of settings and options, checked and with the problems found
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

use Jkphl\Antibot\Ports\Validators\HmacValidator;

/**
 * Values of settings and options, checked and with the problems found
 *
 * An invalid value falls back to its default and leaves a problem, which the factory of the guards logs once per form:
 * a limit that silently became 0, or a time that the checks could not honour, refused every submission.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class OptionValues
{
    /**
     * Problems found, for the log
     *
     * @var list<string>
     */
    private array $problems = [];

    /**
     * Problems found
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * Note a problem
     *
     * @param string $problem Problem, such as which value is invalid and what applies instead
     *
     * @return void
     */
    public function problem(string $problem): void
    {
        $this->problems[] = $problem;
    }

    /**
     * Whole number of at least a minimum
     *
     * @param mixed   $value   Value; null for the default
     * @param integer $default Default
     * @param integer $minimum Smallest valid number
     * @param string  $name    Name of the option, for the problem
     *
     * @return integer
     */
    public function integer(mixed $value, int $default, int $minimum, string $name): int
    {
        if (null === $value) {
            return $default;
        }

        $integer = self::toInteger($value);
        if (null === $integer || $integer < $minimum) {
            $this->problems[] = \sprintf('%s is no whole number of %d or more, %d applies', $name, $minimum, $default);

            return $default;
        }

        return $integer;
    }

    /**
     * Level of a heading
     *
     * @param mixed  $value Value; null for the default 2
     * @param string $name  Name of the option, for the problems
     *
     * @return integer From 1 to 6
     */
    public function level(mixed $value, string $name): int
    {
        if (null === $value) {
            return 2;
        }

        $level = self::toInteger($value);
        if (null === $level || $level < 1 || $level > 6) {
            $this->problems[] = \sprintf('%s is no level of a heading from 1 to 6, 2 applies', $name);

            return 2;
        }

        return $level;
    }

    /**
     * Times of the checks, within the bounds of jkphl/antibot
     *
     * @param array{mixed, mixed, mixed}       $values   Minimum, minimum for a second attempt and maximum; null for
     *                                                   the defaults
     * @param array{integer, integer, integer} $defaults Defaults
     * @param string                           $name     Name of the options, for the problems
     *
     * @return array{integer, integer, integer} Minimum, minimum for a second attempt and maximum, in seconds
     */
    public function times(array $values, array $defaults, string $name): array
    {
        $minimum = $this->bounded(
            $this->integer($values[0], $defaults[0], 0, $name . '.minimum'),
            HmacValidator::MINIMUM_SUBMISSION,
            \PHP_INT_MAX,
            $name . '.minimum',
        );
        $followup = $this->bounded(
            $this->integer($values[1], $defaults[1], 0, $name . '.followup'),
            HmacValidator::MINIMUM_FOLLOWUP_SUBMISSION,
            \PHP_INT_MAX,
            $name . '.followup',
        );
        $maximum = $this->bounded(
            $this->integer($values[2], $defaults[2], 0, $name . '.maximum'),
            1,
            HmacValidator::MAXIMUM_SUBMISSION,
            $name . '.maximum',
        );
        if ($maximum < max($minimum, $followup)) {
            $maximum = max($minimum, $followup);
            $this->problems[] = \sprintf('%s.maximum is less than a minimum, %d applies', $name, $maximum);
        }

        return [$minimum, $followup, $maximum];
    }

    /**
     * Request methods a form is first loaded and then sent with, such as "GET-POST"
     *
     * @param mixed  $value   Value; null for the default
     * @param string $default Default, valid
     * @param string $name    Name of the option, for the problem
     *
     * @return string Methods in upper case and without spaces, or empty for any
     */
    public function methods(mixed $value, string $default, string $name): string
    {
        if (null === $value) {
            return $default;
        }

        $methods = \is_string($value) ? array_map(trim(...), explode('-', strtoupper($value))) : [];
        if ([''] === $methods) {
            return '';
        }

        $valid = [] !== $methods && \count($methods) <= 2
            && [] === array_diff($methods, [HmacValidator::METHOD_GET, HmacValidator::METHOD_POST]);
        if (!$valid) {
            $this->problems[] = \sprintf('%s names no methods such as GET-POST, %s applies', $name, $default);

            return $default;
        }

        return implode('-', $methods);
    }

    /**
     * Yes or no, also as TypoScript writes it, such as "1" or "0"
     *
     * @param mixed   $value   Value; null or empty for the default
     * @param boolean $default Default
     * @param string  $name    Name of the option, for the problem
     *
     * @return boolean
     */
    public function flag(mixed $value, bool $default, string $name): bool
    {
        if (null === $value || '' === $value) {
            return $default;
        }

        $flag = \is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null;
        if (null === $flag) {
            $this->problems[] = \sprintf('%s is neither yes nor no, %s applies', $name, $default ? 'yes' : 'no');

            return $default;
        }

        return $flag;
    }

    /**
     * Whole number of an integer, a string of digits or a float without fraction
     *
     * @param mixed $value Value
     *
     * @return integer|null Null if the value is none
     */
    public static function toInteger(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_float($value)) {
            return floor($value) === $value && abs($value) < \PHP_INT_MAX ? (int) $value : null;
        }

        return \is_string($value) && 1 === preg_match('/^-?\d{1,18}$/D', trim($value)) ? (int) trim($value) : null;
    }

    /**
     * Number within bounds
     *
     * @param integer $value   Number
     * @param integer $lowest  Lowest number
     * @param integer $highest Highest number
     * @param string  $name    Name of the option, for the problem
     *
     * @return integer
     */
    private function bounded(int $value, int $lowest, int $highest, string $name): int
    {
        $bounded = min($highest, max($lowest, $value));
        if ($bounded !== $value) {
            $this->problems[] = \PHP_INT_MAX === $highest
                ? \sprintf('%s is %d, but must be %d at least, %d applies', $name, $value, $lowest, $bounded)
                : \sprintf(
                    '%s is %d, but must lie between %d and %d, %d applies',
                    $name,
                    $value,
                    $lowest,
                    $highest,
                    $bounded
                );
        }

        return $bounded;
    }
}
