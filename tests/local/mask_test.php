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
                [' 55 99123 4567 ', $ddi, '+55 (55) 99123-4567', '55991234567'],
            'literal in the middle left out, a space in its place' => ['1 11', ['9199'], '1111', '111'],
            'part of the literals typed, with punctuation' => ['+5 (11) 99123-4567', $ddi, '+55 (11) 99123-4567', '11991234567'],
            'the long alternative, not a misread short one' => ['51991234567', $ddis, '+55 (51) 99123-4567', '51991234567'],
            'the same, typed without the prefix' => ['(51) 99123-4567', $ddis, '+55 (51) 99123-4567', '51991234567'],
            'the short alternative' => ['5132345678', $ddis, '+55 (51) 3234-5678', '5132345678'],
            'the short alternative typed whole' => ['+55 (31) 3234-5678', $ddis, '+55 (31) 3234-5678', '3132345678'],
            'alternatives that differ by the literal, typed whole' => ['0(11) 3333-4444', $zero, '0(11) 3333-4444', '1133334444'],
            'the same, typed whole with spaces' => ['0 11 3333 4444', $zero, '0(11) 3333-4444', '1133334444'],
            'the same, raw value of the long one' => ['01133334444', $zero, '0(01) 13333-4444', '01133334444'],
            'complete shape without punctuation' => ['0800123456', $toll, '0800123456', '123456'],
            'complete shape of the other alternative' => ['08-00123456', $toll, '08-00123456', '0800123456'],
            'part of the literals typed' => ['B12345', ['BR-99999'], 'BR-12345', '12345'],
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
