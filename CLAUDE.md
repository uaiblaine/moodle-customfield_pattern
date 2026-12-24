# Claude instructions for `customfield_pattern`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin, as rules
with a one-line reason each; keep it under ~250 lines, because every session
and every subagent pays for it on every cache write. Measurements, incidents
and the long version of a gotcha go to `docs/` (export-ignored) with a pointer
from the rule.

Plugin context: a Moodle **custom field type** plugin ("Pattern") that adds a single-line text
field with an input mask and validation (CPF, CNPJ numeric and alphanumeric, CEP, Brazilian
phone, custom masks, an optional anchored regex), shaped like core's `customfield_text`. It owns
no tables: values live in core's `customfield_data.charvalue`. Consumers: course custom fields,
enrol_apply's application questions (the field controller's value API, without a data row) and
profilefield_repeatable's pattern columns (`\customfield_pattern\api`). **One branch per Moodle
version**: `MOODLE_501_STABLE`, `MOODLE_502_STABLE` and `MOODLE_503_STABLE` (`main` =
`MOODLE_503_STABLE`), each with `$plugin->supported = [N, N]`. Every consumer installs the branch of
its own Moodle version: profilefield_pattern requires it in `version.php`, and the CI of
profilefield_pattern and of the three `*_repeatable` plugins names it in `plugin-dependencies`.
CI is the moodle-an-hochschulen reusable workflow, one job per supported
branch in `.github/workflows/ci.yml` — **update those jobs when `supported`
changes**. Development happens on `main` and the m503 stack. Checkouts, mounted at
`customfield/field/pattern` by explicit `~/dev/moodle-dev/plugins.conf` lines:
`moodle-customfield_pattern` (`main`, m503 and m503b), `-502` (m502 and m502b), `-501` (m501).

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-customfield_pattern --matrix     # every CI leg locally before any push
mdl phpunit m503 customfield_pattern           # targeted tests
mdl grunt m503 customfield/field/pattern       # rebuild amd/build (commit with src)
mdl purge m503                                 # after PHP changes that affect output
# Mutation sweep: absolute spec path, and both database families.
mdl mutate moodle-customfield_pattern /Users/uaiblaine/dev/moodle-customfield_pattern/mutations/gates.conf --fast --db pgsql
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs `mdl ci moodle-customfield_pattern --matrix --behat` before merging: push a branch, open
the pull request, leave the merge to them. If `which mpci` prints nothing, the session was resumed on
a container that skipped the setup script: attach `moodle-dev` and run `bash cloud/setup.sh` from it.
See `moodle-dev/cloud/README.md`.

## Code layout

```
classes/api.php                public API for consumers outside customfield_data: config_errors, validate,
                               normalise, format, presets, masks, input_attributes, element_type, js_init
classes/field_controller.php   config form + validation; value API (normalise/validate/format_for_display) over api
classes/data_controller.php    instance form element, validation, normalised save, export
classes/local/pattern.php      the rules of one configuration (presets, storage, regex), pure
classes/local/mask.php         mask parsing and strict application, pure static
classes/task/renormalise_values.php  rewrites stored values after a settings change
classes/local/checkdigit.php   CPF and CNPJ (alphanumeric) check digits, pure static
amd/src/mask.js                lenient typing aid, document-level input listener
```

## Versions

