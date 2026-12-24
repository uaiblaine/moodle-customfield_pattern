<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace customfield_pattern\local;

/**
 * Input mask parsing and application, as pure functions
 *
 * A mask is a string of tokens and literals: `9` is a digit, `A` an ASCII letter, `*` an ASCII
 * letter or digit (uppercased), and any other character is a literal copied into the value.
 * `|` separates alternative masks; the first alternative the input fits wins. There is no
 * escape, so `9`, `A`, `*` and `|` cannot be literals.
 *
 * A literal that is itself a letter or a digit (the 55 of `+55 (99) 99999-9999`) may be typed or
 * left out, and typed characters look the same either way, so the readings are tried in an order
 * ({@see self::apply()}), each over every alternative before the next one is tried: an alternative
 * that fits only by a looser reading must not win over one that fits as typed.
 *
 * The client-side twin is amd/src/mask.js: it applies the same tokens while the user types,
 * but leniently (it drops what does not fit), and the same readings to a pasted value, while
 * {@see self::apply()} is strict and is what the server stores and validates.
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mask {
    /** @var string Separator between alternative masks. */
    public const ALTERNATIVE_SEPARATOR = '|';

    /**
     * @var int Bytes of typed input {@see self::apply()} reads per character of the longest
     *          alternative: room for a space or a multi-byte blank between every character, and
     *          a bound on the per-character array a value is split into.
     */
    public const INPUT_BYTES_PER_MASK_CHARACTER = 4;

    /** @var int Reading: no letter or digit of the input is a literal, every one fills a token. */
    private const LITERALS_LEFT_OUT = 0;
    /** @var int Reading: a run of alphanumeric literals was typed when the input has the whole run there. */
    private const LITERALS_BY_RUN = 1;
    /** @var int Reading: an alphanumeric literal was typed when the input has that character there. */
    private const LITERALS_BY_CHARACTER = 2;

    /**
     * Split a mask setting into its alternatives
     *
     * Leading and trailing whitespace of each alternative is dropped: a space typed around `|`
     * is never meant as a literal. Empty alternatives are dropped too; {@see self::is_valid()}
     * is what rejects them in the configuration form.
     *
     * @param string $mask the mask setting, alternatives separated by `|`
     * @return array list of non-empty alternative masks (strings)
     */
    public static function split(string $mask): array {
        $alternatives = [];
        foreach (explode(self::ALTERNATIVE_SEPARATOR, $mask) as $alternative) {
            $alternative = trim($alternative);
            if ($alternative !== '') {
                $alternatives[] = $alternative;
            }
        }
        return $alternatives;
    }

    /**
     * Whether a mask setting is usable: every alternative is non-empty and has a token
     *
     * @param string $mask the mask setting, alternatives separated by `|`
     * @return bool
     */
    public static function is_valid(string $mask): bool {
        if (trim($mask) === '') {
            return false;
        }
        foreach (explode(self::ALTERNATIVE_SEPARATOR, $mask) as $alternative) {
            if (self::token_count(trim($alternative)) === 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a mask character is a token (a placeholder for typed input)
     *
     * @param string $char one character of a mask
     * @return bool
     */
    public static function is_token(string $char): bool {
        return $char === '9' || $char === 'A' || $char === '*';
    }

    /**
     * Number of tokens in one alternative mask
     *
     * @param string $alternative one alternative mask
     * @return int
     */
    public static function token_count(string $alternative): int {
        $count = 0;
        foreach (self::chars($alternative) as $char) {
            if (self::is_token($char)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Length, in characters, of the longest value any alternative produces
     *
     * @param array $alternatives list of alternative masks
     * @return int
     */
    public static function max_length(array $alternatives): int {
        $max = 0;
        foreach ($alternatives as $alternative) {
            $max = max($max, \core_text::strlen($alternative));
        }
        return $max;
    }

    /**
     * Largest number of tokens of any alternative, the length of the longest raw value
     *
     * @param array $alternatives list of alternative masks
     * @return int
     */
    public static function max_token_count(array $alternatives): int {
        $max = 0;
        foreach ($alternatives as $alternative) {
            $max = max($max, self::token_count($alternative));
        }
        return $max;
    }

    /**
     * Whether every token of every alternative is a digit, so a numeric keypad suffices
     *
     * @param array $alternatives list of alternative masks
     * @return bool
     */
    public static function is_numeric(array $alternatives): bool {
        if (!$alternatives) {
            return false;
        }
        foreach ($alternatives as $alternative) {
            foreach (self::chars($alternative) as $char) {
                if ($char === 'A' || $char === '*') {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Fit a typed value into the first alternative it matches
     *
     * The input may be typed with or without the literals. Whitespace and any non-alphanumeric
     * literal of any alternative are dropped before matching. Every other character must fill a
     * token of the right class or be an alphanumeric literal typed along, all tokens must be filled
     * and nothing may be left over. The readings, in order:
     *
     * 1. the value has the complete shape of an alternative, every literal in its place;
     * 2. the value is letters and digits only and they fill the tokens, no literal among them: what a
     *    raw value looks like, so a raw value is read back as it was stored;
     * 3. each run of alphanumeric literals was typed where the value has the whole run;
     * 4. no alphanumeric literal was typed;
     * 5. each alphanumeric literal was typed where the value has that character.
     *
     * The last two are guesses about characters that look like a literal, so the punctuation and the
     * spaces of the value must agree with them ({@see self::punctuation_fits()}). `+55 (11) 99123-45` has
     * the eleven digits of `+55 (99) 99999-9999`, but not as an area code 55: it is two digits short.
     * So is the third one from a run on that the value has in part (`+51 912 345 678`).
     *
     * Where the mask has no punctuation there is none to disagree, so a value that is the beginning of a
     * longer one, literals included, is never read as typed without them ({@see self::is_unfinished()}):
     * `55119912345` is two digits short of `5599999999999`, and `202` is the beginning of `2026/999`. Only a field
     * that stores the typed characters takes them, because there they may be stored values. A value that has some of
     * the literals and stops inside the next run of them (`REG202` in `REG-2026-999`) fits nowhere.
     *
     * A value longer, in bytes, than {@see self::INPUT_BYTES_PER_MASK_CHARACTER} times the
     * longest alternative fits nothing, before it is split: whitespace and literals are dropped
     * in any number, so without this bound a request of megabytes would be split into one string
     * per character only to be reduced to a few.
     *
     * @param string $value the typed value
     * @param array $alternatives list of alternative masks
     * @param bool $rawstorage whether the field stores the token characters only, so that letters and digits
     *      alone may be a value as it was stored
     * @return array|null null when no alternative fits, else ['masked' => the value with the
     *      literals, 'raw' => the token characters only]
     */
    public static function apply(string $value, array $alternatives, bool $rawstorage = false): ?array {
        if (strlen($value) > self::INPUT_BYTES_PER_MASK_CHARACTER * self::max_length($alternatives)) {
            return null;
        }

        $droppable = [];
        foreach ($alternatives as $alternative) {
            foreach (self::chars($alternative) as $char) {
                if (!self::is_token($char) && !self::is_alphanumeric($char)) {
                    $droppable[$char] = true;
                }
            }
        }

        $typed = self::chars($value);
        $chars = [];
        $gaps = [[]];
        foreach ($typed as $char) {
            if (self::is_alphanumeric($char)) {
                $chars[] = $char;
                $gaps[] = [];
            } else if (isset($droppable[$char]) || self::is_blank($char)) {
                $gaps[count($chars)][] = $char;
            } else {
                return null;
            }
        }

        foreach ($alternatives as $alternative) {
            if (self::has_shape($typed, $alternative)) {
                return self::apply_one($chars, $alternative, self::LITERALS_BY_CHARACTER);
            }
        }

        $readings = [self::LITERALS_BY_RUN, self::LITERALS_LEFT_OUT, self::LITERALS_BY_CHARACTER];
        if (count($chars) === count($typed)) {
            array_unshift($readings, self::LITERALS_LEFT_OUT);
            $gaps = $rawstorage ? [] : $gaps;
        }
        foreach ($readings as $reading) {
            $result = self::first_fit($chars, $alternatives, $reading, $gaps);
            if ($result !== null) {
                return $result;
            }
        }
        return null;
    }

    /**
     * Fit a value stored raw (the token characters only) into the first alternative it fills
     *
     * A value stored before the current configuration may still carry its literals, so one that is
     * not the characters of an alternative's tokens is read as typed input ({@see self::apply()}).
     * The two differ only when a raw value has the complete shape of another alternative, which
     * takes an alternative with alphanumeric literals and no other.
     *
     * @param string $stored the stored value
     * @param array $alternatives list of alternative masks
     * @return array|null see {@see self::apply()}
     */
    public static function apply_stored(string $stored, array $alternatives): ?array {
        if (preg_match('/^[0-9A-Za-z]+\z/', $stored) && strlen($stored) <= self::max_token_count($alternatives)) {
            $result = self::first_fit(self::chars($stored), $alternatives, self::LITERALS_LEFT_OUT);
            if ($result !== null) {
                return $result;
            }
        }
        return self::apply($stored, $alternatives);
    }

    /**
     * Fit pre-filtered input characters into the first alternative that takes them in one reading
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param array $alternatives list of alternative masks
     * @param int $reading one of the LITERALS_* constants
     * @param array $gaps see {@see self::apply_one()}
     * @return array|null see {@see self::apply()}
     */
    private static function first_fit(array $chars, array $alternatives, int $reading, array $gaps = []): ?array {
        foreach ($alternatives as $alternative) {
            $result = self::apply_one($chars, $alternative, $reading, $gaps);
            if ($result !== null) {
                return $result;
            }
        }
        return null;
    }

    /**
     * Whether a value has the complete shape of an alternative: its length, literals and token classes
     *
     * @param array $typed the characters of the value
     * @param string $alternative one alternative mask
     * @return bool
     */
    private static function has_shape(array $typed, string $alternative): bool {
        $maskchars = self::chars($alternative);
        if (count($maskchars) !== count($typed)) {
            return false;
        }
        foreach ($maskchars as $position => $maskchar) {
            $matches = self::is_token($maskchar)
                ? self::fits($maskchar, $typed[$position])
                : strcasecmp($maskchar, $typed[$position]) === 0;
            if (!$matches) {
                return false;
            }
        }
        return true;
    }

    /**
     * Fit pre-filtered input characters into one alternative
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param string $alternative one alternative mask
     * @param int $reading one of the LITERALS_* constants
     * @param array $gaps the other characters typed before each of them and after the last, a list per
     *      position; a reading that guesses is checked against them, and nothing is checked when the list is empty
     * @return array|null see {@see self::apply()}
     */
    private static function apply_one(array $chars, string $alternative, int $reading, array $gaps = []): ?array {
        if ($reading === self::LITERALS_LEFT_OUT && $gaps && self::is_unfinished($chars, $alternative, $gaps)) {
            return null;
        }

        $count = count($chars);
        $guessed = $reading !== self::LITERALS_BY_RUN;
        // The mask's punctuation since the last character taken, or since a literal read as left out: what
        // stands before such a literal goes with it.
        $punctuation = [];
        $blankfits = true;
        $position = 0;
        $literalsuntil = 0;
        $masked = '';
        $raw = '';
        $maskchars = self::chars($alternative);
        foreach ($maskchars as $index => $maskchar) {
            if (self::is_token($maskchar)) {
                if ($position >= $count || !self::fits($maskchar, $chars[$position])) {
                    return null;
                }
                if ($guessed && !self::punctuation_fits($gaps[$position] ?? [], $punctuation, $blankfits)) {
                    return null;
                }
                $punctuation = [];
                $blankfits = false;
                $char = $maskchar === '*' ? strtoupper($chars[$position]) : $chars[$position];
                $masked .= $char;
                $raw .= $char;
                $position++;
                continue;
            }

            $masked .= $maskchar;
            if (!self::is_alphanumeric($maskchar)) {
                $punctuation[] = $maskchar;
                $blankfits = true;
                continue;
            }
            $blankfits = true;
            if ($reading === self::LITERALS_BY_CHARACTER) {
                if ($position < $count && strcasecmp($chars[$position], $maskchar) === 0) {
                    if (!self::punctuation_fits($gaps[$position] ?? [], $punctuation, true)) {
                        return null;
                    }
                    $position++;
                    $blankfits = false;
                }
            } else if ($reading === self::LITERALS_BY_RUN && $index >= $literalsuntil) {
                $run = self::literal_run($maskchars, $index);
                $literalsuntil = $index + strlen($run);
                if (strcasecmp(implode('', array_slice($chars, $position, strlen($run))), $run) === 0) {
                    $position += strlen($run);
                } else if (strcasecmp($chars[$position] ?? '', $maskchar) === 0) {
                    if (self::ends_in_run($chars, $position, $run, $gaps, $punctuation)) {
                        return null;
                    }
                    // The run typed in part, or another value that begins as it does: from here on it is a guess.
                    $guessed = true;
                }
            }
            $punctuation = [];
        }
        if ($position !== $count || ($guessed && !self::punctuation_fits($gaps[$count] ?? [], $punctuation, true))) {
            return null;
        }
        return ['masked' => $masked, 'raw' => $raw];
    }

    /**
     * Whether a value is the beginning of a longer one, with the literals of the mask in their places
     *
     * It is when its letters and digits are the mask's first ones, an alphanumeric literal among them, and
     * are separated where the mask separates them. What the mask has before the first one may be missing.
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param string $alternative one alternative mask
     * @param array $gaps see {@see self::apply_one()}
     * @return bool
     */
    private static function is_unfinished(array $chars, string $alternative, array $gaps): bool {
        $position = 0;
        $literals = 0;
        $punctuation = [];
        foreach (self::chars($alternative) as $maskchar) {
            if ($position === count($chars)) {
                break;
            }
            $token = self::is_token($maskchar);
            if (!$token && !self::is_alphanumeric($maskchar)) {
                $punctuation[] = $maskchar;
                continue;
            }
            $matches = $token
                ? self::fits($maskchar, $chars[$position])
                : strcasecmp($maskchar, $chars[$position]) === 0;
            $separated = $position === 0 || ($punctuation === []) === ($gaps[$position] === []);
            if (!$matches || !$separated || !self::punctuation_fits($gaps[$position], $punctuation, true)) {
                return false;
            }
            $literals += $token ? 0 : 1;
            $punctuation = [];
            $position++;
        }
        return $literals > 0;
    }

    /**
     * Whether a value stops inside a run of alphanumeric literals: from a position on it is the first ones
     *
     * They have to be together, and not separated from what is before them where the mask has nothing.
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param int $position position in them where the run would begin
     * @param string $run the literals
     * @param array $gaps see {@see self::apply_one()}
     * @param array $punctuation the mask's non-alphanumeric literals right before the run
     * @return bool
     */
    private static function ends_in_run(array $chars, int $position, string $run, array $gaps, array $punctuation): bool {
        $rest = implode('', array_slice($chars, $position));
        $between = array_slice($gaps, $position + 1, strlen($rest) - 1);
        return strncasecmp($run, $rest, strlen($rest)) === 0 && array_merge(...$between) === []
            && self::punctuation_fits($gaps[$position] ?? [], $punctuation, $position === 0 || $punctuation !== []);
    }

    /**
     * Whether what was typed between two letters or digits is what the mask has there, or part of it
     *
     * @param array $typed the characters typed there, neither letters nor digits
     * @param array $punctuation the mask's non-alphanumeric literals there, in order
     * @param bool $blankfits whether a blank may stand there: the mask has a literal, or it is an end of the value
     * @return bool
     */
    private static function punctuation_fits(array $typed, array $punctuation, bool $blankfits): bool {
        foreach ($typed as $char) {
            if (self::is_blank($char)) {
                if (!$blankfits) {
                    return false;
                }
                continue;
            }
            $found = array_search($char, $punctuation, true);
            if ($found === false) {
                return false;
            }
            $punctuation = array_slice($punctuation, $found + 1);
        }
        return true;
    }

    /**
     * The consecutive alphanumeric literals of a mask from one position on
     *
     * @param array $maskchars the characters of an alternative mask
     * @param int $index position of the first one
     * @return string
     */
    private static function literal_run(array $maskchars, int $index): string {
        $run = '';
        while (isset($maskchars[$index]) && !self::is_token($maskchars[$index]) && self::is_alphanumeric($maskchars[$index])) {
            $run .= $maskchars[$index];
            $index++;
        }
        return $run;
    }

    /**
     * Whether a typed character fits a token
     *
     * @param string $token one of `9`, `A`, `*`
     * @param string $char one typed character
     * @return bool
     */
    private static function fits(string $token, string $char): bool {
        switch ($token) {
            case '9':
                return (bool) preg_match('/^[0-9]$/', $char);
            case 'A':
                return (bool) preg_match('/^[A-Za-z]$/', $char);
            default:
                return self::is_alphanumeric($char);
        }
    }

    /**
     * Whether a character is an ASCII letter or digit, the only characters a token takes
     *
     * @param string $char one character
     * @return bool
     */
    private static function is_alphanumeric(string $char): bool {
        return (bool) preg_match('/^[0-9A-Za-z]$/', $char);
    }

    /**
     * Whether a character is whitespace
     *
     * @param string $char one character
     * @return bool
     */
    private static function is_blank(string $char): bool {
        return (bool) preg_match('/^\s$/u', $char);
    }

    /**
     * Split a UTF-8 string into characters
     *
     * @param string $value
     * @return array list of one-character strings
     */
    private static function chars(string $value): array {
        if ($value === '') {
            return [];
        }
        return mb_str_split($value, 1, 'UTF-8');
    }
}
