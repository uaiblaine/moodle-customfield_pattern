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

namespace customfield_pattern;

use core_customfield\category_controller;
use core_customfield_generator;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the data controller, through the course custom field handler
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(data_controller::class)]
final class data_controller_test extends \advanced_testcase {
    /** @var category_controller The course custom field category holding the fields. */
    private category_controller $category;

    /** @var field_controller[] Fields keyed by shortname. */
    private array $fields = [];

    /**
     * Create a CPF, a raw-stored CNPJ, a unique phone and a custom mask field with a regex
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        // The handler validates and saves every course field of the site, and a plugin (a theme among
        // them) may install its own on the test site: those fields would see the tests' partial form data.
        \core_course\customfield\course_handler::create()->delete_all();

        $generator = $this->get_generator();
        $this->category = $generator->create_category();
        $configs = [
            'cpf' => ['preset' => 'cpf'],
            'cnpj' => ['preset' => 'cnpj', 'storeformat' => 'raw'],
            'phone' => ['preset' => 'phone_br', 'uniquevalues' => 1],
            'code' => [
                'preset' => 'custom',
                'mask' => 'AA-99|AAA-999',
                'regex' => '[A-Z].*',
                'regexerror' => 'Start with a capital letter',
            ],
            'free' => ['maxlength' => 5, 'defaultvalue' => ' abc '],
        ];
        foreach ($configs as $shortname => $config) {
            $this->fields[$shortname] = $generator->create_field([
                'categoryid' => $this->category->get('id'),
                'shortname' => $shortname,
                'type' => 'pattern',
                'configdata' => $config + ['displaysize' => 30, 'maxlength' => 100],
            ]);
        }
    }

    /**
     * The mask module is required when the input is rendered, also after a fresh requirements manager.
     *
     * A dynamic form in a modal is defined first and rendered inside
     * start_collecting_javascript_requirements(), which swaps the requirements manager: a call made
     * during definition was lost and the mask never started in enrol_apply's application modal.
     *
     * @return void
     */
    public function test_the_mask_module_is_required_when_the_form_is_rendered(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/formslib.php');

        $data = \core_customfield\data_controller::create(0, null, $this->fields['cpf']);
        $free = \core_customfield\data_controller::create(0, null, $this->fields['free']);
        $form = new class (null, ['data' => [$data, $free]]) extends \moodleform {
            /**
             * Add the two questions.
             *
             * @return void
             */
            protected function definition() {
                foreach ($this->_customdata['data'] as $data) {
                    $data->instance_form_definition($this->_form);
                }
            }
        };

        // What core_form\external\dynamic_form::execute() does after building the form.
        $PAGE->set_url('/');
        $PAGE->start_collecting_javascript_requirements();
        $html = $form->render();
        $js = $PAGE->requires->get_end_code();

        $this->assertStringContainsString('customfield_pattern/mask', $js);
        $this->assertStringContainsString('data-customfield-pattern-mask="999.999.999-99"', $html);
        // The control: an unmasked question carries no mask attribute.
        $this->assertSame(1, substr_count($html, 'data-customfield-pattern-mask'));
    }

    /**
     * Get the custom field generator
     *
     * @return core_customfield_generator
     */
    private function get_generator(): core_customfield_generator {
        return $this->getDataGenerator()->get_plugin_generator('core_customfield');
    }

    /**
     * The data controller of one field for one course, read fresh from the handler
     *
     * @param int $courseid
     * @param string $shortname
     * @return data_controller
     */
    private function get_data(int $courseid, string $shortname): data_controller {
        $handler = $this->category->get_handler();
        foreach ($handler->get_instance_data($courseid, true) as $data) {
            if ($data->get_field()->get('shortname') === $shortname) {
                return $data;
            }
        }
        $this->fail("No data controller for {$shortname}");
    }

