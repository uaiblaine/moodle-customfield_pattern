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

/**
 * Formats a pattern custom field while the user types.
 *
 * Inputs opt in with a data-customfield-pattern-mask attribute holding the masks, separated by |.
 * The listener sits on the document, so inputs a modal dynamic form renders later are covered too.
 * This is a typing aid only: it drops what does not fit, while the server-side
 * customfield_pattern\local\mask::apply() is strict and decides what is stored. Keep the token
 * classes of the two in step, and the readings of a value that arrives whole (fitComplete()), which
 * is left as it is when the server would refuse it.
 *
 * @module     customfield_pattern/mask
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTOR = '[data-customfield-pattern-mask]';
const SEPARATOR = '|';

/** @type {boolean} Whether the document listener is in place. */
let initialised = false;

/**
 * Whether a mask character is a token.
 *
 * @param {string} char One mask character.
 * @returns {boolean}
 */
const isToken = (char) => char === '9' || char === 'A' || char === '*';

/**
 * Whether a typed character fits a token.
 *
 * @param {string} token One of 9, A and *.
 * @param {string} char One typed character.
 * @returns {boolean}
 */
const fits = (token, char) => {
    if (token === '9') {
        return /^[0-9]$/.test(char);
    }
    if (token === 'A') {
        return /^[A-Za-z]$/.test(char);
    }
    return /^[0-9A-Za-z]$/.test(char);
};

/**
 * Whether a character can fill a token at all (an ASCII letter or digit).
 *
 * @param {string} char One character.
 * @returns {boolean}
 */
const isTyped = (char) => /^[0-9A-Za-z]$/.test(char);

/**
 * Number of tokens in a mask.
 *
 * @param {string} mask One alternative mask.
 * @returns {number}
 */
const tokenCount = (mask) => Array.from(mask).filter(isToken).length;

/**
 * Format typed characters into a mask, leniently.
 *
 * Characters that do not fit their token are dropped, literals are written only while more
 * typed characters follow, and whatever exceeds the mask is cut.
 *
 * @param {string[]} chars The typed letters and digits, in order.
 * @param {string} mask One alternative mask.
 * @returns {{output: string, prefix: number, kept: number}} The formatted value, how many characters
 *     were taken before the first one that did not fit, and how many were taken in all.
 */
const format = (chars, mask) => {
    let output = '';
    let position = 0;
    let kept = 0;
    let prefix = -1;
    for (const maskChar of Array.from(mask)) {
        if (position >= chars.length) {
            break;
        }
        if (isToken(maskChar)) {
            while (position < chars.length && !fits(maskChar, chars[position])) {
                prefix = prefix < 0 ? kept : prefix;
                position++;
            }
            if (position >= chars.length) {
                break;
            }
            output += maskChar === '*' ? chars[position].toUpperCase() : chars[position];
            position++;
            kept++;
        } else {
            output += maskChar;
            if (chars[position].toUpperCase() === maskChar.toUpperCase()) {
                // An alphanumeric literal typed along with the data.
                position++;
                kept++;
            }
        }
    }
    return {output, prefix: prefix < 0 ? kept : prefix, kept};
};

/**
 * Format typed characters into the alternative that loses least of them.
 *
 * The alternative that takes the longest run of what was typed from its start wins, then the one
 * that keeps most characters, then the shortest: AAA-9999|AAA9A99 changes to the second one at the
 * letter after ABC1, and a mistyped character is dropped without the ones before it.
 *
 * @param {string[]} chars The typed letters and digits, in order.
 * @param {string[]} masks The alternatives.
 * @returns {string}
 */
const formatTyped = (chars, masks) => masks.slice()
    .sort((a, b) => tokenCount(a) - tokenCount(b))
    .map((mask) => format(chars, mask))
    .reduce((best, candidate) => {
        const better = candidate.prefix > best.prefix ||
            (candidate.prefix === best.prefix && candidate.kept > best.kept);
        return better ? candidate : best;
    })
    .output;

/**
 * The other characters typed before each letter or digit of a value, and after the last one.
 *
 * @param {string} value The value.
 * @returns {string[][]} One list per position.
 */
