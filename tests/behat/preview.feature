# Copyright 2026 Fliega (https://github.com/Fliega), author Fliega.
@qtype @qtype_algebrapro
Feature: Preview an AlgebraPro question
  As a teacher
  In order to check my AlgebraPro questions
  I need to preview them and see the live formula preview

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher  | Lena      | Müller   | teacher@example.com  |
    And the following "courses" exist:
      | fullname                  | shortname |
      | Grundlagen der Analysis   | GDA       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | GDA    | editingteacher |
    And the following "activities" exist:
      | activity | name           | course | idnumber |
      | qbank    | Analysis bank  | GDA    | qbank1   |
    And the following "question categories" exist:
      | contextlevel    | reference | name            |
      | Activity module | qbank1    | Ableitungen     |
    And the following "questions" exist:
      | questioncategory | qtype      | name                    | template   |
      | Ableitungen      | algebrapro | Ableitung eines Polynoms | derivative |

  @javascript @accessibility
  Scenario: Answer with live preview and keypad, then submit
    When I am on the "Ableitung eines Polynoms" "core_question > preview" page logged in as teacher
    And I set the field "Answer ans1" to "6x - 1"
    Then I should see "Valid maths syntax"
    And I set the field "Answer ans1" to "2x^2x"
    And I should see "2*x^2*x"
    And I set the field "Answer ans1" to "x = 2x + 1"
    And I should see "x = 2*x + 1"
    And I set the field "Answer ans1" to "\sqrt[3]{x} - \frac{1}{\frac{x}{2}}"
    And I should see "x^(1/3) - 1/(x/2)"
    And I set the field "Answer ans1" to "sin x"
    And I should see "sin is a function. Put its argument in brackets"
    And I set the field "Answer ans1" to ""
    And I click on "Maths keypad" "button"
    And I click on "Pi" "button"
    And the field "Answer ans1" matches value "pi"
    And I set the field "Answer ans1" to "6x - 1"
    And I press "Submit and finish"
    And I should see "Correct derivative!"
    And the page should meet accessibility standards with "wcag2a, wcag2aa" extra tests

  Scenario: Partial credit for a common mistake
    When I am on the "Ableitung eines Polynoms" "core_question > preview" page logged in as teacher
    And I set the field "Answer ans1" to "6x"
    And I press "Submit and finish"
    Then I should see "Check the derivative of the linear term."
    And I should see "Mark 0.50 out of 1.00"
