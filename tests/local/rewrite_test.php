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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for what a stored value becomes when the settings of its field change
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(rewrite::class)]
#[CoversClass(api::class)]
final class rewrite_test extends \basic_testcase {
    /** @var array Masks whose values the property is tried on; '' is the format "None", and a preset has its name. */
    private const MASKS = [
        '', 'cpf', 'phone_br', '+55 (99) 99999-9999', '+99 (99) 99999-9999', '+351 (99) 99999-9999', '99 99999 9999',
        '0(99) 9999-9999', '09999999999', '5599999999999', '2026/9999', '2027/9999', '2026-9999', '9999/2026', '9999/9999',
        '9999-9999', '2027/9999|2026/9999', '0999', '0-999', '9999', '99-99', '9-999', '999|0999', '0999|9999', '9-999|99-99',
        'AAA-9999', 'AAA9999', '***-9999', 'AAA-9999|AAA9A99', 'CUR-9999|DIS-9999', 'CUR 9999', '0800999999|99-99999999',
    ];

    /** @var array What people type; each mask stores the ones it accepts. */
    private const TYPED = [
        '529.982.247-25', '529 982 247 25', '52998224725', '(11) 3333-4444', '(11) 93333-4444', '11 99123-4567', '55991234567',
        '+55 (11) 99123-4567', '+55 (55) 99123-4567', '5511991234567', '+35 (11) 99123-4567', '0(62) 4502-2464', '06245022464',
        '62945022464', '2026/0123', '2027/0123', '2026/2026', '20260123', '0123', '01-23', '0-123', '1234', '12-34', '1-234', '123',
        '2026', '2027', 'ABC-1234', 'abc-1234', 'abc1234', 'ABC1D23', 'CUR-0123', 'DIS-0123', 'CUR0123', '0800123456',
        '08-00123456',
    ];

    /**
     * The configuration of a mask
     *
     * @param string $mask one of {@see self::MASKS}, or any mask
     * @param string $storeformat
     * @return array
     */
    private static function config(string $mask, string $storeformat = 'masked'): array {
        if ($mask === '') {
            return ['preset' => 'none'];
        }
        $settings = api::masks(['preset' => $mask]) ? ['preset' => $mask] : ['preset' => 'custom', 'mask' => $mask];
        return $settings + ['storeformat' => $storeformat];
    }