const gapsOf = (value) => Array.from(value).reduce((gaps, char) => {
    if (isTyped(char)) {
        gaps.push([]);
    } else {
        gaps[gaps.length - 1].push(char);
    }
    return gaps;
}, [[]]);

/**
 * Whether what was typed between two letters or digits is what the mask has there, or part of it.
 *
 * @param {string[]} typed The characters typed there, neither letters nor digits.
 * @param {string[]} punctuation The mask's literals there that are neither, in order.
 * @param {boolean} blankFits Whether a blank may stand there.
 * @returns {boolean}
 */
const punctuationFits = (typed, punctuation, blankFits) => {
    let from = 0;
    return typed.every((char) => {
        if (/^\s$/.test(char)) {
            return blankFits;
        }
        from = punctuation.indexOf(char, from) + 1;
        return from > 0;
    });
};

/**
 * One alternative as the units a value is read by: a token, or a run of literals that are letters or digits.
 *
 * @param {string} mask One alternative mask.
 * @returns {{text: string, token: boolean, punctuation: string[]}[]} The punctuation is what the mask has before
 *     the unit. The last unit has an empty text, and the punctuation at the end.
 */
const unitsOf = (mask) => Array.from(mask.matchAll(/([^0-9A-Za-z*]*)([9A*]|[0-8B-Za-z]+|$)/gu))
    .map(([, punctuation, text]) => ({text, token: text === '' || isToken(text), punctuation: Array.from(punctuation)}));

/**
 * Whether the letters and digits of a value have nothing between them from one position on.
 *
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {number} position The first position.
 * @param {number} width How many letters and digits.
 * @returns {boolean}
 */
const areTogether = (gaps, position, width) => gaps.slice(position + 1, position + width).every((gap) => gap.length === 0);

/**
 * Fill one alternative with the letters and digits of a value, all of them and every token.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {Object[]} units What {@see unitsOf} returns for the alternative.
 * @param {boolean} literalsTyped Whether a run of literals the value has in its place is the literals; otherwise every
 *     one is read as left out.
 * @returns {Object|null} Null when it does not fill, else the masked value, whether each character fills a token
 *     (taken), whether a run of literals was typed and was left out, and whether the punctuation agrees.
 */
const fill = (chars, gaps, units, literalsTyped) => {
    const filled = {masked: '', taken: [], typed: false, leftOut: false, agrees: true};
    let punctuation = [];
    let blankFits = true;
    for (const unit of units) {
        const position = filled.taken.length;
        const width = unit.text.length;
        punctuation = punctuation.concat(unit.punctuation);
        filled.masked += unit.punctuation.join('');
        if (width === 0) {
            break;
        }
        const typed = chars.slice(position, position + width).join('');
        if (unit.token) {
            if (position >= chars.length || !fits(unit.text, typed)) {
                return null;
            }
            filled.masked += unit.text === '*' ? typed.toUpperCase() : typed;
        } else {
            filled.masked += unit.text;
            if (!literalsTyped || typed.toUpperCase() !== unit.text.toUpperCase() || !areTogether(gaps, position, width)) {
                // What stands before the literals goes with them.
                filled.leftOut = true;
                punctuation = [];
                blankFits = true;
                continue;
            }
            filled.typed = true;
        }
        filled.agrees = filled.agrees &&
            punctuationFits(gaps[position], punctuation, blankFits || punctuation.length > 0);
        filled.taken.push(...Array(width).fill(unit.token));
        punctuation = [];
        blankFits = false;
    }
    if (filled.taken.length !== chars.length) {
        return null;
    }
    filled.agrees = filled.agrees && punctuationFits(gaps[chars.length], punctuation, true);
    return filled;
};

/**
 * How many characters of a value one unit of an alternative takes from a position on.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {Object} unit One of the units {@see unitsOf} returns.
 * @param {number} position The position.
 * @param {boolean} begins Whether the value may stop inside a run of literals.
 * @returns {number} 0 when it takes none.
 */
const widthOf = (chars, gaps, unit, position, begins) => {
    const typed = chars.slice(position, position + unit.text.length).join('').toUpperCase();
    const literals = unit.text.toUpperCase();
    const matches = unit.token ? fits(unit.text, typed) : typed === literals || (begins && literals.startsWith(typed));
    return matches && areTogether(gaps, position, typed.length) ? typed.length : 0;
};