    /**
     * Saving through the course handler stores the normalised value and exports it masked
     *
     * @return void
     */
    public function test_handler_save_stores_normalised_values(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();

        $this->category->get_handler()->instance_form_save((object) [
            'id' => $course->id,
            'customfield_cpf' => ' 52998224725 ',
            'customfield_cnpj' => '12.abc.345/01de-35',
            'customfield_phone' => '31987654321',
            'customfield_code' => 'Abc123',
        ]);

        $stored = $DB->get_records_menu('customfield_data', ['instanceid' => $course->id], '', 'fieldid, charvalue');
        $this->assertSame('529.982.247-25', $stored[$this->fields['cpf']->get('id')]);
        $this->assertSame('12ABC34501DE35', $stored[$this->fields['cnpj']->get('id')]);
        $this->assertSame('(31) 98765-4321', $stored[$this->fields['phone']->get('id')]);
        $this->assertSame('Abc-123', $stored[$this->fields['code']->get('id')]);

        $this->assertSame('12ABC34501DE35', $this->get_data((int) $course->id, 'cnpj')->get_value());
        $this->assertSame('12.ABC.345/01DE-35', $this->get_data((int) $course->id, 'cnpj')->export_value());
        $this->assertSame('529.982.247-25', $this->get_data((int) $course->id, 'cpf')->export_value());
    }

    /**
     * core_course_update_courses and core_course_create_courses, which do not validate, never store a rejected value
     *
     * @return void
     */
    public function test_course_web_services_refuse_a_rejected_value(): void {
        global $DB;
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $course = $this->getDataGenerator()->create_course();
        $fieldid = $this->fields['cnpj']->get('id');
        $update = fn(string $value) => \core_external\external_api::call_external_function('core_course_update_courses', [
            'courses' => [['id' => $course->id, 'customfields' => [['shortname' => 'cnpj', 'value' => $value]]]],
        ]);
        $stored = fn(int $courseid) => $DB->get_field('customfield_data', 'charvalue', [
            'fieldid' => $fieldid, 'instanceid' => $courseid,
        ]);

        // Control: a valid value on the same call is stored.
        $this->assertFalse($update('12.abc.345/01de-35')['error']);
        $this->assertSame('12ABC34501DE35', $stored((int) $course->id));

        $this->assertFalse($update('00000000000000')['error']);
        $this->assertDebuggingCalled("Custom field cnpj of instance {$course->id} kept its stored value: " .
            get_string('errorcnpj', 'customfield_pattern'));
        $this->assertSame('12ABC34501DE35', $stored((int) $course->id));

        // An empty value still clears the field.
        $this->assertFalse($update('')['error']);
        $this->assertSame('', $stored((int) $course->id));

        $result = \core_external\external_api::call_external_function('core_course_create_courses', ['courses' => [[
            'fullname' => 'New', 'shortname' => 'new', 'categoryid' => $course->category,
            'customfields' => [['shortname' => 'cnpj', 'value' => '00000000000000']],
        ]]]);
        $this->assertFalse($result['error']);
        $this->assertDebuggingCalled();
        $this->assertFalse($stored((int) $result['data'][0]['id']));
    }

    /**
     * Saving again a stored value the current settings reject keeps it and reports nothing
     *
     * @return void
     */
    public function test_saving_the_stored_rejected_value_is_silent(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->get_generator()->add_instance_data($this->fields['cpf'], (int) $course->id, '529.982.247-25');
        $where = ['fieldid' => $this->fields['cpf']->get('id'), 'instanceid' => $course->id];
        $DB->set_field('customfield_data', 'charvalue', '529.982.247-26', $where);
        $handler = $this->category->get_handler();

        $handler->instance_form_save((object) ['id' => $course->id, 'customfield_cpf' => '529.982.247-26']);
        $this->assertDebuggingNotCalled();
        $this->assertSame('529.982.247-26', $DB->get_field('customfield_data', 'charvalue', $where));

        // Control: another rejected value is reported.
        $handler->instance_form_save((object) ['id' => $course->id, 'customfield_cpf' => '111.111.111-11']);
        $this->assertDebuggingCalled();
        $this->assertSame('529.982.247-26', $DB->get_field('customfield_data', 'charvalue', $where));
    }

