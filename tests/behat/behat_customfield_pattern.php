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

/**
 * Behat steps of the plugin
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps of the plugin
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_customfield_pattern extends behat_base {
    /**
     * Put a value in a field at once, with the event a paste raises
     *
     * "I set the field" types key by key, which the formatter treats in another way.
     *
     * @When I paste :value into the pattern field :field
     * @param string $value
     * @param string $field label of the field
     * @return void
     */
    public function i_paste_into_the_pattern_field(string $value, string $field): void {
        $script = '{{ELEMENT}}.value = ' . json_encode($value) . ';'
            . '{{ELEMENT}}.dispatchEvent(new InputEvent("input", {bubbles: true, inputType: "insertFromPaste"}));';
        $this->execute_js_on_node($this->find_field($field), $script);
    }
}