/**
 * Whether a value can also be read with literals among the characters a reading took for tokens.
 *
 * Tokens may lack their character here, anywhere, and runs of literals may be left out. What was typed between two
 * characters has to separate them where the alternative does, and only there. A value that stops inside a run of
 * literals, with nothing missing before it, has its first ones.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {Object[]} units What {@see unitsOf} returns for the alternative.
 * @param {boolean[]|null} taken Whether the reading in question took each character for a token; null when it is enough
 *     that the value can be read with characters missing.
 * @param {boolean} unseparated Whether characters typed together may stand apart in the alternative.
 * @returns {boolean}
 */
const readsOtherwise = (chars, gaps, units, taken, unseparated) => {
    const separators = gaps.map((gap) => gap.filter((char) => !/^\s$/.test(char)));
    let room = units.reduce((sum, unit) => sum + unit.text.length, 0);
    // The readings so far, which all go through the units together: the next character; how many of the separators before
    // it the alternative had; whether it had any, which a blank may stand for; whether a unit was passed over; and
    // whether a character taken for a token is a literal.
    let readings = [[0, 0, true, false, taken === null]];
    for (const unit of units) {
        const next = new Map();
        room -= unit.text.length;
        for (const [position, before, wasApart, passed, found] of readings) {
            const gap = gaps[position];
            const matched = unit.punctuation.reduce((sum, char) => sum + (char === separators[position][sum] ? 1 : 0), before);
            const apart = wasApart || unit.punctuation.length > 0;
            const allMatched = matched === separators[position].length;
            const rest = chars.length - position;
            if (unit.text === '' && rest === 0 && allMatched && found) {
                return true;
            }
            if (rest <= room) {
                const over = [position, matched, apart, true, found];
                next.set(over.join(' '), over);
            }
            const separated = gap.length === 0 ? !apart || position === 0 || unseparated
                : allMatched && (apart || separators[position].length === gap.length);
            const width = separated ? widthOf(chars, gaps, unit, position, !passed) : 0;
            if (width > 0) {
                const literal = !unit.token && taken !== null && taken.slice(position, position + width).includes(true);
                const used = [position + width, 0, false, passed, found || literal];
                next.set(used.join(' '), used);
            }
        }
        readings = next.values();
    }
    return false;
};

/**
 * Fit a value that arrived whole into the alternative the server would choose.
 *
 * The readings and their order are those of customfield_pattern\local\mask::apply(), which explains them.
 *
 * A field that stores the typed characters only reads a value such as 55119912345 under 5599999999999 as one
 * it stored. Here it stays as it is, which that field accepts and the others refuse as too short.
 *
 * @param {string} value The value of the input, trimmed.
 * @param {string[]} masks The alternatives, in the order they are configured.
 * @returns {string|null} The masked value, null when the server would refuse the value.
 */
const fitComplete = (value, masks) => {
    const alternatives = masks.map(unitsOf);
    const units = alternatives.flat();
    const chars = Array.from(value).filter(isTyped);
    const gaps = gapsOf(value);
    const droppable = units.flatMap((unit) => unit.punctuation);
    if (gaps.flat().some((char) => !/^\s$/.test(char) && !droppable.includes(char))) {
        return null;
    }

    const typedWhole = alternatives.map((alternative) => fill(chars, gaps, alternative, true));
    const complete = typedWhole.find((filled) => filled !== null && filled.masked.toUpperCase() === value.toUpperCase());
    if (complete !== undefined) {
        return complete.masked;
    }

    const firstFit = (literalsTyped) => alternatives
        .map((alternative) => fill(chars, gaps, alternative, literalsTyped))
        .find((filled) => {
            if (filled === null || !filled.agrees) {
                return false;
            }
            const unseparated = filled.typed && gaps.flat().length === 0;
            return !alternatives.some((other) => readsOtherwise(chars, gaps, other, filled.taken, unseparated));
        });
    const isLacking = () => alternatives.some((other) => readsOtherwise(chars, gaps, other, null, false));
    const literals = units.some((unit) => !unit.token);
    const bare = gaps.flat().length === 0 ? firstFit(false) : undefined;
    if (bare !== undefined) {
        return bare.masked;
    }
    const known = typedWhole.find((filled) => filled !== null && !filled.leftOut && (filled.typed || !literals));
    if (known !== undefined) {
        return !known.agrees && isLacking() ? null : known.masked;
    }
    const fitted = firstFit(true) || firstFit(false);
    return fitted === undefined ? null : fitted.masked;
};

