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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the mask parser and applier
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(mask::class)]
final class mask_test extends \basic_testcase {
    /**
     * Values and the masks they are fitted into
     *
     * @return array
     */
    public static function apply_provider(): array {
        $cpf = ['999.999.999-99'];
        $cnpj = ['**.***.***/****-99'];
        $phone = ['(99) 9999-9999', '(99) 99999-9999'];
        $ddi = ['+55 (99) 99999-9999'];
        $ddis = ['+55 (99) 9999-9999', '+55 (99) 99999-9999'];
        $zero = ['0(99) 9999-9999', '0(99) 99999-9999'];
        $longzero = ['0(99) 99999-9999'];
        $us = ['+1 (999) 999-9999'];
        $toll = ['0800999999', '99-99999999'];
        return [
            // A literal that is a digit, against values that begin with the same digit.
            'raw value that begins as the literals' => ['55991234567', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'raw value that begins as one literal' => ['51991234567', $ddi, '+55 (51) 99123-4567', '51991234567'],
            'the same, typed whole' => ['+55 (55) 99123-4567', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'the same, typed whole without punctuation' => ['5555991234567', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'typed without the prefix' => ['(51) 99123-4567', $ddi, '+55 (51) 99123-4567', '51991234567'],
            'typed without a prefix it begins as' => ['(55) 99123-4567', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'one digit short is still refused' => ['5199123456', $ddi, null, null],
            // The prefix typed and as many digits missing as it has: the prefix is not the area code.
            'prefix typed, two digits short' => ['+55 (11) 99123-45', $ddi, null, null],
            'the same with spaces only' => ['55 11 99123 45', $ddi, null, null],
            'the same with a plus sign and spaces' => ['+55 11 99123 45', $ddi, null, null],
            'prefix typed, area code forgotten' => ['+55 99123-4567', $ddi, null, null],
            'prefix typed, one digit short of the short alternative' => ['+55 (11) 3333-444', $ddis, null, null],
            'prefix of one digit typed, one digit short' => ['+1 (212) 555-123', $us, null, null],
            'prefix of one digit, typed whole' => ['+1 (212) 555-1234', $us, '+1 (212) 555-1234', '2125551234'],
            'value of a mask that was one digit shorter' => ['0(11) 3333-4444', $longzero, null, null],
            'the same digits, punctuated without the literal' => ['(01) 13333-4444', $longzero, '0(01) 13333-4444', '01133334444'],
            'without the prefix, one digit short' => ['(55) 99123-456', $ddis, null, null],
            'without the prefix, one digit long' => ['(51) 99123-45678', $ddi, null, null],
            'without the prefix, spaces where the mask has punctuation' =>
                [' 51 99123 4567 ', $ddi, '+55 (51) 99123-4567', '51991234567'],
            'the same, or the prefix without an area code' => ['55 99123 4567', $ddi, null, null],
            'literal in the middle left out, a space in its place' => ['1 11', ['9199'], '1111', '111'],
            'part of the literals typed' => ['+5 (11) 99123-4567', $ddi, null, null],
            'the literals typed apart' => ['+5 5 (11) 99123-4567', $ddi, null, null],
            'the same, letters' => ['B12345', ['BR-99999'], null, null],
            'the same, or one digit too many' => ['0123456', ['0800999999'], null, null],
            // The same without punctuation, or before the first of it: the value is the beginning of a longer one.
            'prefix typed, two digits short, no punctuation' => ['55119912345', ['5599999999999'], null, null],
            'the same, a literal of four digits' => ['080012', ['0800999999'], null, null],
            'the same, letters before digits' => ['CT12345', ['CT*******'], null, null],
            'the same, one digit' => ['011112222', ['0999999999'], null, null],
            'the same, a plus sign only' => ['55119912345', ['+5599999999999'], null, null],
            'the same, a literal in the middle' => ['111', ['9199'], null, null],
            'one digit short, the punctuation still to come' => ['0123456', ['0999999-9'], null, null],
            'two digits short, groups as long as the prefix' => ['55-11-22', ['55-99-99-99'], null, null],
            'the same with spaces' => ['55 11 22', ['55-99-99-99'], null, null],
            'no punctuation, typed whole' => ['5555119912345', ['5599999999999'], '5555119912345', '55119912345'],
            'no punctuation, without the prefix' => ['51991234567', ['5599999999999'], '5551991234567', '51991234567'],
            'the prefix missing, groups as long as it' => ['11-22-33', ['55-99-99-99'], '55-11-22-33', '112233'],
            'not separated as the prefix is' => ['55 991234567', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'a literal after the last token left out' => ['123', ['999CT', '99-9'], '123CT', '123'],
            // The value stops inside the literals, with as many characters as there are to fill.
            'one run typed, the next one in part' => ['REG202', ['REG-2026-999'], null, null],
            'both runs typed whole' => ['REG2026202', ['REG-2026-999'], 'REG-2026-202', '202'],
            'one run typed, the next one left out' => ['REG311', ['REG-2026-999'], 'REG-2026-311', '311'],
            'the next one left out, digits apart as the tokens are' => ['REG 2-0-2', ['REG-2026 9-9-9'], 'REG-2026 2-0-2', '202'],
            'literals left out, the last ones typed' => ['12/k', ['99km/k'], '12km/k', '12'],
            'the same between the tokens' => ['11/2', ['9920/9'], '1120/2', '112'],
            // Numbers of other countries, whose code begins as the literal.
            'another country code' => ['+51 912 345 678', $ddi, null, null],
            'another country code, other groups' => ['+56 9 1234 5678', $ddi, null, null],
            'another country code, two alternatives' => ['+51 912 345 678', $ddis, null, null],
            'another country code, as many digits' => ['+34 612 345 678', $ddi, null, null],
            'another country code, separated as the mask is' => ['+34 61234-5678', $ddi, null, null],
            'another country code, spaces only' => ['1 212 555 1234', $ddi, null, null],
            'the prefix typed, digits as an alternative without it takes' =>
                ['+55 (11) 3333-44', ['(99) 9999-9999', '+55 (99) 99999-9999'], null, null],
            'part of the literals typed, one digit short' => ['+5 (11) 99123-456', $ddi, null, null],
            'without the prefix, a space the mask does not have' => ['(11) 9 9123-4567', $ddi, null, null],
            'with the prefix, a space the mask does not have' =>
                ['+55 11 9 9123-4567', $ddi, '+55 (11) 99123-4567', '11991234567'],
            // Punctuation that says which alternative the digits are missing from.
            'one digit of the area code missing' => ['(5) 95523-4555', $phone, null, null],
            'the same with the prefix' => ['+55 (5) 95523-4555', $ddis, null, null],
            'one digit missing at the end' => ['(31) 98765-432', $phone, null, null],
            'other punctuation, nothing missing' => ['31-98765-4321', $phone, '(31) 98765-4321', '31987654321'],
            'a space the mask does not have, nothing missing' => ['(31) 9 8765-4321', $phone, '(31) 98765-4321', '31987654321'],
            // Literals after the characters to fill, or between them.
            'digits missing before the last literals' => ['95/26', ['9999/26'], null, null],
            'the same after other literals' => ['PROC-95/26', ['PROC-9999/26'], null, null],
            'the same without the first punctuation' => ['PROC95/26', ['PROC-9999/26'], null, null],
            'the same without punctuation' => ['PROC9526', ['PROC-9999/26'], null, null],
            'the same, an odd number of digits' => ['123/26', ['99999/26'], null, null],
            'the same with a space' => ['95 26', ['9999/26'], null, null],
            'digits missing before other last characters' => ['95/25', ['9999/26'], null, null],
            'the same with a space, other last characters' => ['95 25', ['9999/26'], null, null],
            'the last literals left out' => ['9526', ['9999/26'], '9526/26', '9526'],
            'the last literals left out, others typed' => ['PROC-9526', ['PROC-9999/26'], 'PROC-9526/26', '9526'],
            'the same, a last character as the first of them' => ['PROC9512', ['PROC-9999/26'], 'PROC-9512/26', '9512'],
            'the last literals typed' => ['9526/26', ['9999/26'], '9526/26', '9526'],
            'a group missing before literals of its length' => ['12-26', ['99-99-26'], null, null],
            'the same, other last characters' => ['12-34', ['99-99-26'], '12-34-26', '1234'],
            'the first group missing before literals of its length' => ['26-12', ['99-26-99'], null, null],
            'the same, other first characters' => ['11-12', ['99-26-99'], '11-26-12', '1112'],
            'two literals, either of them left out' => ['1 2 3', ['1-9-2-9'], null, null],
            'the long alternative, not a misread short one' => ['51991234567', $ddis, '+55 (51) 99123-4567', '51991234567'],
            'the same, typed without the prefix' => ['(51) 99123-4567', $ddis, '+55 (51) 99123-4567', '51991234567'],
            'the short alternative' => ['5132345678', $ddis, '+55 (51) 3234-5678', '5132345678'],
            'the short alternative typed whole' => ['+55 (31) 3234-5678', $ddis, '+55 (31) 3234-5678', '3132345678'],
            'alternatives that differ by the literal, typed whole' => ['0(11) 3333-4444', $zero, '0(11) 3333-4444', '1133334444'],
            'the same, typed whole with spaces' => ['0 11 3333 4444', $zero, '0(11) 3333-4444', '1133334444'],
            'the same, raw value of the long one' => ['01133334444', $zero, '0(01) 13333-4444', '01133334444'],
            'complete shape without punctuation' => ['0800123456', $toll, '0800123456', '123456'],
            'complete shape of an alternative without literals' =>
                ['080012', ['999999', '0800999999'], '080012', '080012'],
            'complete shape of the other alternative' => ['08-00123456', $toll, '08-00123456', '0800123456'],
            'CPF typed with the literals' => ['529.982.247-25', $cpf, '529.982.247-25', '52998224725'],
            'CPF typed without the literals' => ['52998224725', $cpf, '529.982.247-25', '52998224725'],
            'CPF with spaces around and inside' => [' 529 982 247 25 ', $cpf, '529.982.247-25', '52998224725'],
            'CPF with a character the mask does not have' => ['529982247/25', $cpf, null, null],
            'CPF one digit short' => ['5299822472', $cpf, null, null],
            'CPF one digit long' => ['529982247255', $cpf, null, null],
            'CPF with a letter' => ['5299822472A', $cpf, null, null],
            'CNPJ letters are uppercased' => ['12abc34501de35', $cnpj, '12.ABC.345/01DE-35', '12ABC34501DE35'],
            'CNPJ typed with the literals' => ['12.ABC.345/01DE-35', $cnpj, '12.ABC.345/01DE-35', '12ABC34501DE35'],
            'CEP' => ['30130100', ['99999-999'], '30130-100', '30130100'],
            'landline picks the short alternative' => ['3132345678', $phone, '(31) 3234-5678', '3132345678'],
            'mobile picks the long alternative' => ['31987654321', $phone, '(31) 98765-4321', '31987654321'],
            'mobile typed with the literals' => ['(31) 98765-4321', $phone, '(31) 98765-4321', '31987654321'],
            'phone fitting no alternative' => ['319876543', $phone, null, null],
            'alphanumeric literal added' => ['12345', ['BR-99999'], 'BR-12345', '12345'],
            'alphanumeric literal typed' => ['br12345', ['BR-99999'], 'BR-12345', '12345'],
            'letter token keeps the case' => ['ab12', ['AA-99'], 'ab-12', 'ab12'],
            'digit in a letter token' => ['1b12', ['AA-99'], null, null],
            'non-ASCII letter' => ['éb12', ['AA-99'], null, null],
        ];
    }

    /**
     * Fitting a value into masks gives the masked and raw shapes, or null
     *
     * @param string $value
     * @param array $masks
     * @param string|null $masked
     * @param string|null $raw
     * @return void
     */
    #[DataProvider('apply_provider')]
    public function test_apply(string $value, array $masks, ?string $masked, ?string $raw): void {
        $expected = $masked === null ? null : ['masked' => $masked, 'raw' => $raw];
        $this->assertSame($expected, mask::apply($value, $masks));
    }

    /**
     * What is typed of a value before it is complete is never taken for another value
     *
     * @return void
     */
    public function test_the_beginning_of_a_value_is_not_another_value(): void {
        $values = [
            '+55 (99) 99999-9999' => '+55 (55) 55123-4567',
            '5599999999999' => '5555551234567',
            '+5599999999999' => '+5555551234567',
            '55-99-99-99' => '55-55-12-34',
            '55 99 9999' => '55 55 1234',
            '0(99) 9999-9999' => '0(00) 0123-4567',
            '0999999-9' => '0000123-4',
            '0800 999 999' => '0800 080 012',
            'CT*******' => 'CTCTC1234',
            '9199-19' => '1111-11',
            // More characters in the literals than there are to fill.
            '2026/999' => '2026/202',
            '0800 999' => '0800 080',
            'REG-2026-999' => 'REG-2026-202',
        ];
        foreach ($values as $mask => $value) {
            $this->assertSame($value, mask::apply($value, [$mask])['masked']);
            for ($length = strlen($value) - 1; $length > 0; $length--) {
                $begun = substr($value, 0, $length);
                $this->assertNull(mask::apply($begun, [$mask]), "{$begun} in {$mask}");
            }
        }
    }

    /**
     * A value with the mask's literals and punctuation that lacks others, anywhere, is never taken for another value
     *
     * @return void
     */
    public function test_a_value_with_characters_missing_is_not_another_value(): void {
        $values = [
            '+55 (99) 99999-9999' => '+55 (55) 55123-4567',
            '(99) 9999-9999|+55 (99) 99999-9999' => '+55 (55) 55123-4567',
            '5599999999999' => '5511551234567',
            '9999/26' => '2626/26',
            '99999/26' => '12326/26',
            'PROC-9999/26' => 'PROC-2612/26',
            '99-99-26' => '26-26-26',
            '99-26-99' => '26-26-26',
            '9999926' => '2612626',
            '55-99-99-55' => '55-55-12-55',
            '1-9-2-9' => '1-1-2-2',
            '0800 999 999' => '0800 080 080',
        ];
        $refused = 0;
        foreach ($values as $mask => $value) {
            $masks = mask::split($mask);
            $complete = mask::apply($value, $masks);
            $this->assertSame($value, $complete['masked']);
            // As it is, and with a space wherever the mask has punctuation.
            $spaced = fn(string $typed): string => trim(preg_replace('/[^0-9A-Z]+/', ' ', $typed));
            $this->assertSame($complete, mask::apply($spaced($value), $masks));
            foreach ($this->with_characters_missing(end($masks), $value) as $short) {
                foreach ([$short, $spaced($short)] as $typed) {
                    $this->assertNull(mask::apply($typed, $masks), "{$typed} in {$mask}");
                    $refused++;
                }
            }
        }
        $this->assertGreaterThan(1500, $refused);
    }

    /**
     * A complete value without one, two or three of the characters that fill tokens, in every combination
     *
     * @param string $mask the alternative the value has the shape of
     * @param string $value
     * @return array
     */
    private function with_characters_missing(string $mask, string $value): array {
        $short = [];
        $left = [str_split($value)];
        for ($missing = 0; $missing < 3; $missing++) {
            $next = [];
            foreach ($left as $chars) {
                foreach (array_keys($chars) as $position) {
                    if (mask::is_token($mask[$position])) {
                        $without = array_diff_key($chars, [$position => true]);
                        $next[implode(' ', array_keys($without))] = $without;
                    }
                }
            }
            $left = $next;
            array_push($short, ...array_map('implode', array_values($next)));
        }
        return $short;
    }

    /**
     * The search for another reading ends in time for the longest mask, of literals the value repeats
     *
     * @return void
     */
    public function test_the_longest_mask_is_read_in_time(): void {
        $mask = str_repeat('1-9-', 127) . '1-9';
        $started = microtime(true);
        $this->assertNull(mask::apply(trim(str_repeat('1 ', 200)), [$mask]));
        $this->assertNull(mask::apply(str_repeat('1', 200), [$mask]));
        $this->assertNull(mask::apply(trim(str_repeat('1 ', 128)), [$mask]));
        $this->assertLessThan(2, microtime(true) - $started);
    }

    /**
     * Letters and digits only are read as the typed characters where the field stores those
     *
     * @return void
     */
    public function test_apply_for_raw_storage(): void {
        $mask = ['5599999999999'];
        $fitted = ['masked' => '5555119912345', 'raw' => '55119912345'];
        $this->assertSame($fitted, mask::apply('55119912345', $mask, true));
        $this->assertNull(mask::apply('55119912345', $mask));
        // A value shown with its literals is not a raw one of another alternative.
        $toll = ['0800999999', '99-99999999'];
        $this->assertSame(['masked' => '0800123456', 'raw' => '123456'], mask::apply('0800123456', $toll, true));
        // No raw value has punctuation.
        $this->assertNull(mask::apply('55-11-22', ['55-99-99-99'], true));
        // Nor any of the literals: with one of them typed, the rest are missing.
        $this->assertSame(['masked' => 'REG-2026-202', 'raw' => '202'], mask::apply('202', ['REG-2026-999'], true));
        $this->assertSame(['masked' => 'REG-2026-202', 'raw' => '202'], mask::apply('REG2026202', ['REG-2026-999'], true));
        $this->assertNull(mask::apply('REG202', ['REG-2026-999'], true));
    }

    /**
     * A raw value is read back into the alternative it was stored from
     *
     * @return void
     */
    public function test_apply_stored(): void {
        $toll = ['0800999999', '99-99999999'];
        $this->assertSame(['masked' => '08-00123456', 'raw' => '0800123456'], mask::apply_stored('0800123456', $toll));
        $this->assertSame(['masked' => '0800123456', 'raw' => '123456'], mask::apply_stored('123456', $toll));
        // A value that still carries its literals is read as typed input is.
        $this->assertSame(['masked' => '08-00123456', 'raw' => '0800123456'], mask::apply_stored('08-00123456', $toll));
        $this->assertNull(mask::apply_stored('12345', $toll));
    }

    /**
     * Mask settings and whether they are usable
     *
     * @return array
     */
    public static function is_valid_provider(): array {
        return [
            'two alternatives' => ['(99) 9999-9999|(99) 99999-9999', true],
            'letters and wildcards' => ['AA-**', true],
            'empty' => ['', false],
            'blank' => ['   ', false],
            'trailing separator' => ['99|', false],
            'no token' => ['abc', false],
            'alternative without a token' => ['999|--', false],
        ];
    }

    /**
     * A mask is usable only when every alternative has a token
     *
     * @param string $mask
     * @param bool $expected
     * @return void
     */
    #[DataProvider('is_valid_provider')]
    public function test_is_valid(string $mask, bool $expected): void {
        $this->assertSame($expected, mask::is_valid($mask));
    }

    /**
     * Splitting trims each alternative and drops empty ones
     *
     * @return void
     */
    public function test_split(): void {
        $this->assertSame(['999', 'AA'], mask::split(' 999 | AA '));
        $this->assertSame(['999'], mask::split('999||'));
        $this->assertSame([], mask::split(''));
    }

    /**
     * Lengths, token counts and the numeric keypad decision
     *
     * @return void
     */
    public function test_measures(): void {
        $phone = ['(99) 9999-9999', '(99) 99999-9999'];
        $this->assertSame(11, mask::token_count('(99) 99999-9999'));
        $this->assertSame(15, mask::max_length($phone));
        $this->assertSame(11, mask::max_token_count($phone));
        $this->assertTrue(mask::is_numeric($phone));
        $this->assertFalse(mask::is_numeric(['99', 'AA']));
        $this->assertFalse(mask::is_numeric(['**']));
        $this->assertFalse(mask::is_numeric([]));
    }

    /**
     * A value longer than four bytes per character of the longest alternative fits nothing
     *
     * Whitespace and literals are dropped in any number, so only this bound refuses a padded
     * value; it is applied before the value is split, which the memory a megabyte costs shows.
     *
     * @return void
     */
    public function test_apply_bounds_the_input(): void {
        $cpf = ['999.999.999-99'];
        $fitted = ['masked' => '529.982.247-25', 'raw' => '52998224725'];

        $this->assertSame($fitted, mask::apply('529.982.247-25' . str_repeat(' ', 42), $cpf));
        $this->assertNull(mask::apply('529.982.247-25' . str_repeat(' ', 43), $cpf));
        // Bytes, not characters: 21 no-break spaces are 42 bytes, 22 are 44.
        $this->assertSame($fitted, mask::apply('529.982.247-25' . str_repeat("\u{a0}", 21), $cpf));
        $this->assertNull(mask::apply('529.982.247-25' . str_repeat("\u{a0}", 22), $cpf));

        $megabyte = '529' . str_repeat('.', 1024 * 1024) . '98224725';
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $this->assertNull(mask::apply($megabyte, $cpf));
        $this->assertLessThan(1024 * 1024, memory_get_peak_usage() - $before, 'The value is not split');
    }
}
