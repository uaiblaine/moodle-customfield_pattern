@core_customfield @customfield @customfield_pattern @javascript
Feature: Typing into a Pattern custom field
  In order to fill in a value whose format has alternatives
  As a course editor
  I need the input to accept every value the field accepts

  Background:
    Given the following "custom field categories" exist:
      | name      | component   | area   | itemid |
      | Documents | core_course | course | 0      |
    And the following "custom fields" exist:
      | name  | category  | type    | shortname | configdata                                                                                                 |
      | Plate | Documents | pattern | plate     | {"preset":"custom","mask":"AAA-9999\|AAA9A99","storeformat":"masked","maxlength":"100","displaysize":"20"} |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |

  Scenario: Both alternatives of a mask that differ in letters and digits can be typed and saved
    Given I am on the "C1" "course editing" page logged in as "admin"
    And I expand all fieldsets
    When I set the field "Plate" to "ABC1D23"
    Then the field "Plate" matches value "ABC1D23"
    And I press "Save and display"
    And I am on the "C1" "course editing" page
    And I expand all fieldsets
    And the field "Plate" matches value "ABC1D23"
    And I set the field "Plate" to "ABC1234"
    And the field "Plate" matches value "ABC-1234"
    And I press "Save and display"
    And I am on the "C1" "course editing" page
    And I expand all fieldsets
    And the field "Plate" matches value "ABC-1234"
