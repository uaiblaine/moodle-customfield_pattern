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
      | name  | category  | type    | shortname | configdata                                                                                                   |
      | Plate | Documents | pattern | plate     | {"preset":"custom","mask":"AAA-9999\|AAA9A99","storeformat":"masked","maxlength":"100","displaysize":"20"}   |
      | Phone | Documents | pattern | phone     | {"preset":"custom","mask":"+55 (99) 99999-9999","storeformat":"masked","maxlength":"100","displaysize":"20"} |
      | Toll  | Documents | pattern | toll      | {"preset":"custom","mask":"0800999999","storeformat":"masked","maxlength":"100","displaysize":"20"}          |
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

  Scenario: A number typed with the prefix of the mask is kept, and refused when digits are missing
    Given I am on the "C1" "course editing" page logged in as "admin"
    And I expand all fieldsets
    When I set the field "Phone" to "+55 (11) 99123-45"
    And I press "Save and display"
    Then I should see "The value does not match the expected format: +55 (99) 99999-9999."
    And the field "Phone" matches value "+55 (11) 99123-45"
    And I set the field "Phone" to "+55 (51) 99123-4567"
    And I press "Save and display"
    And I am on the "C1" "course editing" page
    And I expand all fieldsets
    And the field "Phone" matches value "+55 (51) 99123-4567"

  Scenario: A number whose mask has no punctuation is refused when digits are missing
    Given I am on the "C1" "course editing" page logged in as "admin"
    And I expand all fieldsets
    When I set the field "Toll" to "080012"
    And I press "Save and display"
    Then I should see "The value does not match the expected format: 0800999999."
    And the field "Toll" matches value "080012"
    And I set the field "Toll" to "0800123456"
    And I press "Save and display"
    And I am on the "C1" "course editing" page
    And I expand all fieldsets
    And the field "Toll" matches value "0800123456"

  Scenario: A pasted number the field would refuse is not turned into another one
    Given I am on the "C1" "course editing" page logged in as "admin"
    And I expand all fieldsets
    When I paste "+57 321 123 4567" into the pattern field "Phone"
    Then the field "Phone" matches value "+57 321 123 4567"
    And I press "Save and display"
    And I should see "The value does not match the expected format: +55 (99) 99999-9999."
    And the field "Phone" matches value "+57 321 123 4567"
    And I paste "51991234567" into the pattern field "Phone"
    And the field "Phone" matches value "+55 (51) 99123-4567"
    And I press "Save and display"
    And I am on the "C1" "course editing" page
    And I expand all fieldsets
    And the field "Phone" matches value "+55 (51) 99123-4567"
