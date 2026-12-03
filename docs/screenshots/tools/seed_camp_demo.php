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
 * Seed the demo data behind the CAMP screenshots (development sites only, CLI).
 *
 * Builds a course custom field category "Course catalogue codes" with two pattern fields (a
 * catalogue code with the custom mask AAA-9999 and a funding reference with the custom mask
 * AA-9999/99 plus a regular expression), a course category and seven courses: six with valid
 * values and one with no funding reference yet, for the validation shot.
 *
 * Prefix: every course record is found again by "CFPDEMO" (course idnumber and shortname, course
 * category idnumber); the field category by its name and the fields by their short names
 * (cataloguecode, fundingref), unprefixed because the screenshots show them. Idempotent
 * and additive: a second run creates nothing, and a record it did not create is never changed.
 *
 * Usage, piped to the stack's PHP CLI:
 *   docker exec -i -u www-data m503-webserver-1 php < docs/screenshots/tools/seed_camp_demo.php
 *
 * @package    customfield_pattern
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

\core\session\manager::set_user(get_admin());
$gen = new testing_data_generator();
$cfgen = $gen->get_plugin_generator('core_customfield');

$categoryname = 'Course catalogue codes';
$handler = \core_course\customfield\course_handler::create();

// The field category: found by name, created when missing.
$category = null;
foreach ($handler->get_categories_with_fields() as $candidate) {
    if ($candidate->get('name') === $categoryname) {
        $category = $candidate;
    }
}
if ($category) {
    mtrace("Found field category: {$categoryname}");
} else {
    $category = $cfgen->create_category(['name' => $categoryname]);
    mtrace("Created field category: {$categoryname}");
}

$fielddefs = [
    'cataloguecode' => [
        'name' => 'Catalogue code',
        'description' => '<p>Three letters for the department and four digits, for example BIO-2041.</p>',
        'configdata' => [
            'preset' => 'custom',
            'mask' => 'AAA-9999',
            'regex' => '[A-Z]{3}-[0-9]{4}',
            'regexerror' => 'Use capital letters, for example BIO-2041.',
            'storeformat' => 'masked',
            'displaysize' => 20,
            'maxlength' => 8,
            'visibility' => 2,
        ],
    ],
    'fundingref' => [
        'name' => 'Funding reference',
        'description' => '<p>Funding stream (GR, FR or ST), a four digit grant number and the year.</p>',
        'configdata' => [
            'preset' => 'custom',
            'mask' => 'AA-9999/99',
            'regex' => '(GR|FR|ST)-[0-9]{4}/[0-9]{2}',
            'regexerror' => 'A funding reference starts with GR, FR or ST, for example GR-2041/26.',
            'storeformat' => 'masked',
            'displaysize' => 20,
            'maxlength' => 10,
            'visibility' => 2,
        ],
    ],
];

$existing = [];
foreach ($handler->get_fields() as $field) {
    $existing[$field->get('shortname')] = $field;
}
foreach ($fielddefs as $shortname => $def) {
    if (isset($existing[$shortname])) {
        mtrace("Found field: {$shortname}");
        continue;
    }
    $cfgen->create_field([
        'categoryid' => $category->get('id'),
        'type' => 'pattern',
        'shortname' => $shortname,
        'name' => $def['name'],
        'description' => $def['description'],
        'configdata' => $def['configdata'],
    ]);
    mtrace("Created field: {$shortname}");
}

// The course category.
$catidnumber = 'CFPDEMO-CAT';
$cat = $DB->get_record('course_categories', ['idnumber' => $catidnumber]);
if ($cat) {
    mtrace("Found course category: {$catidnumber}");
} else {
    $cat = $gen->create_category(['name' => 'Faculty of Science', 'idnumber' => $catidnumber]);
    mtrace("Created course category: {$catidnumber}");
}

$courses = [
    ['CFPDEMO-BIO', 'Cell Biology and Genetics', 'BIO-2041', 'GR-2041/26'],
    ['CFPDEMO-CHE', 'Organic Chemistry Laboratory', 'CHE-3102', 'FR-1187/25'],
    ['CFPDEMO-PHY', 'Classical Mechanics', 'PHY-1015', 'GR-0933/26'],
    ['CFPDEMO-MAT', 'Linear Algebra for Scientists', 'MAT-2210', 'ST-4420/26'],
    ['CFPDEMO-GEO', 'Introduction to Earth Systems', 'GEO-1008', 'FR-2305/25'],
    ['CFPDEMO-STA', 'Statistics for Field Research', 'STA-3377', 'ST-5018/26'],
    ['CFPDEMO-ART', 'Scientific Illustration', 'ART-1120', ''],
];
foreach ($courses as [$idnumber, $fullname, $code, $funding]) {
    if ($DB->record_exists('course', ['idnumber' => $idnumber])) {
        mtrace("Found course: {$idnumber}");
        continue;
    }
    $gen->create_course([
        'fullname' => $fullname,
        'shortname' => $idnumber,
        'idnumber' => $idnumber,
        'category' => $cat->id,
        'summary' => 'An undergraduate course of the Faculty of Science.',
        'customfield_cataloguecode' => $code,
        'customfield_fundingref' => $funding,
    ]);
    mtrace("Created course: {$idnumber} ({$code}, {$funding})");
}
