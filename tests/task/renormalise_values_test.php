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

use customfield_pattern\data_controller;
use customfield_pattern\field_controller;
use customfield_pattern\refusing_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;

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
     * Text typed while the field had no format is in use for the one it gets: a unique field refuses it in the new shape
     *
     * @return void
     */
    public function test_text_typed_without_a_format_is_in_use_in_the_new_shape(): void {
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
        ob_end_clean();
    }

    /**
     * Two changes before one cron run: the values stored under each of the replaced settings reach the last ones
     *
     * @return void
     */
    public function test_two_changes_before_one_cron_run(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '+55 (99) 9999']);
        $first = $this->store($field, '+55 (55) 1234');
        $this->configure($field, ['mask' => '+55 (99) 9999', 'storeformat' => 'raw']);
        $second = $this->store($field, '551234');
        $this->configure($field, ['mask' => '+55 99 9999', 'storeformat' => 'masked']);
        $third = $this->store($field, '+55 11 1234');
        $this->assertCount(2, $this->queued());

        ob_start();
        $this->runAdhocTasks(renormalise_values::class);
        ob_end_clean();
        $this->assertSame('+55 55 1234', $this->stored($field, $first)->charvalue);
        $this->assertSame('+55 55 1234', $this->stored($field, $second)->charvalue);
        $this->assertSame('+55 11 1234', $this->stored($field, $third)->charvalue);
        $this->assertSame(1, (int) $this->stored($field, $third)->timemodified, 'Control: one saved after the changes');
    }

    /**
     * A value a wrong mask left behind is rewritten once the right one follows the settings that stored it
     *
     * @return void
     */
    public function test_a_value_left_behind_follows_its_own_settings(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '0(99) 9999']);
        $course = $this->store($field, '0(62) 4502');
        $masks = [
            '(99) 99999' => '0(62) 4502',
            '99 99999' => '0(62) 4502',
            '0(99) 9999' => '0(62) 4502',
            '0 99 9999' => '0 62 4502',
        ];
        ob_start();
        foreach ($masks as $mask => $expected) {
            $this->configure($field, ['mask' => $mask]);
            $this->runAdhocTasks(renormalise_values::class);
            $this->assertSame($expected, $this->stored($field, $course)->charvalue, $mask);
        }
        ob_end_clean();
    }

    /**
     * "Typed characters only" does not show a value left behind as another one, nor does the next change store that one
     *
     * @return void
     */
    public function test_a_value_left_behind_is_shown_as_stored(): void {
        $field = $this->create_field(['preset' => 'custom', 'mask' => '0(99) 9999']);
        $course = $this->store($field, '0(62) 4502');
        $shown = fn(): string => data_controller::create(
            (int) $this->stored($field, $course)->id,
            null,
            \core_customfield\field_controller::create((int) $field->get('id'))
        )->export_value();
        $wrong = ['preset' => 'custom', 'mask' => '(99) 99999'];
        ob_start();
        foreach (['raw', 'masked', 'raw'] as $storeformat) {
            $this->configure($field, $wrong + ['storeformat' => $storeformat]);
            $this->runAdhocTasks(renormalise_values::class);
            $this->assertSame('0(62) 4502', $this->stored($field, $course)->charvalue, $storeformat);
            $this->assertSame('0(62) 4502', $shown(), $storeformat);
        }
        // Control: the settings that stored it, then their own typed characters.
        foreach (['masked' => '0(62) 4502', 'raw' => '624502'] as $storeformat => $expected) {
            $this->configure($field, ['mask' => '0(99) 9999', 'storeformat' => $storeformat]);
            $this->runAdhocTasks(renormalise_values::class);
            $this->assertSame($expected, $this->stored($field, $course)->charvalue, $storeformat);
            $this->assertSame('0(62) 4502', $shown(), $storeformat);
        }
        ob_end_clean();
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
    public function test_a_mask_narrowed_to_a_prefix_keeps_its_values_in_use(): void {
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
