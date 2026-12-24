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
 * classes of the two in step, and the readings of a value that arrives whole (fitComplete()).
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
 * Whether a value is the beginning of a longer one, with the literals of the mask in their places.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {string} mask One alternative mask.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @returns {boolean}
 */
const isUnfinished = (chars, mask, gaps) => {
    let position = 0;
    let literals = 0;
    let punctuation = [];
    for (const maskChar of Array.from(mask)) {
        if (position === chars.length) {
            break;
        }
        const token = isToken(maskChar);
        if (!token && !isTyped(maskChar)) {
            punctuation.push(maskChar);
            continue;
        }
        const matches = token ? fits(maskChar, chars[position])
            : maskChar.toUpperCase() === chars[position].toUpperCase();
        const separated = position === 0 || (punctuation.length === 0) === (gaps[position].length === 0);
        if (!matches || !separated || !punctuationFits(gaps[position], punctuation, true)) {
            return false;
        }
        literals += token ? 0 : 1;
        punctuation = [];
        position++;
    }
    return literals > 0;
};

/**
 * Whether a value stops inside a run of literals: from a position on it is the first ones.
 *
 * They have to be together, and not separated from what is before them where the mask has nothing.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {number} position Position in them where the run would begin.
 * @param {string} run The literals, letters and digits.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {string[]} punctuation The mask's literals right before the run that are neither letters nor digits.
 * @returns {boolean}
 */
const endsInRun = (chars, position, run, gaps, punctuation) =>
    run.toUpperCase().startsWith(chars.slice(position).join('').toUpperCase()) &&
        gaps.slice(position + 1, chars.length).every((gap) => gap.length === 0) &&
        punctuationFits(gaps[position], punctuation, position === 0 || punctuation.length > 0);

/**
 * Fit a complete value into one alternative, strictly.
 *
 * @param {string[]} chars The letters and digits of the value, in order.
 * @param {string} mask One alternative mask.
 * @param {string[][]} gaps What {@see gapsOf} returns for the value.
 * @param {boolean} byRun Whether to take a run of alphanumeric literals the value has in its place for the
 *     literals, instead of reading them all as left out. Where the value has only the first character of the run,
 *     and wherever they are read as left out, the punctuation of the value has to agree.
 * @returns {string|null} The masked value, null when the value does not fill the mask exactly.
 */
const fitWhole = (chars, mask, gaps, byRun) => {
    if (!byRun && isUnfinished(chars, mask, gaps)) {
        return null;
    }
    let guessed = !byRun;
    let output = '';
    let position = 0;
    let punctuation = [];
    let blankFits = true;
    // Tokens one by one, literals by runs of letters and digits.
    for (const part of mask.match(/[9A*]|[0-8B-Za-z]+|[^0-9A-Za-z*]/gu)) {
        if (isToken(part)) {
            if (position >= chars.length || !fits(part, chars[position]) ||
                    (guessed && !punctuationFits(gaps[position], punctuation, blankFits))) {
                return null;
            }
            output += part === '*' ? chars[position].toUpperCase() : chars[position];
            position++;
            punctuation = [];
            blankFits = false;
            continue;
        }
        output += part;
        blankFits = true;
        if (!isTyped(part[0])) {
            punctuation.push(part);
            continue;
        }
        const typed = chars.slice(position, position + part.length).join('').toUpperCase();
        if (byRun && typed === part.toUpperCase()) {
            position += part.length;
        } else if (byRun && typed[0] === part[0].toUpperCase()) {
            if (endsInRun(chars, position, part, gaps, punctuation)) {
                return null;
            }
            guessed = true;
        }
        punctuation = [];
    }
    if (position !== chars.length || (guessed && !punctuationFits(gaps[position], punctuation, true))) {
        return null;
    }
    return output;
};

/**
 * Fit a value that arrived whole into the alternative the server would choose.
 *
 * The lenient formatting takes a leading 5 for the literal of +55 (99) 99999-9999, which is right
 * while the user types the prefix and loses a digit of a pasted 51991234567.
 *
 * A field that stores the typed characters only reads a value such as 55119912345 under 5599999999999 as one
 * it stored. Here it stays as it is, which that field accepts and the others refuse as too short.
 *
 * @param {string} value The value of the input, trimmed.
 * @param {string[]} chars Its letters and digits, in order.
 * @param {string[]} masks The alternatives, in the order they are configured.
 * @returns {string|null} The masked value, null when no alternative is filled exactly.
 */
const fitComplete = (value, chars, masks) => {
    const gaps = gapsOf(value);
    const complete = masks.map((mask) => fitWhole(chars, mask, gaps, true))
        .find((fitted) => fitted !== null && fitted.toUpperCase() === value.toUpperCase());
    if (complete !== undefined) {
        return complete;
    }

    // Letters and digits only: they are the characters of the tokens when they fill them.
    const readings = chars.length === value.length ? [false, true] : [true, false];
    for (const byRun of readings) {
        for (const mask of masks) {
            const fitted = fitWhole(chars, mask, gaps, byRun);
            if (fitted !== null) {
                return fitted;
            }
        }
    }
    return null;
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
 * Reformat one input after the user typed, deleted or pasted into it.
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

    const chars = Array.from(oldValue).filter(isTyped);
    const fitted = whole ? fitComplete(oldValue.trim(), chars, masks) : null;
    const newValue = fitted === null ? formatTyped(chars, masks) : fitted;
    if (newValue === oldValue) {
        return;
    }
    input.value = newValue;

    if (document.activeElement === input) {
        const position = caretAtEnd ? newValue.length : caretAfter(newValue, typedBeforeCaret);
        input.setSelectionRange(position, position);
    }
};

/**
 * Whether an input event is one step of typing: a key, a composition, a deletion, an undo.
 *
 * Anything else puts a whole value in the input: a paste, a drop, a replacement, and the browser's or a
 * password manager's autofill, whose event often names no type at all.
 *
 * @param {InputEvent} event The event.
 * @returns {boolean}
 */
const isTyping = (event) => /^(insert(Text|CompositionText|FromComposition)$|delete|history)/.test(event.inputType || '');

/**
 * Handle an input event anywhere in the document.
 *
 * @param {InputEvent} event The event.
 */
const handleInput = (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches(SELECTOR) || event.isComposing) {
        return;
    }
    applyMask(input, !isTyping(event));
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
};
