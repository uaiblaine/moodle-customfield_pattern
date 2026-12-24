# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## Unreleased

### Fixed

- **A value that begins with the same digits as the mask's own literals is read back.** With
  `+55 (99) 99999-9999` stored as typed characters only, a number of area code 51 or 55 lost its first
  digits to the mask's `+55`: it was shown without the mask, could not be saved again and was dropped by an
  upload, or, with a second alternative, was shown and stored as another number. Stored values are now read
  as the characters of the mask's tokens first, values that arrive whole (pasted, uploaded, sent by
  a web service) may leave such literals out (`(51) 99123-4567`), and a value with the complete shape of an
  alternative always takes that one. "Mask syntax" in the README has the rules. A number that was already stored wrong
  cannot be told apart and has to be corrected by hand.
- **A value with characters missing is no longer completed with the literals of the mask.** `95/26` under `9999/26` was
  stored as `9526/26`, and `+34 612 345 678`, a number of another country, as `+55 (34) 61234-5678`. A value that leaves out
  literals that are letters or digits now has to have its punctuation and spaces where the mask has them, and is refused
  when it can also be read with those literals typed and other characters missing (`55119912345` under `5599999999999`, `202`
  under `2026/999`). A field that stores the typed characters only takes these last two, which may be values it stored.
  Refused as well, and accepted before: a value with part of such literals (`+5 (11) 99123-4567`), one without them and with
  a space the mask does not have (`(11) 9 9123-4567` under `+55 (99) 99999-9999`), and one whose punctuation shows that
  digits of a longer alternative are missing (`(5) 95523-4555` under the Brazilian phone format).
- **The typing formatter no longer deletes what another alternative takes.** With alternatives that differ in letters and
  digits (`AAA-9999|AAA9A99`) it chose one by the number of characters alone and deleted what did not fit, so
  `ABC1D23` could not be typed. It now takes the alternative that keeps what was typed, and reads a value that
  arrives whole, pasted or filled in by the browser, as the server does. One the server would refuse stays as it
  arrived, one digit too long included, instead of becoming another number that is accepted. Typed key by key, a value that begins with
  the same digit as a literal of the mask (`+55`) still has to be typed with the literal. The help of
  "Custom mask" says which alternative is used.
- **Changing a field's format, mask, regular expression, length or "Store as" rewrites its stored values** in the
  new shape, in an adhoc task on the next cron run, as the Pattern profile field already did. Before this a unique
  field accepted again a value stored in the earlier shape, and the My courses grouping showed one group per shape.
  A value is rewritten only when nothing people see in it changes but what stands between its letters and digits: a year, a
  prefix or any other letter or digit of a mask is never put into, taken out of or replaced in a stored value. A value that the
  new mask reads otherwise or rejects keeps its old shape, and a unique field can then accept the same number written in
  the new one: for a new year, add the new mask beside the old one (`2027/9999|2026/9999`). Changing the settings back brings the
  rewritten values back. Text typed while the format was "None" gets the punctuation of the new mask; every value stays when the
  format is changed to "None", and a value saved while the task runs is kept.
- **A value left in an earlier shape is no longer shown as another one.** With "Typed characters only", `0(62) 4502-2464`, stored
  under another mask, was shown as `(06) 24502-2464` by the Brazilian phone format, and the next change of settings would have stored
  that number. A value with punctuation of its own is now shown as stored wherever the mask would group it in another way or add
  letters or digits to it. `api::format()` does so for every consumer.
- **Saving a form does not rewrite a value nobody touched**, which the current mask could read as another one when it was
  stored under an earlier mask.
- **A value the pattern rejects is no longer stored by callers that do not validate**, such as the
  `core_course_create_courses` and `core_course_update_courses` web services. The field keeps the value it had and
  reports the refusal through `debugging()` at developer level; before this the next person to save the course form
  was stopped by it.

### Changed