/**
 * Caret position just after the given number of letters and digits.
 *
 * @param {string} value The formatted value.
 * @param {number} count Letters and digits that precede the caret.
 * @returns {number}
 */
const caretAfter = (value, count) => {
    if (count === 0) {
        return 0;
    }
    let seen = 0;
    for (let index = 0; index < value.length; index++) {
        if (isTyped(value[index])) {
            seen++;
            if (seen === count) {
                return index + 1;
            }
        }
    }
    return value.length;
};

/**
 * Reformat one input after the user typed or pasted into it.
 *
 * A value that arrived whole and that the server would refuse stays as it arrived, for the server to refuse: dropping
 * what does not fit would make another value of it.
 *
 * @param {HTMLInputElement} input The input.
 * @param {boolean} whole Whether the value arrived whole instead of being typed.
 */
const applyMask = (input, whole) => {
    const masks = input.dataset.customfieldPatternMask
        .split(SEPARATOR)
        .map((mask) => mask.trim())
        .filter((mask) => mask !== '');
    if (masks.length === 0) {
        return;
    }
    const oldValue = input.value;
    const caret = input.selectionStart === null ? oldValue.length : input.selectionStart;
    const caretAtEnd = caret >= oldValue.length;
    const typedBeforeCaret = Array.from(oldValue.slice(0, caret)).filter(isTyped).length;

    const newValue = whole
        ? fitComplete(oldValue.trim(), masks)
        : formatTyped(Array.from(oldValue).filter(isTyped), masks);
    if (newValue === null || newValue === oldValue) {
        return;
    }
    input.value = newValue;

    if (document.activeElement === input) {
        const position = caretAtEnd ? newValue.length : caretAfter(newValue, typedBeforeCaret);
        input.setSelectionRange(position, position);
    }
};

/**
 * Whether an input event only took characters away.
 *
 * What a deletion leaves is not formatted: the mask would put its literals back, so that Delete at the start of
 * `+55 (11) 99123` took nothing away, and would move the characters after a gap. The next key formats the value.
 *
 * @param {InputEvent} event The event.
 * @returns {boolean}
 */
const isDeletion = (event) => /^delete/.test(event.inputType || '');

/**
 * Whether an input event is one step of typing: a key, a composition, an undo.
 *
 * Anything else puts a whole value in the input: a paste, a drop, a replacement, and the browser's or a
 * password manager's autofill, whose event often names no type at all.
 *
 * @param {InputEvent} event The event.
 * @returns {boolean}
 */
const isTyping = (event) => /^(insert(Text|CompositionText|FromComposition)$|history)/.test(event.inputType || '');

/**
 * Handle an input event anywhere in the document.
 *
 * @param {InputEvent} event The event.
 */
const handleInput = (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(SELECTOR) || event.isComposing || isDeletion(event)) {
        return;
    }
    applyMask(input, !isTyping(event));
};

/**
 * Let a pasted or dropped value arrive whole: the browser cuts it to the input's maxlength before the input event.
 *
 * A value one digit too long would lose that digit and be accepted. The limit is back once the value is in.
 *
 * @param {Event} event The paste or drop event.
 */
const handleArrival = (event) => {
    const input = event.target;
    const limit = input instanceof HTMLInputElement && input.matches(SELECTOR) ? input.getAttribute('maxlength') : null;
    if (limit === null) {
        return;
    }
    input.removeAttribute('maxlength');
    window.setTimeout(() => input.setAttribute('maxlength', limit), 0);
};

/**
 * Start formatting every masked input, present and future. Safe to call more than once.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;
    document.addEventListener('input', handleInput);
    document.addEventListener('paste', handleArrival);
    document.addEventListener('drop', handleArrival);
};
