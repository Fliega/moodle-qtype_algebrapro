@qtype @qtype_algebrapro
Feature: Create and edit AlgebraPro questions
  # Copyright 2026 Fliega (https://github.com/Fliega), author Fliega.
  As a teacher
  In order to write randomised algebra questions
  I need to create them with a template, preview variants and run the stress test

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher  | James     | Carter   | teacher@example.com  |
    And the following "courses" exist:
      | fullname          | shortname |
      | Advanced Calculus | AC        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | AC     | editingteacher |
    And the following "activities" exist:
      | activity | name          | course | idnumber |
      | qbank    | Calculus bank | AC     | qbank1   |

  Scenario: Create a question with the form
    When I am on the "Calculus bank" "core_question > question bank" page logged in as teacher
    And I add a "AlgebraPro" question filling the form with:
      | Question name | Ableitung                                                           |
      | Question text | <p>Differentiate x^2.</p><p>[[input:ans1]] [[validation:ans1]]</p> |
      | inputmodel[0] | 2*x                                                                 |
      | Response trees | [{"name":"prt1","nodes":[{"id":1,"test":"AlgEquiv","sans":"ans1","tans":"2*x"}]}] |
    Then I should see "Ableitung"

  Scenario: Invalid definitions are reported next to their fields
    When I am on the "Calculus bank" "core_question > question bank" page logged in as teacher
    And I add a "AlgebraPro" question filling the form with:
      | Question name | Broken                     |
      | Question text | <p>No answer box here.</p> |
      | inputmodel[0] | 2*x                        |
    Then I should see "The answer box \"ans1\" is not in the question text."

  @javascript
  Scenario: Start from a template and run the stress test
    When I am on the "Calculus bank" "core_question > question bank" page logged in as teacher
    And I press "Create a new question ..."
    And I set the field "AlgebraPro" to "1"
    And I click on ".submitbutton" "css_element"
    And I set the field "Start from a template" to "Calculus: single derivative with chain rule diagnostics"
    And I click on "Apply" "button" in the "Apply template" "dialogue"
    Then the field "Random variables" matches multiline:
      """
      a = rand_nonzero(-5, 5)
      f = sin(a*x^2)
      df = diff(f, x)
      """
    And I should see "Response tree 1"
    And I press "Run stress test"
    And I should see "50/50 variants passed"
    And I press "Preview variant"
    And I should see "Variant 1"
    And I press "id_submitbutton"
    And I should see "Calculus: single derivative with chain rule diagnostics"