- One branch per Moodle version: `MOODLE_501_STABLE`, `MOODLE_502_STABLE` and `MOODLE_503_STABLE`
  (`main`). This branch supports Moodle 5.3 only and numbers its versions from 2026100500; a site that
  installed a development build (2026110300) must set the plugin's version row below 2026100500 before
  upgrading.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

### Added

- **Plugins directory readiness.** The package carries a `LICENSE` file (the GPL v3 text, a copy
  of `COPYING.txt`), and `tests/marketplace_readiness_test.php` pins the directory's submission
  guidelines that no other gate reads: licence files shipped, English-only package, data-only
  lang files, a README naming every table, capability and dependency, plugin-scoped settings and
  CSS, boilerplate and copyright, and privacy cover of core rows stamped with the component.
- README sections "Settings and capabilities", "Data stored" (the two core tables the field uses,
  and what a data request exports) and "Translations".
- **A public API, `\customfield_pattern\api`, for consumers that keep values outside
  `customfield_data`**: configuration checks (`config_errors()`), `validate()`, `normalise()`,
  `format()`, `rewrite()` (a stored value after a change of settings), `presets()`, `masks()`, `input_attributes()`, `element_type()` (the formslib
  element a value is typed into, the masked one registered when a mask applies) and `js_init()`,
  each a function of a documented configuration array, versioned by `api::CONFIG_VERSION`. The
  field controller's configuration validation, its value API and the data controller's input go
  through it, so there is one implementation of every rule.
- The configuration form refuses an unknown format or storage format.

### Changed

- **`lang/pt_br` leaves the release package**: the plugins directory accepts only English strings,
  so the Brazilian Portuguese translation stays in the repository and reaches sites through AMOS.

### Security

- **The regular expression runs bounded.** An administrator's expression runs on user input, so it
  is evaluated with a lowered PCRE match limit (100,000) and the JIT off, both restored after the
  call; an expression that cannot answer within that bound refuses the value with "The value could
  not be checked against the pattern." instead of reading as a mismatch. The settings refuse an
  expression longer than 512 characters, or one that already gives up on a probe value (a smoke
  test for catastrophic backtracking such as `(a+)+$`).
- **Typed input is bounded before it is fitted into a mask.** Whitespace and the mask's literals
  are dropped in any number, so a request of megabytes was split into one string per character
  (about 50 bytes of memory each) only to be reduced to a valid value. A value longer than four
  bytes per character of the longest mask alternative now fits no mask and is refused.
- The settings refuse a custom mask longer than 512 characters, every alternative counted.

### Fixed

- **A value of only spaces no longer fails a unique field on MySQL or MariaDB.** It was checked
  for uniqueness as typed, and their PAD SPACE collations compare it equal to every other empty
  value; it is now validated as the empty value it is stored as.
- **Values in the My courses custom field grouping are formatted in the field's configuration
  context**, not in whatever context the page has.
- **The mask now works in a modal form**, such as enrol_apply's application form. A dynamic form
  is defined first and rendered inside a fresh JavaScript requirements manager, so the mask
  module, required while the form was being defined, was lost and the field accepted any text.
  A masked input is now its own form element and asks for the module when it is rendered.
- **Editing a saved field shows its saved Format and Store as.** Both selects had an
  unconditional default that outranked the saved configuration, so every saved field reopened as
  "None" / "Masked" (and saving it again would have overwritten the real setting).

### Added

- Pattern custom field type: a single-line text field with presets for CPF, CNPJ (numeric and
  alphanumeric), CEP and Brazilian phone numbers, custom masks with alternatives, an optional
  anchored regular expression with its own error message, and masked or raw storage.
- Client-side mask formatter (`customfield_pattern/mask`), bound by event delegation so it also
  serves modal forms.
- Public value API on the field controller (`normalise_value()`, `validate_value()`,
  `format_for_display()`) for consumers that store values outside `customfield_data`.
