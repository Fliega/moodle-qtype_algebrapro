<!--
This file is part of Moodle - https://moodle.org/
Copyright 2026 Fliega (http://fliega.com). Author: Fliega.
License: GNU GPL v3 or later.
-->

# Changelog

## 1.0.6 (2027-01-01)

- The matrix builder keeps the entries of an answer that is there already, also above 6 by 6.
- Decimal commas inside of brackets, such as `sin(0,5)`, and raised digits such as `x¹²` and `10⁻³` are read.
- The preview no longer calls `1/0` or `sqrt(-4)` valid in a box for a number.
- The message for an answer that cannot be read names the box and the reason.
- Exponents with braces, and units with negative exponents, are shown correctly.
- Attempts with very long calculated variables open on the next page too.
- A tolerance smaller than 0.00000001 is refused instead of being stored as 0; a tolerance with a decimal comma works in the tests of a tree.
- The editing form stays usable when the server does not answer, and keeps the focus when a tree is renamed.
- The names of response trees are checked for their length of up to 20 characters while typing, not only when saving.
- The link of the log entry for an import opens the list of the right category.
- Migration: long names, signs such as "<", and the way back after an ended login.

## 1.0.5 (2026-12-26)

Please check questions that were edited with an earlier version: see the first point.

- The editing form shows the stored type and width of every answer box. Before, it always showed "Algebraic expression" and
  20, and saving the form made this permanent. Students could then not enter units any more. The update sets boxes that a
  test for units reads back to "Value with units". Number and matrix boxes that were changed this way still mark
  answers, but have to be set back by hand. Please read [UPGRADING.md](UPGRADING.md) before you regrade such a question.
- Small numbers are compared with regard to their size. Before, all values far below 1 counted as equal, so 0 was
  accepted for the Planck constant. Now numbers below 1 may differ by the tolerance, but by no more than 0.1 % of the
  number, or by the tolerance in relation to the number if that is more. Usual roundings such as 0.01667 for 1/60 are
  right as before. The same goes for `SigFigs` and for equations with very different factors. Marks of finished attempts
  only change with a regrade.
- Random variables calculated from very small numbers, such as the quotient of two physical constants, no longer become 0,
  and small numbers keep all their digits. This holds for new attempts; existing ones keep the numbers they showed.
- Units accept a decimal comma: `9,81 m/s^2` was shown as valid but got no marks.
- An answer exactly at the edge of the tolerance is accepted on both sides, such as 1.05 and 0.95 for 1, or 0.475 for 0.5, with a
  tolerance of 0.05.
- `EqualComAss` accepts `-1 + x` for `x - 1`. The place of a minus sign does not matter.
- A regrade after a correction uses the corrected variables. The random numbers stay as the student saw them, and so does
  every value the correction does not touch. When a random variable is assigned twice, or when an own function draws a
  random number, all values stay as they were. A regrade with a renamed answer box is refused with an explanation,
  because the answers would be lost.
- The live preview reads answers exactly like the server: `2xy^2`, equations, roots, nested fractions, `log(x)` as the
  natural logarithm, `6.6e-34`, and units, where it called unknown ones valid. An outdated "valid" note goes at once.
- The editing form stays open when the session has ended or the server does not answer. Before, the variant preview and the
  stress test led to the login page and everything typed was lost.
- The matrix builder reads a decimal comma in an entry. Before, `1,5` and `2,5` in a column vector became a 2 by 2 matrix.
- The syntax hint of an imported STACK question is kept when the question is edited, and removed when a template is taken.
- Links to an activity in the feedback of a response tree lead to the copy of the activity after a restore or a course copy.
  Before, the restored question contained a placeholder such as `$@PAGEVIEWBYID*12@$` instead of the address. Questions
  restored with an earlier version keep it: please correct the link in the feedback, or restore the backup again.
- Headings of response trees can be read in dark mode, and the preview has no needless scroll bar.

## 1.0.4 (2026-12-25)

- The statistics report of a quiz works for AlgebraPro questions. The question type did not tell Moodle which paths of a
  response tree exist, so the report raised "Unexpected class id encountered" and listed answers as unknown. Every path is
  now listed; trees with more than 100 paths are grouped by the last note.
- A matrix whose row ends with 1, such as the identity matrix, is shown complete in question texts and feedback. The last 1 of a
  row was missing. The same goes for a 1 in front of signs such as \le or \pm. Grading was not affected.

## 1.0.3 (2026-12-24)

- Answers are marked correctly on PHP 8.2. The built-in CAS used a function that exists from PHP 8.3 on, so on PHP 8.2
  most answer tests ended with an error and right answers got no marks. Attempts marked on such a server need a regrade.

## 1.0.2 (2026-12-23)

- Privacy: the settings an author last used for new questions (default mark, penalty, variables, tolerance, decimal
  comma, keypad and number of variants) are declared in the privacy registry and included in data exports. Before, the
  plugin stated that it stores no personal data.

## 1.0.1 (2026-12-23)

- Security: the work the built-in CAS spends on one answer is limited. Some short answers could keep the server
  busy for a long time, or use up its memory, while they were differentiated, expanded or split into names. Such an
  answer now ends the answer test with the note `toolarge` and gets no marks for that node. Answers of a usual length are
  far below the limit, and their grades do not change.
- Security: feedback of response trees outside the question text follows the review options of the activity. The
  percentage, the icon and the coloured border no longer appear while marks or correctness are hidden.
- A placeholder such as `[[input:ans2]]` typed into an answer box stays plain text.
- Response trees with many shared branches are checked quickly when a question is saved.
- Accessibility: the plain-text form of an answer in the live preview has enough contrast on coloured backgrounds.

## 1.0.0 (2026-12-15)

First release, for Moodle 5.0 to 5.3.

- AlgebraPro question type with algebraic, numeric, matrix and units answer boxes.
- Built-in PHP CAS with 17 answer tests, random variables and response trees.
- Live input preview, maths keypad and matrix builder for students.
- Starter templates, variant preview and stress test on the editing form.
- STACK migration page with compatibility report, XML import and duplication.
- Backup and restore, Moodle XML import and export, events and privacy provider.