    /**
     * Two settings, a value stored under the first, and what the second make of it
     *
     * @return array
     */
    public static function value_provider(): array {
        $phone = '+55 (99) 99999-9999';
        $masked = fn(string $before, string $after, string $value, string $expected): array =>
            [self::config($before), self::config($after), $value, $expected];
        return [
            // Only the punctuation changes.
            'other punctuation' => $masked('2026/9999', '2026-9999', '2026/0123', '2026-0123'),
            'other punctuation, digits that begin as the literal' => $masked('0-999', '0-9-99', '0-012', '0-0-12'),
            'other groups' => $masked('cnpj', '********-****-**', '12.ABC.345/01DE-35', '12ABC345-01DE-35'),
            'other punctuation, typed characters only from now on' => [self::config('99-99'), self::config('99/99', 'raw'),
                '12-34', '1234'],
            'typed characters only from now on' => [self::config($phone), self::config($phone, 'raw'),
                '+55 (11) 99123-4567', '11991234567'],
            'formatted from now on, a number that begins as the literals' => [self::config($phone, 'raw'), self::config($phone),
                '55991234567', '+55 (55) 99123-4567'],
            'the same, a number that is a whole value of another alternative' => [
                self::config('0800999999|99-99999999', 'raw'), self::config('99-99999999'), '0800123456', '08-00123456'],
            'a mask without punctuation' => [self::config('5599999999999', 'raw'), self::config('5599999999999'),
                '55119912345', '5555119912345'],
            'typed characters only, a mask that reads the letters and digits alone otherwise' => [
                self::config('0(99) 9999-9999|0(99) 99999-9999'), self::config('0(99) 9999-9999|0(99) 99999-9999', 'raw'),
                '0(11) 3333-4444', '1133334444'],
            'a mask that stores upper case' => $masked('AAA-9999', '***-9999', 'abc-1234', 'ABC-1234'),
            'control: one that keeps the case' => $masked('AAA-9999', 'AAA 9999', 'abc-1234', 'abc 1234'),
            'the new mask beside the old one' => $masked('2026-9999', '2027/9999|2026/9999', '2026-0123', '2026/0123'),
            'a formatted value where typed characters are stored' => [self::config('99-99', 'raw'), self::config('99/99', 'raw'),
                '12-34', '1234'],

            // A letter or a digit would change.
            'the year replaced' => $masked('2026/9999', '2027/9999', '2026/0123', '2026/0123'),
            'the same, typed characters only' => [
                self::config('2026/9999', 'raw'), self::config('2027/9999', 'raw'), '0123', '0123',
            ],
            'the country code replaced' => $masked($phone, '+351 (99) 99999-9999', '+55 (11) 99123-4567', '+55 (11) 99123-4567'),
            'a year put in' => $masked('9999', '2027/9999', '0123', '0123'),
            'a year taken out' => $masked('2026/9999', '9999', '2026/0123', '2026/0123'),
            'a year moved to the end' => $masked('2026/9999', '9999/2026', '2026/2026', '2026/2026'),
            'a letter beyond ASCII replaced' => $masked('É-9999', 'Á 9999', 'É-0123', 'É-0123'),
            'control: the same letter' => $masked('É-9999', 'É 9999', 'É-0123', 'É 0123'),

            // The masks read other characters in it.
            'a literal widened into characters to type' => $masked('2026/9999', '9999-9999', '2026/0123', '2026/0123'),
            'characters to type narrowed to a literal' => $masked('9999/9999', '2026-9999', '2026/0123', '2026/0123'),
            'a literal the new mask takes for a digit' =>
                $masked('0(99) 9999-9999', 'phone_br', '0(62) 4502-2464', '0(62) 4502-2464'),
            'a literal the new mask takes for a digit, no punctuation' =>
                $masked('09999999999', 'phone_br', '06245022464', '06245022464'),
            'a digit the new mask takes for a literal' => $masked('99-99', '0999|9999', '01-23', '01-23'),

            // The replaced settings did not store it.
            'a value of settings before those' => $masked('phone_br', '99 99999 9999', '0(62) 4502-2464', '0(62) 4502-2464'),
            'a value of settings before those, no punctuation' =>
                $masked('phone_br', '99 99999 9999', '06245022464', '06245022464'),
            'control: one they stored' => $masked('phone_br', '99 99999 9999', '(62) 94502-2464', '62 94502 2464'),
            'nothing changes but the length' => [self::config('phone_br'), self::config('phone_br') + ['maxlength' => '90'],
                '0(62) 4502-2464', '0(62) 4502-2464'],

            // The settings in force refuse it, or say nothing about its shape.
            'refused by the regular expression' => [
                self::config('99-99'), self::config('9999') + ['regex' => '1.*'], '23-45', '23-45',
            ],
            'control: one it takes' => [self::config('99-99'), self::config('9999') + ['regex' => '1.*'], '13-45', '1345'],
            'too long' => [self::config('9999'), self::config('99-99') + ['maxlength' => '4'], '1234', '1234'],
            'fewer characters' => $masked('9999', '999', '1234', '1234'),
            'the format removed' => [self::config('cpf', 'raw'), self::config(''), '52998224725', '52998224725'],

            // Another value would get the same shape.
            'two groupings of one mask' => $masked('9-999|99-99', '9999', '12-34', '12-34'),
            'control: the one the mask put back gives' => $masked('9-999|99-99', '9999', '1-234', '1234'),
            'two alternatives, one of them without punctuation' => [self::config('0800999999|99-99999999'),
                self::config('0800999999|99-99999999', 'raw'), '08-00123456', '08-00123456'],
            'typed characters that are a formatted value of another alternative' => [self::config('09A|*X', 'raw'),
                self::config('09A|*X'), '1x', '1x'],

            // Text typed without a mask.
            'spaces for the punctuation' => $masked('', 'cpf', '529 982 247 25', '529.982.247-25'),
            'part of the punctuation' => $masked('', 'cpf', '529982247-25', '529.982.247-25'),
            'no punctuation' => $masked('', 'cpf', '52998224725', '529.982.247-25'),
            'text, typed characters only from now on' => [
                self::config(''), self::config('cpf', 'raw'), '529 982 247-25', '52998224725',
            ],
            'wrong check digits' => $masked('', 'cpf', '529 982 247 26', '529 982 247 26'),
            'punctuation in another place' => $masked('', 'phone_br', '0(62) 4502-2464', '0(62) 4502-2464'),
            'a prefix typed that is a literal now' => $masked('', $phone, '5511991234567', '5511991234567'),
            'a prefix left out' => $masked('', $phone, '(11) 99123-4567', '(11) 99123-4567'),
            'other text' => $masked('', 'cpf', 'not known', 'not known'),
        ];
    }