    /**
     * A course without a value gets the default stored when the form is saved with it
     *
     * @return void
     */
    public function test_an_untouched_default_is_stored(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $where = ['fieldid' => $this->fields['free']->get('id'), 'instanceid' => $course->id];
        $this->assertFalse($DB->record_exists('customfield_data', $where));

        $this->category->get_handler()->instance_form_save((object) ['id' => $course->id, 'customfield_free' => 'abc']);
        $this->assertSame('abc', $DB->get_field('customfield_data', 'charvalue', $where));
    }

    /**
     * The handler's validation reports each rule on its element; valid values report nothing
     *
     * @return void
     */
    public function test_handler_validation(): void {
        $course = $this->getDataGenerator()->create_course();
        $handler = $this->category->get_handler();

        $errors = $handler->instance_form_validation([
            'id' => $course->id,
            'customfield_cpf' => '111.111.111-11',
            'customfield_cnpj' => '11.222.333/0001-82',
            'customfield_phone' => '319876543',
            'customfield_code' => 'ab12',
            'customfield_free' => 'abcdef',
        ], []);
        // Equals, not same: the handler's field order among equal sort orders is not part of the contract.
        $this->assertEquals([
            'customfield_cpf' => get_string('errorcpf', 'customfield_pattern'),
            'customfield_cnpj' => get_string('errorcnpj', 'customfield_pattern'),
            'customfield_phone' => get_string('errormask', 'customfield_pattern', '(99) 9999-9999 | (99) 99999-9999'),
            'customfield_code' => 'Start with a capital letter',
            'customfield_free' => get_string('errormaxlength', 'customfield_pattern', 5),
        ], $errors);

        // Control: valid values, typed in any accepted shape, and empty values pass.
        $errors = $handler->instance_form_validation([
            'id' => $course->id,
            'customfield_cpf' => '52998224725',
            'customfield_cnpj' => '12.ABC.345/01DE-35',
            'customfield_phone' => '(31) 3234-5678',
            'customfield_code' => 'AB12',
            'customfield_free' => '',
        ], []);
        $this->assertSame([], $errors);
    }

    /**
     * Uniqueness compares the value as it would be stored, not as it was typed
     *
     * @return void
     */
    public function test_uniqueness_compares_normalised_values(): void {
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $handler = $this->category->get_handler();
        $handler->instance_form_save((object) ['id' => $course1->id, 'customfield_phone' => '(31) 98765-4321']);

        $errors = $handler->instance_form_validation(['id' => $course2->id, 'customfield_phone' => '31987654321'], []);
        $this->assertSame(['customfield_phone' => get_string('erroruniquevalues', 'core_customfield')], $errors);

        // Control: another number is unique.
        $errors = $handler->instance_form_validation(['id' => $course2->id, 'customfield_phone' => '31987654320'], []);
        $this->assertSame([], $errors);
    }

    /**
     * Blank input is validated as the empty value it is stored as, so uniqueness is not checked
     *
     * On MySQL and MariaDB a uniqueness check of '   ' matches every empty value (PAD SPACE
     * collations), which this test sees on those databases; on every database it sees the check's
     * query, which a typed value does make (the control).
     *
     * @return void
     */
    public function test_blank_input_is_validated_as_empty(): void {
        global $DB;
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $handler = $this->category->get_handler();
        $handler->instance_form_save((object) ['id' => $course1->id, 'customfield_phone' => '']);
        $field = $this->fields['phone'];
        $data = \core_customfield\api::get_instance_fields_data([$field->get('id') => $field], $course2->id);
        $controller = $data[$field->get('id')];

        $reads = $DB->perf_get_reads();
        $errors = $controller->instance_form_validation(['id' => $course2->id, 'customfield_phone' => '   '], []);
        $this->assertSame([], $errors);
        $this->assertSame(0, $DB->perf_get_reads() - $reads, 'Blank input is not looked up');

        // Control: a typed value is looked up.
        $reads = $DB->perf_get_reads();
        $errors = $controller->instance_form_validation(['id' => $course2->id, 'customfield_phone' => '31987654321'], []);
        $this->assertSame([], $errors);
        $this->assertGreaterThan(0, $DB->perf_get_reads() - $reads);
    }

