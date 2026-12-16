@qtype @qtype_algebrapro
Feature: Migrate STACK questions to AlgebraPro
  # Copyright 2026 Fliega (https://github.com/Fliega), author Fliega.
  As an administrator
  In order to move from STACK to AlgebraPro
  I need to import STACK questions and see what needs attention

  Background:
    Given the following "courses" exist:
      | fullname                  | shortname |
      | Grundlagen der Statistik  | GDS       |
    And the following "activities" exist:
      | activity | name           | course | idnumber |
      | qbank    | Statistik bank | GDS    | qbank1   |
    And the following "question categories" exist:
      | contextlevel    | reference | name      |
      | Activity module | qbank1    | Klausur   |

  Scenario: The migration page explains what happens
    When I log in as "admin"
    And I navigate to "Plugins > Question types > AlgebraPro > Migrate STACK questions" in site administration
    Then I should see "Migrate STACK questions to AlgebraPro"
    And I should see "Student attempts and quiz results stay with the STACK questions."

  @javascript @_file_upload
  Scenario: Import a STACK XML file
    When I log in as "admin"
    And I navigate to "Plugins > Question types > AlgebraPro > Migrate STACK questions" in site administration
    And I follow "Import STACK XML file"
    And I upload "question/type/algebrapro/tests/fixtures/stack_questions.xml" file to "Moodle XML file" filemanager
    And I set the field "Import into" to "Klausur"
    And I press "Import STACK XML file"
    Then I should see "3 STACK question(s) imported as AlgebraPro questions. 1 question(s) of other types were skipped."
    And I should see "Ready to migrate"
    And I should see "Needs workaround"
