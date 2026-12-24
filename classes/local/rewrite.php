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

use customfield_pattern\api;

/**
 * What a stored value becomes when the settings of its field change, as a pure function
 *
 * A value changes only when nothing people see in it changes but what stands between its letters and digits: a
 * literal that is a letter or a digit is never put in, taken out or replaced. Every other value stays as it is.
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rewrite {
    /**
     * The new shape of one value, see {@see api::rewrite()}
     *
     * The case never tells two texts apart here, since a `*` token changes it.
     *
     * @param array $previous the {@see api} configuration that was replaced
     * @param array $config the one in force
     * @param string $stored the stored value
     * @return string|null null when it has to stay in a shape the configuration does not store
     */
    public static function value(array $previous, array $config, string $stored): ?string {
        // One the settings store as it is may have been saved after the change.
        $own = api::masks($config) ? self::own_shape($config, $stored) : $stored;
        if ($own === $stored) {
            return $stored;
        }
        $before = api::format($previous, $stored);
        $new = self::stored_as($config, $before);
        if ($new === null || ($new !== $own && self::same($own ?? '', $stored))) {
            return null;
        }
        $after = api::format($config, $new);
        $kept = api::validate($config, $after) === null
            && self::same(self::letters($before), self::letters($after))
            && self::same(self::typed($previous, $stored) ?? '', self::typed($config, $new) ?? '')
            && (api::masks($previous)
                ? self::leads_back($previous, $stored, $new, $after)
                : self::keeps_punctuation($before, $after));
        return $kept ? $new : null;
    }

    /**
     * Whether putting the replaced settings back undoes the rewrite, and none of their other values gets the same shape
     *
     * Not so when they did not store the value: whatever they read in it, it belongs to earlier settings.
     *
     * @param array $previous the replaced configuration, with a mask
     * @param string $stored the stored value
     * @param string $new the value in its new shape
     * @param string $after the new shape as it is shown
     * @return bool
     */
    private static function leads_back(array $previous, string $stored, string $new, string $after): bool {
        $alike = fn(string $other): bool => self::same(api::format($previous, $other), api::format($previous, $stored))
            && self::same(self::typed($previous, $other) ?? '', self::typed($previous, $stored) ?? '');
        return $alike(self::stored_as($previous, $after) ?? '')
            && (!self::same(self::own_shape($previous, $new) ?? '', $new) || $alike($new));
    }

    /**
     * Whether two texts have the same letters and digits, and the second is separated wherever the first is
     *
     * @param string $text
     * @param string $other
     * @return bool
     */
    public static function says_the_same(string $text, string $other): bool {
        return self::same(self::letters($text), self::letters($other)) && self::keeps_punctuation($text, $other);
    }

    /**
     * Whether a text is separated only where its new shape is
     *
     * @param string $before the text
     * @param string $after the new shape as it is shown, with the same letters and digits
     * @return bool
     */
    private static function keeps_punctuation(string $before, string $after): bool {
        $groups = preg_split('/[^0-9A-Z]+/i', $before, -1, PREG_SPLIT_NO_EMPTY);
        $groups = array_map(fn(string $group): string => implode('[^0-9A-Z]*', str_split($group)), $groups);
        return (bool) preg_match('/' . implode('[^0-9A-Z]+', $groups) . '/i', $after);
    }

    /**
     * What a mask stores for a text: as it is written or, when the mask does not take that, its letters and digits alone
     *
     * @param array $config a configuration with a mask; its regular expression and length are not asked
     * @param string $text
     * @return string|null null when the mask takes neither
     */
    private static function stored_as(array $config, string $text): ?string {
        $mask = array_intersect_key($config, ['preset' => true, 'mask' => true, 'storeformat' => true]);
        foreach ([$text, self::letters($text)] as $typed) {
            if (api::validate($mask, $typed) === null) {
                return api::normalise($mask, $typed);
            }
        }
        return null;
    }

    /**
     * What the settings would have stored for a stored value, which is the value itself when it is one of theirs
     *
     * @param array $config a configuration with a mask
     * @param string $stored
     * @return string|null null when the mask cannot read the value
     */
    private static function own_shape(array $config, string $stored): ?string {
        return self::is_raw($config) ? self::typed($config, $stored) : self::stored_as($config, $stored);
    }

    /**
     * The characters of a stored value that settings take as typed, without the literals of their mask
     *
     * @param array $config the settings; without a mask every letter and digit was typed
     * @param string $stored
     * @return string|null null when the mask cannot read the value
     */
    private static function typed(array $config, string $stored): ?string {
        $masks = api::masks($config);
        if (!$masks) {
            return self::letters($stored);
        }
        $fitted = self::is_raw($config) ? mask::apply_stored($stored, $masks) : mask::apply($stored, $masks);
        return $fitted['raw'] ?? null;
    }

    /**
     * Whether settings store the typed characters only
     *
     * @param array $config
     * @return bool
     */
    private static function is_raw(array $config): bool {
        return ($config['storeformat'] ?? '') === pattern::STORE_RAW;
    }

    /**
     * The letters and digits of a text, those a mask can only have as literals included
     *
     * @param string $text
     * @return string
     */
    private static function letters(string $text): string {
        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', $text);
    }

    /**
     * Whether two texts are the same, the case aside
     *
     * @param string $one
     * @param string $other
     * @return bool
     */
    private static function same(string $one, string $other): bool {
        return \core_text::strtoupper($one) === \core_text::strtoupper($other);
    }
}
