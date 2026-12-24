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

/**
 * Data controller of the pattern custom field: instance form element, validation and storage
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_controller extends \core_customfield\data_controller {
    /**
     * Return the name of the field where the information is stored
     *
     * @return string
     */
    public function datafield(): string {
        return 'charvalue';
    }

    /**
     * Add the text element, with the mask for the client-side formatter, to the instance form
     *
     * The input's attributes are {@see api::input_attributes()}: with a mask its maxlength is
     * the longest masked value, whatever the storage format, because the user always types into
     * the masked shape, and the configuration form already keeps the setting at or above what
     * the mask stores.
     *
     * @param \MoodleQuickForm $mform
     * @return void
     */
    public function instance_form_definition(\MoodleQuickForm $mform) {
        $field = $this->get_pattern_field();
        $elementname = $this->get_form_element_name();
        $config = $field->get_config();

        $attributes = ['size' => (int) $field->get_configdata_property('displaysize')] + api::input_attributes($config);

        $mform->addElement(api::element_type($config), $elementname, $field->get_formatted_name(), $attributes);
        $mform->setType($elementname, PARAM_TEXT);
        $default = (string) $this->get_default_value();
        if ($default !== '') {
            $mform->setDefault($elementname, $field->format_for_display($default));
        }
        if ($field->get_configdata_property('required')) {
            $mform->addRule($elementname, null, 'required', null, 'client');
        }
    }

    /**
     * Put the stored value in the form in its displayed (masked) shape
     *
     * @param \stdClass $instance the instance that has custom fields
     * @return void
     */
    public function instance_form_before_set_data(\stdClass $instance) {
        $instance->{$this->get_form_element_name()} = $this->get_pattern_field()->format_for_display((string) $this->get_value());
    }

    /**
     * Validate the submitted value; uniqueness is checked on the value as it would be stored
     *
     * @param array $data
     * @param array $files
     * @return array errors keyed by element name
     */
    public function instance_form_validation(array $data, array $files): array {
        $elementname = $this->get_form_element_name();
        $value = (string) ($data[$elementname] ?? '');
        if (trim($value) === '') {
            // Blank input is stored as '', and core compares it as typed: on MySQL and MariaDB
            // (PAD SPACE collations) '   ' equals every other instance's empty value.
            $data[$elementname] = '';
            return parent::instance_form_validation($data, $files);
        }

        $field = $this->get_pattern_field();
        $errors = [];
        $error = $field->validate_value($value);
        if ($error !== null) {
            $errors[$elementname] = $error;
        }

        // What is stored is normalised, so the uniqueness check must compare normalised values; a value handed back
        // as it is stored stays as it is ({@see self::instance_form_save()}).
        $data[$elementname] = $this->is_stored_value($value) ? (string) $this->get_value() : $field->normalise_value($value);
        return $errors + parent::instance_form_validation($data, $files);
    }

    /**
     * Save the submitted value normalised (trimmed, fitted into the mask, masked or raw), never one the pattern rejects
     *
     * The instance forms validate before they save, but other callers of the handler do not
     * (core_course_create_courses and core_course_update_courses, for example). A value the pattern
     * rejects is then not written and the stored one stays, because the next person to open the form
     * could not save it. Those callers have no error channel, so the refusal is reported to
     * developers only.
     *
     * Nothing is written when the value is the stored one, as the form was given it: it may predate the
     * current settings, whose mask could read it as another value.
     *
     * @param \stdClass $datanew data coming from the form
     * @return void
     */
    public function instance_form_save(\stdClass $datanew) {
        $elementname = $this->get_form_element_name();
        if (property_exists($datanew, $elementname)) {
            $field = $this->get_pattern_field();
            $value = (string) $datanew->{$elementname};
            if ($this->is_stored_value($value)) {
                return;
            }
            $error = $field->validate_value($value);
            if ($error !== null) {
                debugging("Custom field {$field->get('shortname')} of instance {$this->get('instanceid')} kept its stored " .
                    'value: ' . strip_tags($error), DEBUG_DEVELOPER);
                return;
            }
            // A copy: the handler passes the same object to every field of the instance.
            $datanew = clone $datanew;
            $datanew->{$elementname} = $field->normalise_value($value);
        }
        parent::instance_form_save($datanew);
    }

    /**
     * Whether a submitted value is the stored one, in its stored or its displayed shape
     *
     * @param string $value the submitted value
     * @return bool
     */
    private function is_stored_value(string $value): bool {
        // Without a row get_value() answers the field's default, which is stored nowhere.
        if (!$this->get('id')) {
            return false;
        }
        $stored = (string) $this->get_value();
        $shapes = [trim($stored), trim($this->get_pattern_field()->format_for_display($stored))];
        return in_array(trim($value), $shapes, true);
    }

    /**
     * Returns the default value as it would be stored in the database
     *
     * @return string
     */
    public function get_default_value() {
        return $this->get_pattern_field()->normalise_value((string) $this->get_field()->get_configdata_property('defaultvalue'));
    }

    /**
     * Returns the value in a human-readable format, the mask restored and the text escaped
     *
     * @return string|null value or null if empty
     */
    public function export_value() {
        $value = (string) $this->get_value();
        if ($this->is_empty($value)) {
            return null;
        }
        return format_string($this->get_pattern_field()->format_for_display($value), true, ['context' => $this->get_context()]);
    }

    /**
     * The field controller, typed as this plugin's
     *
     * @return field_controller
     */
    private function get_pattern_field(): field_controller {
        // The return type turns a foreign controller into a TypeError instead of an undefined method.
        return $this->get_field();
    }
}
