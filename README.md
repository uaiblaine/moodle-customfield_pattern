moodle-customfield_pattern
==========================

[![Moodle Plugin CI](https://github.com/uaiblaine/moodle-customfield_pattern/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/uaiblaine/moodle-customfield_pattern/actions/workflows/ci.yml?query=branch%3Amain)

A single-line custom field with an input mask and validation: CPF, CNPJ, CEP, Brazilian phone
numbers, or a mask and regular expression of your own.

The field works wherever core custom fields do (course custom fields, and any other component
that uses the core custom field API). It behaves like core's "Short text" field, adds a mask
that formats the value while the user types, and validates the value on the server before it
is stored. It owns no tables: values live in core's `customfield_data`.


Requirements
------------

- Moodle 5.3 (branch `MOODLE_503_STABLE`, which `main` follows; releases `v5.3-rN`). Other Moodle versions have
  their own branches: `MOODLE_501_STABLE` (5.1), `MOODLE_502_STABLE` (5.2) and `MOODLE_503_STABLE` (5.3).


Installation
------------

Install the plugin like any other plugin to folder `/customfield/field/pattern`.

See http://docs.moodle.org/en/Installing_plugins for details on installing Moodle plugins.

Nothing needs configuring after installation: the type "Pattern" appears in every custom field
area's "Add field" menu.


Usage
-----

### Settings of a field

- **Default value**, **Form input size**, **Maximum number of characters**: as in "Short text".
  The default value obeys the same rules as typed input.
- **Format** (preset):

  | Preset | Mask | Extra check |
  |---|---|---|
  | None | no mask | length and regex only |
  | CPF | `999.999.999-99` | check digits; repeated digits rejected |
  | CNPJ | `**.***.***/****-99` | check digits, numeric or alphanumeric |
  | CEP | `99999-999` | |
  | Phone (Brazil) | `(99) 9999-9999\|(99) 99999-9999` | |
  | Custom mask | the **Custom mask** setting | |

  CNPJ is alphanumeric since July 2026 (Receita Federal, IN RFB 2.229/2024): the first twelve
  positions take `0-9` and `A-Z`, the last two are numeric check digits computed by the classic
  mod-11 algorithm with each character valued as its ASCII code minus 48. Numeric CNPJs remain
  valid. Letters are converted to upper case.
- **Custom mask**, required when the format is Custom mask.
- **Regular expression** and **Regular expression error message**, both optional.
- **Store as**: formatted (`529.982.247-25`, the default) or typed characters only
  (`52998224725`). Values are always shown formatted.

### Mask syntax

| Character | Meaning |
|---|---|
| `9` | a digit |
| `A` | an ASCII letter, kept in the case typed |
| `*` | an ASCII letter or digit, letters converted to upper case |
| `\|` | separates alternative masks |
| anything else | a literal, inserted into the value |

There is no escape: `9`, `A`, `*` and `|` cannot be literals. With alternatives, the first
one that the letters and digits typed fill completely wins (`(99) 9999-9999|(99) 99999-9999` takes
ten or eleven digits, `AAA-9999|AAA9A99` both kinds of vehicle plate). Users may type the value with
or without the literals and with spaces; anything else is rejected. So is a value whose punctuation shows that
digits of a longer alternative are missing: `(5) 95523-4555` is not the number `(59) 5523-4555`.

A literal may be a letter or a digit, as in `+55 (99) 99999-9999`. A group of them may be typed or left out,
whole, also when the value begins with the same digits: `+55 (55) 99123-4567`, `(55) 99123-4567` and `55991234567`
are one number. **A value that leaves such literals out is accepted only when it cannot be read in another way**,
since digits that are missing would otherwise be made up for by the literals:

- its punctuation and spaces have to be where the mask has them, and nowhere else. `95/26` under `9999/26`,
  `+51 912 345 678`, a number of another country, and `(11) 9 9123-4567`, with a space the mask does not have, are refused;
- it must not read as a value with its literals typed and other characters missing. `+55 (11) 99123-45` is two
  digits short and not a number of area code 55. `55 99123 4567` may be a number of area code 55 or one without its
  area code: `(55) 99123-4567` says which. Under `5599999999999`, `55119912345` is two digits short; under `2026/999`,
  `202` is the beginning of the literals, and the number 202 has to be typed `2026/202`.

With all its literals typed a value may have any spaces and punctuation of the mask: `+55 11 9 9123-4567`. A value of
letters and digits only is read without the literals when it fills the mask that way, whatever punctuation is
missing from it (`9526` under `9999/26` is `9526/26`), so avoid alternatives that differ only by such a literal
(`0(99) 9999-9999|0(99) 99999-9999`): there `01133334444` can mean two numbers, and
`0(11) 3333-4444` has to be typed whole.

That holds for a value that arrives whole: pasted, filled in by the browser, uploaded or sent by a web
service. The form formats a pasted value when the field would accept it, and leaves any other as it is, to be refused
on save. **Typed key by key in the form, a value that begins with the same digit as the literal needs the
literal**: the formatter takes a first `5` for the 5 of `+55`, so a number of area code 51 has to be typed
from the `+55` on. Typed without it, it shows as another number (`+55 (19) ...`), which the field may accept.

**With "Store as" set to "Typed characters only", a mask with letters or digits as literals needs
punctuation.** What that field stores has no literals, so under `5599999999999` it has to take `55119912345` as a
whole value and cannot tell that two digits are missing. With `+55 (99) 99999-9999` a number typed in the form
keeps its punctuation, and a short one is refused. The literals before the first punctuation must also be fewer than
the characters to fill: under `2026/999` that field takes `202` as a whole value.

### Where values are and are not checked

| Path | Checked |
|---|---|
| The forms of the area that uses the field (course settings, for example) and the upload courses tool | yes, with the error under the field or in the tool's report |
| Callers that save without validating, such as the `core_course_create_courses` and `core_course_update_courses` web services | not reported: the call succeeds, but the field refuses to store a value the pattern rejects and keeps the one it had; with developer debugging on, the refusal is reported through `debugging()`. Uniqueness is not checked on these paths, as for every core field type |
| Restoring or copying a course | no: core writes the value from the backup as it is |

### Regular expression

Write the expression body only, without delimiters or flags. It is anchored at both ends
(`\A(?:...)\z`, flag `u`) and must match the whole value **as it is stored**, that is after
the mask is applied (with the literals, unless "Store as" is "Typed characters only"). An
expression that does not compile is refused on the settings form. When it does not match,
the field shows the configured error message, or a generic one.

The expression is set by an administrator but runs on what users type, so its run is bounded:
it is evaluated with PCRE's match limit lowered to 100,000 and the JIT off, and a value it cannot
answer for within that bound is refused with "The value could not be checked against the
pattern." rather than the error message. The settings form refuses an expression longer than 512
characters, and one that already gives up on a probe value (64 letters followed by `!`, the shape
that makes nested repetitions such as `(a+)+` explode); that probe is a smoke test, not a proof,
so keep expressions free of nested repetitions.

### For developers

`\customfield_pattern\api` is the public API for components that keep values outside
`customfield_data`, such as a profile field with several columns or an application form. Every
function is a pure function of a configuration array and its argument; the field type itself goes
through the same functions, so the same configuration accepts, stores and shows the same values
everywhere.

The configuration is an array of strings, every key optional; unknown keys are ignored, so it can
sit beside the consumer's own settings:

| Key | Values |
|---|---|
| `preset` | `none` (default), `cpf`, `cnpj`, `cep`, `phone_br`, `custom` |
| `mask` | the mask when `preset` is `custom` (see "Mask syntax"); ignored otherwise |
| `regex` | optional expression body, anchored, matched against the stored value |
| `regexerror` | optional message for a value the regex rejects |
| `storeformat` | `masked` (default) or `raw` |
| `maxlength` | optional, the longest stored value |

```php
use customfield_pattern\api;

api::CONFIG_VERSION;                                // 1; raised only when a key changes meaning.
api::config_errors(array $config): array;           // ['mask' => 'message', ...]; empty when valid.
api::validate(array $config, string $value): ?string;   // Null when valid, else the message (HTML-safe).
api::normalise(array $config, string $raw): string;     // The value as it would be stored.
api::format(array $config, string $stored): string;     // Plain text, mask restored; escape it.
api::presets(): array;                              // Preset => localised name.
api::masks(array $config): array;                   // The alternative masks in force.
api::input_attributes(array $config): array;        // Attributes of the text input (mask, placeholder, ...).
api::element_type(array $config): string;           // The formslib element type to add the input as.
api::js_init(): void;                               // Load the typing formatter, once per page.
```

A consumer validates typed input with `validate()`, stores `normalise()`'s result, shows
`format()`'s result escaped, adds its text inputs as `element_type()` with `input_attributes()` and calls
`js_init()` while rendering the page or the modal form: the formatter listens on the document, so
inputs the consumer's JavaScript adds later are formatted too. Check whether a stored value is
unique on the normalised value. Install-time checks such as
`class_exists('\customfield_pattern\api')` let a consumer treat this plugin as optional.

The field controller keeps a value API of its own for consumers that hold one
(`normalise_value()`, `validate_value()`, `format_for_display()`, `get_masks()`); it delegates
to `api` with the field's saved configuration.


Settings and capabilities
-------------------------

The plugin has no site settings and defines no capabilities. Each field is configured on its own
settings form (see "Settings of a field"), and who may create, edit or fill a field is decided by
the custom field area that uses it (for course custom fields, core's
`moodle/course:configurecustomfields` and `moodle/course:changelockedcustomfields`).


Data stored
-----------

The plugin owns no database tables and stores no personal data of its own. It uses two core
tables, through core's custom field API:

- `customfield_field`: the field's settings (`configdata`: format, mask, regular expression,
  storage format and lengths), kept until an administrator deletes the field.
- `config_plugins`: for a field with values left in an earlier shape, the format, mask and storage format they may have
  been stored under (`earliersettings_<field id>`), kept until no such value is left or the field is deleted.
- `customfield_data`: one value per field and instance (for course custom fields, per course), in
  `charvalue`, as stored by "Store as". Core removes the values with the field or with the
  instance they belong to (a course, for example).

Changing a field's format, mask, regular expression, maximum length or "Store as" queues an adhoc task
that rewrites the field's stored values in the new shape on the next cron run, so that uniqueness and
the My courses grouping keep comparing one shape.

A value carries no mark of the settings it was stored under, so the task remembers the earlier settings that some value
may still be in the shape of. It rewrites a value in two cases:

- only the punctuation between its groups of letters and digits changes (`2026/0123` becomes `2026-0123`);
- it is exactly what some of those settings store, as "Store as" said, all of them lead to the same new value, upper or lower
  case aside (`abc-1234`, stored under `AAA-9999`, becomes `ABC-1234` under `***-9999`), and people still see the same value.

So a value that a wrong setting rejects is rewritten once the setting is corrected. Any other value is left as it is: one the
new settings reject, one a user saves while the task runs, one no remembered settings store, and one they do not agree on
(`06245022464`, stored under `09999999999`, is not taken for a number typed under `(99) 99999-9999`).

**Letters and digits of the mask itself are put in or taken out of the stored values, never replaced.** After `2026/9999`
became `2027/9999`, `2026/0123` stays as it is, and so does `+55 (11) 99123-4567` after the country code of the mask changed. The
new mask rejects such a value: it is still shown, but the next save of its form asks for another. To keep the earlier values
valid, add the new mask as an alternative (`2027/9999|2026/9999`) instead of replacing the old one. With "Store as" set to "Typed
characters only" the letters and digits of the mask are not stored, so every value is shown with the new ones at once: create
another field instead of changing the year or the prefix of such a mask.

Earlier settings are forgotten once their values belong to the current ones. A value does when both read the same
characters in it, and also when the current mask shows it unchanged and takes all its letters and digits for typed
characters. So widening a mask redefines its values: once cron has run after `2026/9999` became `9999/9999`,
`2026/0123` holds the characters `20260123`, and the next change of the punctuation or of "Store as" rewrites it like any other.

Every value the new settings accept is left as it is when the format is changed to
"None": a field that stored typed characters only then shows them without punctuation. When the format was "None" before,
a value no earlier mask stored is read as if it were typed under the new mask now: `529 982 247 25` and `529982247-25` both become
`529.982.247-25` under CPF. Saving the form with a value nobody touched does not rewrite it either.

Settings changed under a version older than 2026100501 are not remembered: "Troubleshooting" says how to repair the
values they left.

Like core's "Short text" field, its privacy provider is a `null_provider` that also implements
core's `customfield_provider`: when the component that owns a custom field area exports a user's
data through `core_customfield\privacy\provider`, each value of this type is exported as it is
shown, with its mask restored; deletion is done by core, and the plugin keeps no files or other
rows that would need deleting with it.


Translations
------------

The English strings and the Brazilian Portuguese translation (`lang/pt_br`) are maintained in
this repository and ship in its downloads and release zips. The package in the Moodle plugins
directory carries English only, as the directory requires; sites that install from there get the
translation through [AMOS](https://lang.moodle.org/).


Troubleshooting
---------------

- **The mask does not format while typing**: the AMD build is missing or stale; the server
  still normalises and validates the value on save.
- **A value stored under an earlier mask shows unformatted**: after a change of settings an adhoc task rewrites the
  stored values that the new settings accept (run cron, or `admin/cli/adhoc_task.php --execute`). When a setting was
  wrong, correct it and run cron again. A value still shown without its format has to be typed again, with its punctuation.
- **Values keep an earlier shape after a mask changed twice before cron ran**: the masks may read different characters
  in them. Go back to the mask that shows them right, run cron, change the mask again and run cron.
- **Values keep an earlier shape after letters or digits of the mask became characters to type and "Store as" changed in the
  same save** (`2026/9999` to `9999/9999`, stored as typed characters only from then on): the earlier mask does not read enough
  characters in them, and a unique field accepts them again in the new shape. Change "Store as" back, run cron, change it again
  and run cron. Better, save the two changes one at a time, with a cron run in between.
- **Two courses hold the same unique value in different shapes**: the settings were changed under a
  version that did not rewrite or remember stored values. Change "Store as", save, change it back and save, then
  run cron. Typing the value again is not enough: the form shows it as it already is, and nothing is saved. Do not do this
  on a field whose mask changed under such a version, letters and digits included, before the values stored under
  the earlier mask are corrected: they could be rewritten as other values.


License
-------

This plugin is licensed under the [GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html).
The full text ships in `LICENSE` and `COPYING.txt`.

Copyright: 2026 Anderson Blaine