    /**
     * The form element carries the mask for the formatter, which is loaded once per page
     *
     * @return void
     */
    public function test_instance_form_definition(): void {
        global $CFG, $PAGE;
        require_once($CFG->libdir . '/formslib.php');
        $course = $this->getDataGenerator()->create_course();
        $mform = new \MoodleQuickForm('test', 'post', '');

        foreach (['cpf', 'cnpj', 'phone', 'free'] as $shortname) {
            $this->get_data((int) $course->id, $shortname)->instance_form_definition($mform);
        }

        $cpf = $mform->getElement('customfield_cpf');
        $this->assertSame('999.999.999-99', $cpf->getAttribute('data-customfield-pattern-mask'));
        $this->assertSame('999.999.999-99', $cpf->getAttribute('placeholder'));
        $this->assertSame('numeric', $cpf->getAttribute('inputmode'));
        $this->assertEquals(14, $cpf->getAttribute('maxlength'));

        $cnpj = $mform->getElement('customfield_cnpj');
        $this->assertSame('**.***.***/****-99', $cnpj->getAttribute('data-customfield-pattern-mask'));
        $this->assertNull($cnpj->getAttribute('inputmode'));

        $phone = $mform->getElement('customfield_phone');
        $this->assertSame('(99) 9999-9999|(99) 99999-9999', $phone->getAttribute('data-customfield-pattern-mask'));
        $this->assertEquals(15, $phone->getAttribute('maxlength'));

        // Control: a field without a mask has no mask attribute and keeps its maximum length.
        $free = $mform->getElement('customfield_free');
        $this->assertNull($free->getAttribute('data-customfield-pattern-mask'));
        $this->assertEquals(5, $free->getAttribute('maxlength'));

        $amdjscode = (new \ReflectionProperty($PAGE->requires, 'amdjscode'))->getValue($PAGE->requires);
        $calls = 0;
        foreach ($amdjscode as $code) {
            $calls += substr_count($code, "require(['customfield_pattern/mask']");
        }
        // Defining asks for nothing: the module is required when the input is rendered, see
        // test_the_mask_module_is_required_when_the_form_is_rendered().
        $this->assertSame(0, $calls);
    }

    /**
     * A raw-stored value goes into the form, and out of the default, in its masked shape
     *
     * @return void
     */
    public function test_form_data_and_default(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->get_generator()->add_instance_data($this->fields['cnpj'], (int) $course->id, '12abc34501de35');

        $instance = new \stdClass();
        $this->get_data((int) $course->id, 'cnpj')->instance_form_before_set_data($instance);
        $this->assertSame('12.ABC.345/01DE-35', $instance->customfield_cnpj);

        // The default value is stored normalised (trimmed) and shown when there is no data row.
        $free = $this->get_data((int) $course->id, 'free');
        $this->assertSame('abc', $free->get_default_value());
        $this->assertSame('abc', $free->export_value());
    }

    /**
     * An empty value is saved empty and exports as null
     *
     * @return void
     */
    public function test_empty_value(): void {
        $course = $this->getDataGenerator()->create_course();
        $data = $this->get_generator()->add_instance_data($this->fields['cpf'], (int) $course->id, '   ');
        $this->assertSame('', $data->get_value());
        $this->assertNull($data->export_value());
    }
}