Each branch numbers itself in the namespace of its Moodle version (`20251006XX` for 5.1,
`20260420XX` for 5.2, `20261005XX` for 5.3), starting at its `$plugin->requires` value and counting
up on that branch alone, because moodle.org needs a different number for each Moodle-specific
release; releases are tagged `v<major>.<minor>-r<N>`. A fix lands on `main` first and is
cherry-picked; each branch keeps its own `version.php`, `ci.yml` and README requirements line, then
bumps its own counter. A consumer that requires this plugin names the number of the same branch.
The rule and its consequences for upgrade steps are in the fleet file (`~/dev/CLAUDE.md`, "XMLDB,
upgrades, privacy, versioning").

## Architecture gotchas

- The server is the authority: `local\mask::apply()` is strict (an unexpected character or a
  missing token rejects the value) while `amd/src/mask.js` drops what does not fit. Keep the
  token classes of the two in step, and the readings below in `fitComplete()`; only
  `tests/behat/pattern_field.feature` tests the JS.
- An alphanumeric literal (`+55`) cannot be told from typed data by looking at one character, and a short value can
  fill the tokens with it (`95/26` in `9999/26`). One rule, in `mask::apply()`, for every position of the literals: a run is
  typed or left out whole; a value that leaves one out needs its punctuation where the mask has it (`fill()`'s `agrees`) and
  no other reading with literals among the characters it took and other characters missing (`reads_otherwise()`). When in
  doubt it refuses. Do not add an exemption for one position of the literals: that was done four times and each left
  another. Exempt is only a bare value where raw values are stored (`$rawstorage`), which must be read back. The search goes
  through the units once with a set of states, because a backtracking one took seconds on a 512-character mask.
  What is known to be stored goes through `apply_stored()`, tokens first. `fitComplete()` in the JS is the twin and leaves a
  value alone when it finds no reading.
- `api` is a published contract: its configuration keys and signatures change only with
  `api::CONFIG_VERSION` (raised when a key changes meaning, never for a new optional key), and the
  controllers take every rule from it (`local\pattern` only for its constants), so a rule has one
  implementation.
- The value API must stay a pure function of configdata and its argument: enrol_apply calls it
  on a controller with no data row, and possibly one built with `new` (no category, so
  `get_handler()` would fatal; the context falls back to system).
- Uniqueness (`uniquevalues`) is checked on the normalised value: stored values are normalised,
  so comparing the typed shape would let `31987654321` duplicate `(31) 98765-4321`.
- The regex is anchored and must also match the whole value: a body such as `a)|(b` closes the
  wrapping group and would otherwise defeat `\A...\z`. The delimiter is chr(1), so `/` needs no
  escape.
- The regex is admin-set and runs on user input: `local\pattern::regex_matches()` lowers
  `pcre.backtrack_limit` and turns the JIT off for the one call, restoring both in `finally`; a
  null (aborted) result is "could not be checked" (`errorregexunchecked`), never a mismatch. The
  settings cap it at `REGEX_MAX_LENGTH` and try it on a probe value, a smoke test only.
- A change of a setting the values depend on (`field_controller::VALUE_SETTINGS`) queues
  `task\renormalise_values`, after the settings are saved, one task per change (a running one has read the
  earlier settings) under a lock per field; it writes only over the value it read. `previous` alone is not enough: a
  value an earlier change left behind belongs to older settings. So the task remembers every earlier setting that a
  value not settled yet may have been stored under (plugin setting `earliersettings_<field id>`, removed with the
  field), adds the `previous` of its own and of the waiting tasks, and rewrites a value only when all of them that
  would store it exactly so ("Store as" included) lead to the same new value, the case aside (`*` changes it), or when only the
  punctuation between its groups changes, which needs no earlier settings. Among the settings the results are compared (`agreed()`), not the
  characters read: a narrowed mask (`+99` to `+55`) reads fewer and leads to the same value. `shape_of()` accepts a result
  when people see the same groups of letters and digits, or when the current mask reads the same characters back and no literal was replaced
  (`keeps_literals()`, by position: a year of the mask is part of the value people see). Do not guess in another way: accepting the
  other shape too, or the last settings only, was tried and each misread or stranded values (`06245022464` of
  `09999999999` fits `(99) 99999-9999`). A value the current
  settings store as it is stays, and is settled (`is_settled()`: no earlier settings are needed for it) when no listed
  setting reads it differently, or when the current mask shows it unchanged and takes none of its letters or digits for a
  literal: a widened mask redefines its values, or every later one that begins as the old literal would be stranded.
  Both conditions are needed. Known limit: a literal widened and "Store as" changed in one save strand the values (README,
  "Troubleshooting"); reading what was shown as if typed now ends it, and the second condition with it, but turns the case `0-62` of
  `several_changes_provider` into `062`, which is the owner's to decide. Settings without a mask are kept while any value is unsettled; what they stored is read as if
  typed now, whatever its punctuation, but where an earlier mask stores the value exactly so, only in the exact shapes of
  the current mask, or a prefix read as a digit strands the values of that mask. Every value is left when the new settings have no mask. For the same reason a save with
  the stored value handed back writes nothing.
  Display falls back to the stored string. profilefield_pattern has the same task: a fix to one goes
  to the other.
- Not every save is validated (course web services): `data_controller::instance_form_save()` refuses to
  write a value the pattern rejects, with a developer `debugging()`, as profilefield_pattern does.
  Restore bypasses it. The README's table is the contract.

## Testing notes

The pure classes are tested directly (`tests/local/`); the controllers through the course
handler with the core_customfield generator, whose `add_instance_data()` goes through
`instance_form_save()` and therefore normalises, and drops a value the pattern rejects. Behat covers
the typing formatter only.

## When in doubt

Follow the patterns in existing files. The codebase is internally
consistent — if a new file feels like it matches no existing shape,
re-examine the approach.