    /**
     * What the README promises, one value at a time
     *
     * @param array $previous
     * @param array $config
     * @param string $stored
     * @param string $expected the value after the change, the stored one when it stays
     * @return void
     */
    #[DataProvider('value_provider')]
    public function test_value(array $previous, array $config, string $stored, string $expected): void {
        $this->assertSame($expected, api::rewrite($previous, $config, $stored) ?? $stored);
    }

    /**
     * A value that is right as it is comes back; one that has to stay in another shape gives null
     *
     * @return void
     */
    public function test_a_value_left_in_another_shape_is_told_apart(): void {
        $this->assertSame('0123', api::rewrite(self::config('0999'), self::config('9999'), '0123'));
        $none = ['preset' => 'none', 'storeformat' => 'raw'];
        $this->assertSame('2026/0123', api::rewrite(self::config('2026/9999'), $none, '2026/0123'));
        $this->assertNull(api::rewrite(self::config('2026/9999'), self::config('2027/9999'), '2026/0123'));
    }

    /**
     * Two changes of settings with "Typed characters only" between them, and a value with punctuation the first leaves
     *
     * @return array
     */
    public static function left_behind_provider(): array {
        $phone = '+55 (99) 99999-9999';
        $changes = fn(string $first, string $second, string $stored, string $between, string $last): array =>
            [[self::config($first), self::config($second, 'raw'), self::config($second)], $stored, $between, $last];
        $number = '0(62) 4502-2464';
        return [
            'text the mask would group in another way' => $changes('', 'phone_br', $number, $number, $number),
            'a value of a mask that groups in another way' => $changes('0(99) 9999-9999', 'phone_br', $number, $number, $number),
            'a prefix the value does not have' => $changes('', $phone, '(11) 99123-4567', '(11) 99123-4567', '(11) 99123-4567'),
            'a year the value does not have' => $changes('99-99', '2027/99-99', '01-23', '01-23', '01-23'),
            'control: text the mask only separates further' =>
                $changes('', 'phone_br', '(62) 945022464', '62945022464', '(62) 94502-2464'),
        ];
    }

    /**
     * A value with punctuation of its own says what it says: it is not shown as another one, nor stored so by a later change
     *
     * @param array $settings three configurations, in the order they were in force
     * @param string $stored a value stored under the first
     * @param string $between what is stored after the first change
     * @param string $last what is stored after the second
     * @return void
     */
    #[DataProvider('left_behind_provider')]
    public function test_a_value_left_behind_is_not_taken_for_another(
        array $settings,
        string $stored,
        string $between,
        string $last
    ): void {
        [$first, $raw, $masked] = $settings;
        $this->assertSame($between, api::rewrite($first, $raw, $stored) ?? $stored);
        $this->assertSame($last, api::format($raw, $between));
        $this->assertSame($last, api::rewrite($raw, $masked, $between) ?? $between);
        // Another change that keeps the storage format.
        $this->assertSame($between, api::rewrite($raw, $raw + ['maxlength' => '90'], $between) ?? $between);
        // The first settings put back.
        $this->assertSame($between, api::rewrite($raw, $first, $between) ?? $between);
    }

