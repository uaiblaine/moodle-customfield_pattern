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
 * left out, and typed characters look the same either way. A value that can be read in both ways is
 * refused, unless one reading takes it as it was typed ({@see self::apply()}).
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
     * Whitespace and any non-alphanumeric literal of any alternative are dropped before matching. Every other
     * character must fill a token of the right class or belong to a run of alphanumeric literals, all tokens
     * must be filled and nothing may be left over.
     *
     * A run of alphanumeric literals may be typed, with nothing in between, or left out, whole. With every run
     * typed, or none in the mask, the punctuation is free, unless it says that the value is one of an alternative
     * with characters missing (`(5) 95523-4555` in `(99) 9999-9999|(99) 99999-9999`). With a run left out, digits
     * that are missing elsewhere may have been made up for by the literals (`95/26` in `9999/26` has as many
     * characters as there are to fill), so:
     *
     * - the punctuation and the spaces have to be where the alternative has them ({@see self::punctuation_fits()});
     * - no character taken for a token may be read as a literal instead, in any alternative, with other
     *   characters missing ({@see self::reads_otherwise()}). Such a value is refused, never guessed.
     *
     * Letters and digits only are first read as the token characters alone, which is what a raw value looks
     * like. Only a field that stores those takes them without the second check: there they may be a stored value.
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

        $masks = array_map([self::class, 'units'], $alternatives);
        $droppable = array_merge(...array_column(array_merge(...$masks), 'punctuation'));
        $typed = self::chars($value);
        $chars = [];
        $gaps = [[]];
        foreach ($typed as $char) {
            if (self::is_alphanumeric($char)) {
                $chars[] = $char;
                $gaps[] = [];
            } else if (in_array($char, $droppable, true) || self::is_blank($char)) {
                $gaps[count($chars)][] = $char;
            } else {
                return null;
            }
        }

        foreach ($alternatives as $index => $alternative) {
            if (self::has_shape($typed, $alternative)) {
                return self::fitted(self::fill($chars, $gaps, $masks[$index], true));
            }
        }

        $bare = count($chars) === count($typed);
        if ($bare) {
            $result = self::first_fit($chars, $gaps, $masks, false, !$rawstorage);
            if ($result !== null) {
                return $result;
            }
        }

        $literals = in_array(false, array_column(array_merge(...$masks), 'token'), true);
        foreach ($masks as $units) {
            $filled = self::fill($chars, $gaps, $units, true);
            if ($filled !== null && !$filled['leftout'] && ($filled['typed'] || !$literals)) {
                $lacking = !$filled['agrees'] && self::is_read_by_another($chars, $gaps, $masks, null, false);
                return $lacking ? null : self::fitted($filled);
            }
        }
        return self::first_fit($chars, $gaps, $masks, true, true) ?? self::first_fit($chars, $gaps, $masks, false, true);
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
        if (self::is_bare($stored) && strlen($stored) <= self::max_token_count($alternatives)) {
            $chars = self::chars($stored);
            $gaps = array_fill(0, count($chars) + 1, []);
            $result = self::first_fit($chars, $gaps, array_map([self::class, 'units'], $alternatives), false, false);
            if ($result !== null) {
                return $result;
            }
        }
        return self::apply($stored, $alternatives);
    }

    /**
     * Whether a value is ASCII letters and digits only, as every raw value is
     *
     * @param string $value
     * @return bool
     */
    public static function is_bare(string $value): bool {
        return (bool) preg_match('/^[0-9A-Za-z]+\z/', $value);
    }

    /**
     * Fit a value into the first alternative that takes it, with some or all of the alphanumeric literals left out
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param array $gaps the other characters typed before each of them and after the last, a list per position
     * @param array $masks the alternatives, each as {@see self::units()} returns it
     * @param bool $literalstyped see {@see self::fill()}
     * @param bool $certain whether to refuse a value that can be read in another way
     * @return array|null see {@see self::apply()}
     */
    private static function first_fit(array $chars, array $gaps, array $masks, bool $literalstyped, bool $certain): ?array {
        foreach ($masks as $units) {
            $filled = self::fill($chars, $gaps, $units, $literalstyped);
            if ($filled === null || !$filled['agrees']) {
                continue;
            }
            // Without any punctuation, a value that has some of the literals says nothing about where it is missing.
            $unseparated = $filled['typed'] && array_filter($gaps) === [];
            if (!$certain || !self::is_read_by_another($chars, $gaps, $masks, $filled['taken'], $unseparated)) {
                return self::fitted($filled);
            }
        }
        return null;
    }

    /**
     * Whether {@see self::reads_otherwise()} says so of any alternative
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param array $gaps see {@see self::first_fit()}
     * @param array $masks the alternatives, each as {@see self::units()} returns it
     * @param array|null $taken see {@see self::reads_otherwise()}
     * @param bool $unseparated see {@see self::reads_otherwise()}
     * @return bool
     */
    private static function is_read_by_another(array $chars, array $gaps, array $masks, ?array $taken, bool $unseparated): bool {
        foreach ($masks as $units) {
            if (self::reads_otherwise($chars, $gaps, $units, $taken, $unseparated)) {
                return true;
            }
        }
        return false;
    }

    /**
     * What {@see self::apply()} returns of a filled alternative
     *
     * @param array $filled see {@see self::fill()}
     * @return array
     */
    private static function fitted(array $filled): array {
        return ['masked' => $filled['masked'], 'raw' => $filled['raw']];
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
     * An alternative as the units a value is read by: a token, or a run of alphanumeric literals
     *
     * @param string $alternative one alternative mask
     * @return array list of ['text' => the token or the literals, 'token' => bool, 'punctuation' => the other literals
     *      before it]; the last one has an empty text, and the punctuation at the end
     */
    private static function units(string $alternative): array {
        $units = [];
        $punctuation = [];
        foreach (self::chars($alternative) as $char) {
            $token = self::is_token($char);
            $last = array_key_last($units);
            if (!$token && !self::is_alphanumeric($char)) {
                $punctuation[] = $char;
            } else if (!$token && $punctuation === [] && $last !== null && !$units[$last]['token']) {
                $units[$last]['text'] .= $char;
            } else {
                $units[] = ['text' => $char, 'token' => $token, 'punctuation' => $punctuation];
                $punctuation = [];
            }
        }
        $units[] = ['text' => '', 'token' => true, 'punctuation' => $punctuation];
        return $units;
    }

    /**
     * Fill an alternative with the letters and digits of a value, all of them and every token
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param array $gaps see {@see self::first_fit()}
     * @param array $units see {@see self::units()}
     * @param bool $literalstyped whether a run of literals the value has in its place is the literals; otherwise
     *      every one is read as left out
     * @return array|null null when it does not fill, else 'masked' and 'raw' as {@see self::apply()} returns them,
     *      'taken' => whether each character fills a token, 'typed' and 'leftout' => whether a run of literals was,
     *      'agrees' => whether the punctuation of the value is where the alternative has it
     */
    private static function fill(array $chars, array $gaps, array $units, bool $literalstyped): ?array {
        $filled = ['masked' => '', 'raw' => '', 'taken' => [], 'typed' => false, 'leftout' => false, 'agrees' => true];
        $punctuation = [];
        $blankfits = true;
        foreach ($units as $unit) {
            $position = count($filled['taken']);
            $punctuation = array_merge($punctuation, $unit['punctuation']);
            $filled['masked'] .= implode('', $unit['punctuation']);
            if ($unit['text'] === '') {
                break;
            }
            $text = $unit['text'];
            if ($unit['token']) {
                if ($position >= count($chars) || !self::fits($text, $chars[$position])) {
                    return null;
                }
                $text = $text === '*' ? strtoupper($chars[$position]) : $chars[$position];
                $filled['raw'] .= $text;
            } else if (
                !$literalstyped
                || strcasecmp(implode('', array_slice($chars, $position, strlen($text))), $text) !== 0
                || !self::together($gaps, $position, strlen($text))
            ) {
                // What stands before the literals goes with them.
                $filled['masked'] .= $text;
                $filled['leftout'] = true;
                $punctuation = [];
                $blankfits = true;
                continue;
            }
            $filled['masked'] .= $text;
            $filled['typed'] = $filled['typed'] || !$unit['token'];
            $filled['agrees'] = $filled['agrees']
                && self::punctuation_fits($gaps[$position], $punctuation, $blankfits || $punctuation !== []);
            array_push($filled['taken'], ...array_fill(0, strlen($text), $unit['token']));
            $punctuation = [];
            $blankfits = false;
        }
        if (count($filled['taken']) !== count($chars)) {
            return null;
        }
        $filled['agrees'] = $filled['agrees'] && self::punctuation_fits($gaps[count($chars)], $punctuation, true);
        return $filled;
    }

    /**
     * Whether a value can also be read with literals among the characters a reading took for tokens
     *
     * Tokens may lack their character here, anywhere, and runs of literals may be left out. What was typed between
     * two characters has to separate them where the alternative does, and only there. A value that stops inside a run
     * of literals, with nothing missing before it, has its first ones.
     *
     * @param array $chars the input's ASCII letters and digits, in order
     * @param array $gaps see {@see self::first_fit()}
     * @param array $units see {@see self::units()}
     * @param array|null $taken whether the reading in question took each character for a token; null when it is enough
     *      that the value can be read with characters missing
     * @param bool $unseparated whether characters typed together may stand apart in the alternative
     * @return bool
     */
    private static function reads_otherwise(array $chars, array $gaps, array $units, ?array $taken, bool $unseparated): bool {
        $count = count($chars);
        $value = implode('', $chars);
        $isseparator = fn(string $char): bool => !self::is_blank($char);
        $separators = array_map(fn(array $gap): array => array_values(array_filter($gap, $isseparator)), $gaps);
        $room = array_sum(array_map(fn(array $unit): int => strlen($unit['text']), $units));

        // The readings so far, which all go through the units together: the next character; how many of the separators
        // before it the alternative had; whether it had any, which a blank may stand for; whether a unit was passed
        // over; and whether a character taken for a token is a literal.
        $readings = [[0, 0, true, false, $taken === null]];
        foreach ($units as $unit) {
            $width = strlen($unit['text']);
            $room -= $width;
            $next = [];
            foreach ($readings as [$position, $matched, $apart, $passed, $found]) {
                foreach ($unit['punctuation'] as $char) {
                    $matched += (int) ($char === ($separators[$position][$matched] ?? null));
                    $apart = true;
                }
                $allmatched = $matched === count($separators[$position]);
                if ($width === 0 && $position === $count && $allmatched && $found) {
                    return true;
                }
                if ($count - $position <= $room) {
                    $over = [$position, $matched, $apart, true, $found];
                    $next[implode(' ', array_map('intval', $over))] = $over;
                }
                $separated = $gaps[$position] === []
                    ? !$apart || $position === 0 || $unseparated
                    : $allmatched && ($apart || count($separators[$position]) === count($gaps[$position]));
                if ($width === 0 || $position === $count || !$separated) {
                    continue;
                }
                $typed = substr($value, $position, $width);
                $matches = $unit['token']
                    ? self::fits($unit['text'], $typed)
                    : strcasecmp($typed, $passed ? $unit['text'] : substr($unit['text'], 0, strlen($typed))) === 0;
                if ($matches && self::together($gaps, $position, strlen($typed))) {
                    $literal = !$unit['token'] && in_array(true, array_slice($taken ?? [], $position, strlen($typed)), true);
                    $used = [$position + strlen($typed), 0, false, $passed, $found || $literal];
                    $next[implode(' ', array_map('intval', $used))] = $used;
                }
            }
            $readings = $next;
        }
        return false;
    }

    /**
     * Whether the letters and digits of a value have nothing between them from one position on
     *
     * @param array $gaps see {@see self::first_fit()}
     * @param int $position the first position
     * @param int $width how many letters and digits
     * @return bool
     */
    private static function together(array $gaps, int $position, int $width): bool {
        return array_filter(array_slice($gaps, $position + 1, $width - 1)) === [];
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
