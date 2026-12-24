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

namespace customfield_pattern\task;

use customfield_pattern\field_controller;
use customfield_pattern\refusing_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');

/**
 * Tests for the task that rewrites stored values after a settings change, and its queueing
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(renormalise_values::class)]
#[CoversClass(field_controller::class)]
final class renormalise_values_test extends \advanced_testcase {
    /** @var string A valid CNPJ, formatted. */
    private const CNPJ = '12.ABC.345/01DE-35';

    /** @var string The same CNPJ, typed characters only. */
    private const CNPJ_RAW = '12ABC34501DE35';

    /**
     * Start without the course fields other plugins installed on the test site
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        \core_course\customfield\course_handler::create()->delete_all();
    }

    /**
     * Create a pattern field for courses
     *
     * @param array $config
     * @param string $shortname
     * @return field_controller
     */
    private function create_field(array $config, string $shortname = 'cnpj'): field_controller {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_customfield');
        return $generator->create_field([
            'categoryid' => $generator->create_category()->get('id'),
            'shortname' => $shortname,
            'type' => 'pattern',
            'configdata' => $config + ['displaysize' => 30, 'maxlength' => 100, 'uniquevalues' => 1],
        ]);
    }

    /**
     * Save changed settings the way the field's settings form does
     *
     * @param field_controller $field
     * @param array $config the settings to change
     * @return void
     */
    private function configure(field_controller $field, array $config): void {
        $field = \core_customfield\field_controller::create((int) $field->get('id'));
        $field->get_handler()->save_field_configuration($field, (object) [
            'id' => $field->get('id'),
            'configdata' => $config + $field->get('configdata'),
        ]);
    }

    /**
     * Store a value for a new course as it is, without the field type
     *
     * @param field_controller $field
     * @param string $value
     * @return int the course id
     */
    private function store(field_controller $field, string $value): int {
        global $DB;
        $courseid = (int) $this->getDataGenerator()->create_course()->id;
        $DB->insert_record('customfield_data', [
            'fieldid' => $field->get('id'), 'instanceid' => $courseid, 'charvalue' => $value, 'value' => $value,
            'valueformat' => 0, 'timecreated' => 1, 'timemodified' => 1,
            'contextid' => \context_course::instance($courseid)->id,
            'component' => 'core_course', 'area' => 'course', 'itemid' => 0,
        ]);
        return $courseid;
    }

    /**
     * The stored row of a course
     *
     * @param field_controller $field
     * @param int $courseid
     * @return \stdClass
     */
    private function stored(field_controller $field, int $courseid): \stdClass {
        global $DB;
        return $DB->get_record('customfield_data', ['fieldid' => $field->get('id'), 'instanceid' => $courseid], '*', MUST_EXIST);
    }

    /**
     * The adhoc tasks of this class waiting to run
     *
     * @return array
     */
    private function queued(): array {
        return \core\task\manager::get_adhoc_tasks(renormalise_values::class);
    }

    /**
     * After "Store as" or the mask changes, a value already in use is refused again, as before the change
     *
     * @return void
     */
    public function test_a_value_in_use_is_refused_after_a_settings_change(): void {
        $field = $this->create_field(['preset' => 'cnpj']);
        $handler = $field->get_handler();
        $owner = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $handler->instance_form_save((object) ['id' => $owner->id, 'customfield_cnpj' => self::CNPJ]);
        $validate = fn(string $value) => \core_course\customfield\course_handler::create()
            ->instance_form_validation(['id' => $other->id, 'customfield_cnpj' => $value], []);
        $inuse = ['customfield_cnpj' => get_string('erroruniquevalues', 'core_customfield')];

        // Control: with the settings the value was stored under, it is in use.
        $this->assertSame($inuse, $validate(self::CNPJ_RAW));

        $this->configure($field, ['storeformat' => 'raw']);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame($inuse, $validate(self::CNPJ));

        // Another mask over the same characters.
        $this->configure($field, ['storeformat' => 'masked', 'preset' => 'custom', 'mask' => '********-****-**']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('12ABC345-01DE-35', $this->stored($field, (int) $owner->id)->charvalue);
        $this->assertSame($inuse, $validate(self::CNPJ_RAW));

        // Control: another value is free.
        $this->assertSame([], $validate('11222333000181'));
    }

    /**
     * Only a change of a setting the values depend on queues the task, and every change queues one
     *
     * @return void
     */
    public function test_a_settings_change_queues_the_task(): void {
        $field = $this->create_field(['preset' => 'cnpj']);
        $this->assertSame([], $this->queued(), 'A new field');

        $this->configure($field, ['displaysize' => 40]);
        \core_customfield\api::move_field($field, (int) $field->get('categoryid'));
        $this->assertSame([], $this->queued(), 'Nothing the values depend on');

        $this->configure($field, ['storeformat' => 'raw']);
        $tasks = $this->queued();
        $this->assertCount(1, $tasks);
        $this->assertSame((int) $field->get('id'), (int) reset($tasks)->get_custom_data()->fieldid);

        // The first task may be running with the settings it read: a second change needs its own.
        $this->configure($field, ['storeformat' => 'masked']);
        $this->assertCount(2, $this->queued());
        // Also when it is the same change over again.
        $this->configure($field, ['storeformat' => 'raw']);
        $this->configure($field, ['storeformat' => 'masked']);
        $this->assertCount(4, $this->queued());
    }

    /**
     * The task rewrites the values the settings accept in both columns, and nothing else
     *
     * @return void
     */
    public function test_execute_rewrites_accepted_values_only(): void {
        $field = $this->create_field(['preset' => 'cnpj', 'storeformat' => 'raw']);
        $otherfield = $this->create_field(['preset' => 'cnpj'], 'other');
        $masked = $this->store($field, self::CNPJ);
        $raw = $this->store($field, '11222333000181');
        $rejected = $this->store($field, '11.222.333/0001-82');
        $empty = $this->store($field, '');
        $untouched = $this->store($otherfield, self::CNPJ_RAW);

        $task = new renormalise_values();
        $task->set_custom_data((object) ['fieldid' => $field->get('id')]);
        $this->expectOutputRegex('/cnpj: 1 values in another shape rewritten.* 1 left as stored/');
        $task->execute();

        $this->assertSame(self::CNPJ_RAW, $this->stored($field, $masked)->charvalue);
        $this->assertSame(self::CNPJ_RAW, $this->stored($field, $masked)->value);
        $this->assertGreaterThan(1, (int) $this->stored($field, $masked)->timemodified);
        $this->assertSame(1, (int) $this->stored($field, $raw)->timemodified);
        $this->assertSame('11.222.333/0001-82', $this->stored($field, $rejected)->charvalue);
        $this->assertSame('', $this->stored($field, $empty)->charvalue);
        $this->assertSame(self::CNPJ_RAW, $this->stored($otherfield, $untouched)->charvalue);
    }

    /**
     * Masks changed under a stored value that keeps its literals
     *
     * @return array
     */
    public static function changed_mask_provider(): array {
        return [
            'one more digit' => ['0(99) 9999-9999', '0(99) 99999-9999', '0(11) 3333-4444', '0(11) 3333-4444'],
            'an alternative whose literal the value has' => ['99-99', '0999|9999', '01-23', '01-23'],
            'one more digit, no punctuation' => ['099999999', '0999999999', '011112222', '011112222'],
            'other punctuation' => ['0(99) 9999-9999', '0-(99) 9999-9999', '0(11) 3333-4444', '0-(11) 3333-4444'],
            'other punctuation, digits that begin as the literal' => ['0-999', '0-9-99', '0-012', '0-0-12'],
        ];
    }

    /**
     * The rewrite never takes a literal of the earlier mask for one of the value's own characters
     *
     * @param string $before the mask the value was stored under
     * @param string $after the mask that replaces it
     * @param string $value the stored value
     * @param string $expected the value after the task
     * @return void
     */
    #[DataProvider('changed_mask_provider')]
    public function test_a_literal_never_becomes_part_of_the_value(
        string $before,
        string $after,
        string $value,
        string $expected
    ): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => $before]);
        $course = $this->store($field, $value);

        $this->configure($field, ['mask' => $after]);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame($expected, $this->stored($field, $course)->charvalue);
        $this->assertSame($expected, $this->stored($field, $course)->value);
    }

    /**
     * Settings changed several times, each list of changes run by cron at once
     *
     * @return array
     */
    public static function several_changes_provider(): array {
        $old = '0(99) 9999-9999';
        $new = '(99) 99999-9999';
        $left = '0(62) 4502-2464';
        return [
            'another setting later' => [$old, [[['mask' => $new]], [['maxlength' => 90]]], $left, $left],
            'another setting later, no punctuation in the first mask' => [
                '09999999999', [[['mask' => $new]], [['maxlength' => 90]]], '06245022464', '06245022464',
            ],
            'another setting later, a formatted value where typed characters are stored' => [
                '0-99', [[['mask' => '9-99', 'storeformat' => 'raw']], [['maxlength' => 90]]], '0-62', '0-62',
            ],
            'a value in the shape the settings do not store' => [$new, [[['maxlength' => 90]]], '62945022464', '62945022464'],
            'control: the same, the storage changed and changed back' => [
                $new, [[['storeformat' => 'raw'], ['storeformat' => 'masked']]], '62945022464', '(62) 94502-2464',
            ],
            'the storage changed and changed back' => [
                $old, [[['mask' => $new]], [['storeformat' => 'raw'], ['storeformat' => 'masked']]], $left, $left,
            ],
            'two masks before one cron run' => [$old, [[['mask' => '(99) 9999-99999'], ['mask' => $new]]], $left, $left],
            'the format removed in between' => [
                $old, [[['preset' => 'none']], [['preset' => 'custom', 'mask' => $new]]], $left, $left,
            ],
            'the format removed for good' => [$old, [[['preset' => 'none']]], $left, $left],
            'a value the regular expression rejects' => ['99-99', [[['mask' => '9999', 'regex' => '1.*']]], '23-45', '23-45'],
            'control: one it accepts' => ['99-99', [[['mask' => '9999', 'regex' => '1.*']]], '13-45', '1345'],
            'a value the last mask already stores' => ['9999', [[['mask' => '0999'], ['mask' => '9999|999']]], '0123', '0123'],
            'the regular expression corrected after typed characters became formatted values' => [
                $new,
                [[['storeformat' => 'raw', 'regex' => '\d{11}']], [['storeformat' => 'masked']], [['regex' => '\(\d\d\) .*']]],
                '62945022464', '(62) 94502-2464',
            ],
            'the regular expression corrected after formatted values became typed characters' => [
                $new,
                [[['storeformat' => 'raw', 'regex' => '\(\d\d\) .*']], [['maxlength' => 90]], [['regex' => '\d{11}']]],
                '(62) 94502-2464', '62945022464',
            ],
            'a wrong mask corrected on a field that had no format' => [
                '9-9', [[['preset' => 'none']], [['preset' => 'custom', 'mask' => '9999']], [['mask' => $new]]],
                '62945022464', '(62) 94502-2464',
            ],
            'typed characters stored in between, no punctuation in the first mask' => [
                '09999999999', [[['mask' => $new]], [['storeformat' => 'raw']], [['storeformat' => 'masked']]],
                '06245022464', '06245022464',
            ],
            'the format removed in between, no punctuation in the first mask' => [
                '09999999999', [[['preset' => 'none']], [['preset' => 'custom', 'mask' => $new]]], '06245022464', '06245022464',
            ],
            'a value two masks changed before one cron run read differently' => [
                '0999', [[['mask' => '9999'], ['mask' => '9.99|99-99']]], '0123', '0123',
            ],
            'control: one only the first of them reads' => [
                '0-999', [[['mask' => '9999'], ['mask' => '9.99|99-99']]], '0-123', '1.23',
            ],
            'two masks that read it alike but for the case' => [
                '**-99', [[['mask' => 'AA-99'], ['mask' => 'AA99']]], 'ab-12', 'ab12',
            ],
            'a mask that stores upper case where the earlier one kept the case' => [
                'AAA-9999', [[['mask' => '***-9999']]], 'abc-1234', 'ABC-1234',
            ],
            'the same, typed characters only from now on' => [
                'AAA-9999', [[['mask' => '***-9999', 'storeformat' => 'raw']]], 'abc-1234', 'ABC1234',
            ],
            'the same, the format removed in between' => [
                'AAA-9999', [[['preset' => 'none']], [['preset' => 'custom', 'mask' => '***-9999']]], 'abc-1234', 'ABC-1234',
            ],
            'control: a mask that keeps the case too' => ['AAA-9999', [[['mask' => 'AAA 9999']]], 'abc-1234', 'abc 1234'],
            'a value the new mask stores as it is' => ['0999', [[['mask' => '9999|999']]], '0123', '0123'],
            'control: two masks that take the same characters' => [
                $old, [[['mask' => '0-99-9999-9999']], [['mask' => '99 9999 9999']]], $left, '62 4502 2464',
            ],
            'control: the same before one cron run' => [
                $old, [[['mask' => $new], ['mask' => '99 9999 9999']]], $left, '62 4502 2464',
            ],
            'a literal widened into tokens, then other punctuation' => [
                '2026/9999', [[['mask' => '9999/9999']], [['mask' => '9999-9999']]], '2026/0123', '2026-0123',
            ],
            'a prefix widened into tokens, then typed characters only' => [
                '+55 (99) 99999-9999', [[['mask' => '+99 (99) 99999-9999']], [['storeformat' => 'raw']]],
                '+55 (11) 99123-4567', '5511991234567',
            ],
            'control: a prefix both masks have' => [
                '+55 (99) 99999-9999', [[['mask' => '+55 99 99999 9999']], [['storeformat' => 'raw']]],
                '+55 (11) 99123-4567', '11991234567',
            ],
            'a value left behind by two masks before one cron run, after the mask that shows it unchanged' => [
                '2026/9999',
                [[['mask' => '9999/9999'], ['mask' => '9999-9999']], [['mask' => '9999/9999']], [['mask' => '9999-9999']]],
                '2026/0123', '2026-0123',
            ],
            'a formatted value where typed characters are stored, formatted values stored in between' => [
                '0-99', [[['mask' => '9-99', 'storeformat' => 'raw']], [['storeformat' => 'masked']], [['storeformat' => 'raw']]],
                '0-62', '062',
            ],
            'a value shown unchanged by a mask that takes its first digit for a literal' => [
                '9999', [[['mask' => '0999']], [['mask' => '9.99|99-99']]], '0123', '0123',
            ],
            'the format removed in between, a new mask that could take the literal for a digit' => [
                $old, [[['preset' => 'none']], [['preset' => 'phone_br']]], $left, '(62) 4502-2464',
            ],
            'the format removed in between, a new mask with a reading for either' => [
                '0999', [[['preset' => 'none']], [['preset' => 'custom', 'mask' => '9.99|99-99']]], '0123', '0123',
            ],
            'control: back to the first mask' => [$old, [[['mask' => $new]], [['mask' => $old]]], $left, $left],
            'the year of a mask replaced' => ['2026/9999', [[['mask' => '2027/9999']]], '2026/0123', '2026/0123'],
            'control: only its punctuation replaced' => ['2026/9999', [[['mask' => '2026-9999']]], '2026/0123', '2026-0123'],
            'control: the year taken out' => ['2026/9999', [[['mask' => '9999']]], '2026/0123', '0123'],
            'control: a year put in' => ['9999', [[['mask' => '2027/9999']]], '0123', '2027/0123'],
            'a value in the shape of a later alternative' => ['9-9-99', [[['mask' => '99-99|9-9-99']]], '1-2-34', '1-2-34'],
            'the format removed, punctuation at one end only' => ['#9999', [[['preset' => 'none']]], '#0123', '#0123'],
            'a mask that stores upper case, and puts punctuation in' => [
                'AAA9999', [[['mask' => '***-9999']]], 'abc1234', 'ABC-1234',
            ],
            'control: a year put in beside another literal' => [
                'PROC-9999', [[['mask' => 'PROC-9999/2027']]], 'PROC-0123', 'PROC-0123/2027',
            ],
            'control: one of two literals taken out' => [
                'PROC-9999/2027', [[['mask' => 'PROC 9999']]], 'PROC-0123/2027', 'PROC 0123',
            ],
            'a literal moved from the front to the end' => ['2026/9999', [[['mask' => '9999/2026']]], '2026/0123', '2026/0123'],
            'the country code of a mask replaced' => [
                '+55 (99) 99999-9999', [[['mask' => '+351 (99) 99999-9999']]], '+55 (11) 99123-4567', '+55 (11) 99123-4567',
            ],
            'a country code replaced by one that contains it' => [
                '+1 (999) 999-9999', [[['mask' => '+351 (999) 999-9999']]], '+1 (201) 555-0123', '+1 (201) 555-0123',
            ],
            'the same, a value that begins as the country code' => [
                '+1 (999) 999-9999', [[['mask' => '+351 (999) 999-9999']]], '+1 (120) 555-0123', '+1 (120) 555-0123',
            ],
            'typed characters shown with one year, formatted with another' => [
                '2026/9999',
                [[['mask' => '2026-9999', 'storeformat' => 'raw']], [['mask' => '2027/9999', 'storeformat' => 'masked']]],
                '2026/0123', '0123',
            ],
            'tokens narrowed to a prefix, typed characters only' => [
                '+99 (99) 99999-9999', [[['storeformat' => 'raw']], [['mask' => '+55 (99) 99999-9999']]],
                '+55 (11) 99123-4567', '11991234567',
            ],
            'control: another prefix' => [
                '+99 (99) 99999-9999', [[['storeformat' => 'raw']], [['mask' => '+55 (99) 99999-9999']]],
                '+35 (11) 99123-4567', '3511991234567',
            ],
            'tokens narrowed to a prefix, then typed characters only' => [
                '+99 (99) 99999-9999', [[['mask' => '+55 (99) 99999-9999']], [['storeformat' => 'raw']]],
                '+55 (11) 99123-4567', '11991234567',
            ],
            'a prefix widened by mistake and put back, then typed characters only' => [
                '+55 (99) 99999-9999',
                [[['mask' => '+99 (99) 99999-9999']], [['mask' => '+55 (99) 99999-9999']], [['storeformat' => 'raw']]],
                '+55 (11) 99123-4567', '11991234567',
            ],
            'letters narrowed to a prefix, then other punctuation' => [
                'AAA-9999', [[['mask' => 'CUR-9999']], [['mask' => 'CUR 9999']]], 'CUR-0123', 'CUR 0123',
            ],
            'a literal widened into tokens and the punctuation changed at once' => [
                '2026/9999', [[['mask' => '9999-9999']]], '2026/0123', '2026-0123',
            ],
        ];
    }

    /**
     * A value left as stored is still not misread when the settings change again
     *
     * @param string $before the mask the value was stored under
     * @param array $runs per cron run, the changes made before it
     * @param string $value the stored value
     * @param string $expected the value after the last run
     * @return void
     */
    #[DataProvider('several_changes_provider')]
    public function test_a_value_is_not_misread_after_several_changes(
        string $before,
        array $runs,
        string $value,
        string $expected
    ): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => $before]);
        $course = $this->store($field, $value);

        ob_start();
        foreach ($runs as $changes) {
            foreach ($changes as $settings) {
                $this->configure($field, $settings);
            }
            $this->runAdhocTasks(renormalise_values::class);
        }
        ob_end_clean();
        $this->assertSame($expected, $this->stored($field, $course)->charvalue);
    }

    /**
     * Text typed while the field had no format, and the format it gets
     *
     * @return array
     */
    public static function free_text_provider(): array {
        $prefixed = ['preset' => 'custom', 'mask' => '+55 (99) 99999-9999'];
        return [
            'spaces for the punctuation' => [['preset' => 'cpf'], '529 982 247 25', '529.982.247-25'],
            'part of the punctuation' => [['preset' => 'cpf'], '529982247-25', '529.982.247-25'],
            'the same, typed characters only from now on' => [
                ['preset' => 'cpf', 'storeformat' => 'raw'], '529982247-25', '52998224725',
            ],
            'a phone number without parentheses' => [['preset' => 'phone_br'], '11 99123-4567', '(11) 99123-4567'],
            'a phone number without the space' => [['preset' => 'phone_br'], '(11)99123-4567', '(11) 99123-4567'],
            'the prefix typed, without punctuation' => [$prefixed, '5511991234567', '+55 (11) 99123-4567'],
            'the prefix left out' => [$prefixed, '(11) 99123-4567', '+55 (11) 99123-4567'],
            'one literal typed, another left out' => [['preset' => 'custom', 'mask' => '2026/99-X9'], '12-X3', '2026/12-X3'],
            'control: wrong check digits' => [['preset' => 'cpf'], '529 982 247 26', '529 982 247 26'],
            'control: a value that can be read in two ways' => [
                ['preset' => 'custom', 'mask' => '5599999999999'], '55119912345', '55119912345',
            ],
            'control: other text' => [['preset' => 'cpf'], 'not known', 'not known'],
        ];
    }

    /**
     * Text typed while the field had no format is read as if it were typed now
     *
     * @param array $settings the format the field gets
     * @param string $value the stored value
     * @param string $expected the value after the task
     * @return void
     */
    #[DataProvider('free_text_provider')]
    public function test_text_typed_without_a_format(array $settings, string $value, string $expected): void {
        $field = $this->create_field(['preset' => 'none']);
        $course = $this->store($field, $value);

        $this->configure($field, $settings);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame($expected, $this->stored($field, $course)->charvalue);
    }

    /**
     * Values of earlier settings are in use for the current ones: a unique field refuses them in the new shape
     *
     * @return void
     */
    public function test_a_value_of_earlier_settings_is_in_use_in_the_new_shape(): void {
        $field = $this->create_field(['preset' => 'none']);
        $this->store($field, '529 982 247 25');
        $other = (int) $this->getDataGenerator()->create_course()->id;
        $validate = fn(string $value) => \core_course\customfield\course_handler::create()
            ->instance_form_validation(['id' => $other, 'customfield_cnpj' => $value], []);
        $inuse = ['customfield_cnpj' => get_string('erroruniquevalues', 'core_customfield')];

        ob_start();
        $this->configure($field, ['preset' => 'cpf']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame($inuse, $validate('529.982.247-25'));
        $this->assertSame([], $validate('111.444.777-35'), 'Control: another value is free');

        // One saved under a mask that took more characters than the one before it.
        $this->configure($field, ['preset' => 'custom', 'mask' => '2026/9999']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->store($field, '2026/0123');
        $this->configure($field, ['mask' => '9999/9999']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->configure($field, ['mask' => '9999-9999']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame($inuse, $validate('2026-0123'));
        $this->assertSame([], $validate('2027-0123'), 'Control: another value is free');
    }

    /**
     * A new year in the mask leaves the values of the last one, so a unique field takes the same number again
     *
     * @return void
     */
    public function test_a_value_with_another_year_is_not_in_use(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '2026/9999']);
        $owner = $this->store($field, '2026/0123');
        $other = (int) $this->getDataGenerator()->create_course()->id;
        $validate = fn(string $value) => \core_course\customfield\course_handler::create()
            ->instance_form_validation(['id' => $other, 'customfield_cnpj' => $value], []);
        $inuse = ['customfield_cnpj' => get_string('erroruniquevalues', 'core_customfield')];

        ob_start();
        $this->configure($field, ['mask' => '2027/9999']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame([], $validate('2027/0123'));
        $this->store($field, '2027/0123');

        // Back to the first year: the values of the two stay apart.
        $this->configure($field, ['mask' => '2026/9999']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('2026/0123', $this->stored($field, $owner)->charvalue);
        $this->assertSame($inuse, $validate('2026/0123'), 'Control: a value in use');
        $this->assertSame([], $validate('2026/0124'));
    }

    /**
     * A mask that takes a literal for what was typed keeps its values in use, one that it rejects among them
     *
     * @return void
     */
    public function test_a_narrowed_mask_does_not_strand_the_values(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '9999/9999']);
        $rejected = $this->store($field, '2025/0009');
        $this->store($field, '2026/0123');
        $other = (int) $this->getDataGenerator()->create_course()->id;
        $validate = fn(string $value) => \core_course\customfield\course_handler::create()
            ->instance_form_validation(['id' => $other, 'customfield_cnpj' => $value], []);
        $inuse = ['customfield_cnpj' => get_string('erroruniquevalues', 'core_customfield')];

        ob_start();
        $this->configure($field, ['mask' => '2026/9999']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->store($field, '2026/0777');
        $this->configure($field, ['mask' => '2026-9999', 'storeformat' => 'raw']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame($inuse, $validate('2026-0123'));
        $this->assertSame($inuse, $validate('2026-0777'));
        $this->assertSame('2025/0009', $this->stored($field, $rejected)->charvalue);
        $this->assertSame([], $validate('2026-0009'), 'Control: another value is free');
    }

    /**
     * Earlier settings are remembered while a value they stored is left behind, and no longer
     *
     * @return void
     */
    public function test_earlier_settings_are_forgotten_with_their_last_value(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '0999']);
        $first = $this->store($field, '0123');
        $listed = fn() => array_column(json_decode((string) get_config(
            'customfield_pattern',
            renormalise_values::EARLIER_SETTINGS . $field->get('id')
        ), true) ?? [], 'mask');
        ob_start();
        $this->configure($field, ['mask' => '99.9']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('12.3', $this->stored($field, $first)->charvalue);
        $this->assertSame([], $listed());

        // The first mask could read this one, but none of its values were left.
        $second = $this->store($field, '0456');
        $this->configure($field, ['mask' => '9999']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame(['99.9'], $listed());
        $this->configure($field, ['mask' => '99-99']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('04-56', $this->stored($field, $second)->charvalue);
        $this->assertSame('12.3', $this->stored($field, $first)->charvalue);
        $this->assertSame(['99.9'], $listed());

        // Control: settings that take the value left behind end the list.
        $this->configure($field, ['mask' => '9-9-9|99-99']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('1-2-3', $this->stored($field, $first)->charvalue);
        $this->assertSame([], $listed());
        ob_end_clean();
    }

    /**
     * The earlier settings of a field go with it, and only its own
     *
     * @return void
     */
    public function test_a_deleted_field_leaves_no_earlier_settings(): void {
        $deleted = $this->create_field(['preset' => 'custom', 'mask' => '99.9']);
        $other = $this->create_field(['preset' => 'custom', 'mask' => '99.9'], 'other');
        ob_start();
        foreach ([$deleted, $other] as $field) {
            $this->store($field, '12.3');
            $this->configure($field, ['mask' => '9999']);
        }
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $listed = fn($field) => get_config('customfield_pattern', renormalise_values::EARLIER_SETTINGS . $field->get('id'));
        $this->assertNotFalse($listed($deleted));

        $deleted->get_handler()->delete_field_configuration($deleted);
        $this->assertFalse($listed($deleted));
        $this->assertNotFalse($listed($other));
    }

    /**
     * A course saved with the value it was given keeps it, also when the current mask would read it as another one
     *
     * @return void
     */
    public function test_an_untouched_value_is_not_rewritten_by_a_save(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '0(99) 9999-9999']);
        $course = $this->store($field, '0(62) 4502-2464');
        $this->store($field, '(06) 24502-2464');
        $this->configure($field, ['mask' => '(99) 99999-9999']);
        $handler = fn() => \core_course\customfield\course_handler::create();
        $instance = (object) ['id' => $course];
        $handler()->instance_form_before_set_data($instance);
        $this->assertSame('0(62) 4502-2464', $instance->customfield_cnpj);

        // Nor is it compared with the other courses as the value it would be misread as.
        $this->assertSame([], $handler()->instance_form_validation((array) $instance, []));
        $handler()->instance_form_save($instance);
        $this->assertSame('0(62) 4502-2464', $this->stored($field, $course)->charvalue);
        $this->assertSame(1, (int) $this->stored($field, $course)->timemodified);

        // Control: a value somebody typed is compared and stored as the mask reads it.
        $instance->customfield_cnpj = '06245022464';
        $this->assertArrayHasKey('customfield_cnpj', $handler()->instance_form_validation((array) $instance, []));
        $instance->customfield_cnpj = '62945022464';
        $this->assertSame([], $handler()->instance_form_validation((array) $instance, []));
        $handler()->instance_form_save($instance);
        $this->assertSame('(62) 94502-2464', $this->stored($field, $course)->charvalue);
    }

    /**
     * A raw value that begins as the mask's literals is all its own: it gets them in front
     *
     * @return void
     */
    public function test_a_raw_value_that_begins_as_the_literals_is_rewritten(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '+55 (99) 99999-9999', 'storeformat' => 'raw']);
        $course = $this->store($field, '55991234567');

        $this->configure($field, ['storeformat' => 'masked']);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('+55 (55) 99123-4567', $this->stored($field, $course)->charvalue);

        // Back to raw, under a mask two digits shorter: its first digits are not the prefix.
        $this->configure($field, ['storeformat' => 'raw']);
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('55991234567', $this->stored($field, $course)->charvalue);
        $this->configure($field, ['mask' => '+55 (99) 9999-999']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('55991234567', $this->stored($field, $course)->charvalue);
    }

    /**
     * A raw value under a mask without punctuation, and the values other settings make of it
     *
     * @return array
     */
    public static function raw_without_punctuation_provider(): array {
        return [
            'stored masked from now on' => ['5599999999999', ['storeformat' => 'masked'], '5555119912345'],
            'a mask two digits shorter' => ['5599999999999', ['mask' => '55999999999'], '55119912345'],
            'an alternative that could take the first digits for its literals' => [
                '99.999999999', ['storeformat' => 'masked', 'mask' => '5599999999999|55 999 999 999'], '5555119912345',
            ],
            'control: an alternative with other literals' => [
                '99.999999999', ['storeformat' => 'masked', 'mask' => '0099999999999|55 999 999 999'], '0055119912345',
            ],
        ];
    }

    /**
     * The first digits of a raw value stay its own, also where the mask has no punctuation to tell them by
     *
     * @param string $before the mask the value was stored under
     * @param array $settings the settings that change
     * @param string $expected the value after the task
     * @return void
     */
    #[DataProvider('raw_without_punctuation_provider')]
    public function test_a_raw_value_without_punctuation(string $before, array $settings, string $expected): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => $before, 'storeformat' => 'raw']);
        $course = $this->store($field, '55119912345');

        $this->configure($field, $settings);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame($expected, $this->stored($field, $course)->charvalue);
    }

    /**
     * Without a format, a raw value stays as it is: the settings accept it, and say nothing about another shape
     *
     * @return void
     */
    public function test_a_raw_value_stays_when_the_format_is_removed(): void {
        $field = $this->create_field(['preset' => 'cnpj', 'storeformat' => 'raw']);
        $course = $this->store($field, self::CNPJ_RAW);

        $this->configure($field, ['preset' => 'none']);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame(self::CNPJ_RAW, $this->stored($field, $course)->charvalue);
        $this->assertSame(1, (int) $this->stored($field, $course)->timemodified);

        // Control: a format that stores another shape rewrites it.
        $this->configure($field, ['preset' => 'cnpj', 'storeformat' => 'masked']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame(self::CNPJ, $this->stored($field, $course)->charvalue);
    }

    /**
     * A value the task left is not taken for another one when the course is saved again
     *
     * @return void
     */
    public function test_a_value_left_as_stored_is_not_misread_by_the_next_save(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '099999999']);
        $course = $this->store($field, '011112222');
        $this->configure($field, ['mask' => '0999999999']);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('011112222', $this->stored($field, $course)->charvalue);

        // The form sends back the value it was given.
        $instance = (object) ['id' => $course];
        \core_course\customfield\course_handler::create()->instance_form_before_set_data($instance);
        $this->assertSame('011112222', $instance->customfield_cnpj);
        $handler = \core_course\customfield\course_handler::create();
        $this->assertArrayHasKey('customfield_cnpj', $handler->instance_form_validation((array) $instance, []));
        $handler->instance_form_save($instance);
        $this->assertSame('011112222', $this->stored($field, $course)->charvalue);

        // Control: the number typed whole, with its new digit.
        $instance->customfield_cnpj = '0911112222';
        $handler = \core_course\customfield\course_handler::create();
        $this->assertSame([], $handler->instance_form_validation((array) $instance, []));
        $handler->instance_form_save($instance);
        $this->assertSame('0911112222', $this->stored($field, $course)->charvalue);
    }

    /**
     * A raw value that looks like another alternative with its literals is not reduced to that one's characters
     *
     * @return void
     */
    public function test_a_raw_value_with_the_shape_of_another_alternative_stays(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '0800999999|99-99999999', 'storeformat' => 'raw']);
        $course = $this->store($field, '0800123456');
        $typed = $this->store($field, '08-00123456');

        $this->configure($field, ['maxlength' => 50]);
        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        $this->assertSame('0800123456', $this->stored($field, $course)->charvalue);
        $this->assertSame('08-00123456', $this->stored($field, $typed)->charvalue);

        // Control: stored formatted under its own alternative alone, it gets the punctuation.
        $this->configure($field, ['storeformat' => 'masked', 'mask' => '99-99999999']);
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('08-00123456', $this->stored($field, $course)->charvalue);
    }

    /**
     * A value saved after the task read the old one stays, a change of the case alone included
     *
     * @return void
     */
    public function test_a_value_saved_meanwhile_is_kept(): void {
        global $DB;
        $field = $this->create_field(['preset' => 'custom', 'mask' => 'AA-99', 'storeformat' => 'raw']);
        $first = $this->store($field, 'ab-12');
        $second = $this->store($field, 'cd-34');
        $case = $this->store($field, 'ef-56');

        $task = new class () extends renormalise_values {
            /** @var callable|null Run once, before the first write. */
            public $meanwhile;

            /**
             * Let the other request save first.
             *
             * @param int $id
             * @param string $stored
             * @param string $normalised
             * @return void
             */
            protected function rewrite_value(int $id, string $stored, string $normalised): void {
                if ($this->meanwhile) {
                    ($this->meanwhile)();
                    $this->meanwhile = null;
                }
                parent::rewrite_value($id, $stored, $normalised);
            }
        };
        $task->meanwhile = function () use ($DB, $field, $second, $case): void {
            $where = ['fieldid' => $field->get('id')];
            $DB->set_field('customfield_data', 'charvalue', 'zz99', $where + ['instanceid' => $second]);
            $DB->set_field('customfield_data', 'charvalue', 'EF-56', $where + ['instanceid' => $case]);
        };
        $task->set_custom_data((object) ['fieldid' => $field->get('id')]);
        $this->expectOutputRegex('/unless saved meanwhile/');
        $task->execute();

        $this->assertSame('zz99', $this->stored($field, $second)->charvalue);
        $this->assertSame('EF-56', $this->stored($field, $case)->charvalue);
        // Control: a value nobody saved is rewritten.
        $this->assertSame('ab12', $this->stored($field, $first)->charvalue);
    }

    /**
     * A field another task is rewriting is left to it and tried again later
     *
     * @return void
     */
    public function test_a_field_being_rewritten_is_tried_again_later(): void {
        global $CFG;
        $field = $this->create_field(['preset' => 'cnpj', 'storeformat' => 'raw']);
        $course = $this->store($field, self::CNPJ);
        $previous = (object) ['preset' => 'cnpj', 'storeformat' => 'masked'];
        $task = new renormalise_values();
        $task->set_custom_data((object) ['fieldid' => $field->get('id'), 'previous' => $previous]);

        $CFG->lock_factory = refusing_lock_factory::class;
        refusing_lock_factory::$asked = [];
        ob_start();
        $task->execute();
        $this->assertSame([renormalise_values::LOCK_TYPE . '/' . $field->get('id')], refusing_lock_factory::$asked);
        $this->assertSame(self::CNPJ, $this->stored($field, $course)->charvalue);
        $tasks = $this->queued();
        $this->assertCount(1, $tasks);
        $this->assertGreaterThan(time(), (int) reset($tasks)->get_next_run_time());
        $this->assertEquals($previous, reset($tasks)->get_custom_data()->previous);

        // Control: with the lock free the same task rewrites.
        unset($CFG->lock_factory);
        $task->execute();
        ob_end_clean();
        $this->assertSame(self::CNPJ_RAW, $this->stored($field, $course)->charvalue);
    }

    /**
     * A field deleted before the task runs is skipped
     *
     * @return void
     */
    public function test_execute_skips_a_missing_field(): void {
        $task = new renormalise_values();
        $task->set_custom_data((object) ['fieldid' => 0]);
        $task->execute();
        $this->expectOutputString('');
    }
}