    /**
     * Whatever settings stored a value with punctuation, those that store typed characters only show its letters and
     * digits, apart where they are apart in it, and the change after them does not store others
     *
     * @return void
     */
    public function test_a_punctuated_value_is_never_shown_as_another(): void {
        $letters = fn(string $text): string => strtoupper(preg_replace('/[^0-9A-Za-z]+/', '', $text));
        $apart = function (string $text): array {
            // How many letters and digits stand before each separator.
            $groups = preg_split('/[^0-9A-Za-z]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
            $count = 0;
            return array_slice(array_map(function (string $group) use (&$count): int {
                return $count += strlen($group);
            }, $groups), 0, -1);
        };
        $masks = array_merge(self::MASKS, ['2027/99-99']);
        $values = [];
        foreach ($masks as $mask) {
            $config = self::config($mask);
            $accepted = array_filter(self::TYPED, fn(string $typed): bool => api::validate($config, $typed) === null);
            foreach ($accepted as $typed) {
                $stored = api::normalise($config, $typed);
                if ($letters($stored) !== strtoupper($stored)) {
                    $values[$stored] = $stored;
                }
            }
        }

        $broken = [];
        $restored = 0;
        foreach ($values as $stored) {
            foreach (array_filter($masks) as $mask) {
                $raw = self::config($mask, 'raw');
                $shown = api::format($raw, $stored);
                $restored += (int) ($shown !== $stored);
                if ($letters($shown) !== $letters($stored) || array_diff($apart($stored), $apart($shown))) {
                    $broken[] = "'{$mask}' shows {$stored} as {$shown}";
                }
                foreach ($masks as $next) {
                    $config = self::config($next);
                    $after = api::format($config, api::rewrite($raw, $config, $stored) ?? $stored);
                    if ($letters($after) !== $letters($stored)) {
                        $broken[] = "'{$mask}' raw to '{$next}': {$stored} became {$after}";
                    }
                }
            }
        }
        $this->assertSame([], $broken);
        $this->assertGreaterThan(20, $restored, 'Control: a mask adds its punctuation to some of them');
    }

    /**
     * For every pair of settings and every value the first of them store: the letters and digits people see stay the
     * same, two values never become one, and the first settings put back give the value back
     *
     * The case is left out of every comparison, since a `*` token changes it. A text typed without a mask is what its
     * letters and digits say, and without one again it keeps the punctuation it got.
     *
     * @return void
     */
    public function test_no_change_of_settings_makes_another_value(): void {
        $letters = fn(string $text): string => strtoupper(preg_replace('/[^0-9A-Za-z]+/', '', $text));
        $settings = [];
        foreach (self::MASKS as $mask) {
            $settings["'{$mask}' masked"] = self::config($mask);
            $settings["'{$mask}' raw"] = self::config($mask, 'raw');
        }
        unset($settings["'' raw"]);

        $broken = [];
        $rewritten = 0;
        foreach ($settings as $from => $previous) {
            $accepted = array_filter(self::TYPED, fn(string $typed): bool => api::validate($previous, $typed) === null);
            $values = array_unique(array_map(fn(string $typed): string => api::normalise($previous, $typed), $accepted));
            foreach ($settings as $to => $config) {
                $became = [];
                foreach ($values as $stored) {
                    $new = api::rewrite($previous, $config, $stored) ?? $stored;
                    $is = $from === "'' masked" ? $letters($stored) : strtoupper($stored);
                    if (($became[strtoupper($new)] ??= $is) !== $is) {
                        $broken[] = "{$from} to {$to}: {$stored} became {$new}, as another value did";
                    }
                    if ($new === $stored) {
                        continue;
                    }
                    $rewritten++;
                    $before = api::format($previous, $stored);
                    $after = api::format($config, $new);
                    if ($letters($before) !== $letters($after)) {
                        $broken[] = "{$from} to {$to}: {$before} is shown as {$after}";
                    }
                    $back = api::rewrite($config, $previous, $new) ?? $new;
                    if (strcasecmp($back, $from === "'' masked" ? $new : $stored) !== 0) {
                        $broken[] = "{$from} to {$to} and back: {$stored} became {$new}, then {$back}";
                    }
                }
            }
        }
        $this->assertSame([], $broken);
        $this->assertGreaterThan(500, $rewritten, 'Control: values are rewritten');
    }
}
