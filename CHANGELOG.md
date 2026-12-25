<!--
This file is part of Moodle - https://moodle.org/
Copyright 2026 Fliega (https://github.com/Fliega). Author: Fliega.
License: GNU GPL v3 or later.
-->

# Changelog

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
