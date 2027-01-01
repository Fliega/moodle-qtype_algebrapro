# Copyright 2026 Fliega (http://fliega.com), author Fliega.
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
      | Ableitungen      | algebrapro | Matrixprodukt            | matrix     |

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

  @javascript
  Scenario: A matrix is changed in the matrix builder without losing its entries
    When I am on the "Matrixprodukt" "core_question > preview" page logged in as teacher
    And I set the field "Answer ans1" to "[[5, 4, 9], [1, 2, 9]]"
    And I click on "Maths keypad" "button"
    And I click on "Insert matrix" "button"
    Then the field with xpath "//input[@aria-label='Row 1, column 1']" matches value "5"
    And the field with xpath "//input[@aria-label='Row 2, column 3']" matches value "9"
    And I set the field "Columns" to "2"
    And I set the field with xpath "//input[@aria-label='Row 2, column 2']" to "sqrt(2,25) + 0,5"
    And I click on "Insert into answer" "button" in the ".modal-dialog" "css_element"
    And the field "Answer ans1" matches value "[[5, 4], [1, sqrt(2.25) + 0.5]]"
    And I press "Submit and finish"
    And I should see "Correct."

  @javascript
  Scenario: Two questions on one page of a quiz keep their own answers
    Given the following "activities" exist:
      | activity | name         | course | idnumber | preferredbehaviour |
      | quiz     | Probeklausur | GDA    | quiz1    | deferredfeedback   |
    And quiz "Probeklausur" contains the following questions:
      | question                 | page |
      | Ableitung eines Polynoms | 1    |
      | Matrixprodukt            | 1    |
    And the following "users" exist:
      | username | firstname | lastname |
      | student  | Zoë       | Weiß     |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | GDA    | student |
    When I am on the "Probeklausur" "mod_quiz > View" page logged in as student
    And I press "Attempt quiz"
    And I set the field "Answer ans1" in the "//div[contains(@class, 'algebrapro')][1]" "xpath_element" to "6x¹ - 1"
    And I set the field "Answer ans1" in the "//div[contains(@class, 'algebrapro')][2]" "xpath_element" to "[[5, 4], [1, 2]]"
    Then I should see "6*x^1 - 1"
    And I should not see "Correct derivative!"
    And I press "Finish attempt"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And I should see "Correct derivative!"
    And I should see "2.00/2.00"
