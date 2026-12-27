# AlgebraPro question type for Moodle

A question type for randomised mathematics questions in which students enter expressions, matrices, numbers or
quantities with units. Answers are marked on their mathematical meaning by an evaluation engine written in PHP.

[![CI](https://github.com/Fliega/moodle-qtype_algebrapro/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-qtype_algebrapro/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-qtype_algebrapro?include_prereleases&label=release)](https://github.com/Fliega/moodle-qtype_algebrapro/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Web services](docs/web-services.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Student answer with the maths keypad and the live preview](docs/screenshots/student-live-preview.png)

## Overview

AlgebraPro lets teachers write mathematics questions that are marked on meaning rather than on exact text. Each question
can draw random values for every student, and response trees award partial credit for typical mistakes with targeted
feedback.

All evaluation happens in PHP inside Moodle. There is no Maxima installation, no separate computer algebra (CAS) server
to operate and no external network dependency. Sites that already use STACK can copy their questions into AlgebraPro and
check each copy before students see it.

## Features

### Student input

- Live preview of typed answers as formatted mathematics (MathJax), with syntax messages in plain words, for example for
  brackets that do not match
- Implicit multiplication, `sin^2(x)`, decimal commas and common function names
- Optional maths keypad that inserts fractions, roots, powers and functions at the cursor
- Matrix builder with a grid, size presets, raw syntax with copy, and a dimension check

### Marking

- 17 answer tests: AlgEquiv, EqualComAss, CasEqual, Expanded, FacForm, Diff, Int, NumRelative, NumAbsolute, SigFigs, GT,
  GTE, Units, UnitsStrict, MatrixEquiv, String and StringSloppy
- Response trees with true and false branches, score modes (set, add, subtract), answer notes and feedback variables
- Several weighted trees per question, so multi-part questions can mark follow-through

### Authoring

- Visual response tree editor with live checks for unreachable nodes, loops and missing targets
- Random variables: `rand`, `rand_nonzero`, `rand_with_step`, `rand_with_prohib`, matrices, and derived values such as
  `df = diff(f, x)`. Moodle's variant number fixes the values, so review and regrading use the same ones.
- Starter templates: chain rule, polynomial derivative, factorising, expanding, integrals, follow-through, matrix
  product, units, significant figures and differential equations
- Variant preview that shows the values and marks the model answers
- Stress test that evaluates up to 1000 variants and reports division by zero, undefined values and wrong model answers

### Integration

- Interactive, adaptive and deferred behaviours, hints that can clear wrong parts, and combined feedback
- STACK migration page and import of STACK XML exports, see [STACK migration](#stack-migration)
- Backup and restore, Moodle XML import and export, and events for migration actions

## Screenshots

**Feedback from a response tree after a partially correct answer**

![Answer marked with 40 percent and the feedback that the inner derivative is missing](docs/screenshots/student-feedback.png)

**Matrix builder**

![Matrix builder dialog with a grid for the entries](docs/screenshots/matrix-builder.png)

**Editing form: random variables with the variant preview**

![Random variables, the values of one variant and the mark of the model answer](docs/screenshots/variant-preview.png)

**Editing form: response tree editor and stress test**

![Response tree with three nodes, each with a true and a false branch](docs/screenshots/authoring-response-tree.png)

![Result of a stress test over all variants](docs/screenshots/stress-test.png)

**STACK migration: list of questions and the report for one question**

![List of STACK questions with their compatibility status](docs/screenshots/migration.png)

![Migration report of one STACK question](docs/screenshots/migration-report.png)

## Compatibility

| | |
| --- | --- |
| Component | `qtype_algebrapro` |
| Install path | `question/type/algebrapro` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.5 (stable) |
| Dependencies | None. STACK (`qtype_stack`) is optional; the migration page reads its tables when they exist. |

The MathJax filter (`filter_mathjaxloader`, part of Moodle) should be enabled for formatted mathematics. Without it, the
preview shows plain text.

Moodle 4.5 is not supported. The editing form, the migration page and the dialogs use Bootstrap 5 markup that Moodle 4.5
(Bootstrap 4) does not include, and the migration list is built on the shared question banks introduced in Moodle 5.0.

## Quality

| What | How much, version 1.0.5 |
| --- | --- |
| Unit tests | 183 tests with 622 checks on Moodle 5.3 (PostgreSQL and MariaDB) |
| Browser tests | 7 scenarios with 87 steps in Chrome on Moodle 5.3 |
| Mathematics | 206 pairs of inputs with the same meaning and 147 with another one compared with the expected mark; 4,135 inputs read by the live preview and by the server and compared; 200,000 pairs of numbers from 1e-40 to 1e6 marked with 1.0.4 and 1.0.5: every changed mark belongs to an answer that is off by more than 0.1 % and the tolerance, or to one exactly at the edge of the tolerance, which is now accepted |
| Trial with realistic data | 300 students, 15 questions of all box types, two quizzes with 300 attempts each: marks, reports, regrading, backup and two restores, copy, course reset and deletion of personal data |
| Update | Update from 1.0.4 with 600 attempts: marks, texts and stored values the same. A regrade of 9,000 answers changed only wrong answers for very small numbers, such as `0` for the Planck constant |
| Outages | Slow, hanging and refusing server and an ended session while the editing form is open: no request sent twice, nothing typed is lost |
| Security | Pages, reports and web services called as manager, teacher, tutor of one group, teacher without a group, student and visitor |

Not tested: Safari, Firefox and screen readers in this version, Moodle on Windows servers, and more than 300 students at
the same moment. The figures do not replace a trial on your own site. The [test
plan](https://github.com/Fliega/moodle-qtype_algebrapro/blob/main/docs/TEST_PLAN.md) describes all cases, the test data
and the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_algebrapro/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `question/type/algebrapro` (`public/question/type/algebrapro` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Optional: review the defaults for new questions, see [Configuration](#configuration).

To uninstall the plugin, delete all AlgebraPro questions, including copies of STACK questions, and then use
*Site administration > Plugins > Plugins overview*. Tables and settings are removed. The STACK originals stay.

## Configuration

*Site administration > Plugins > Question types > AlgebraPro > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Relative tolerance | 0.00001 | Default tolerance for numerical comparisons in new questions |
| Decimal comma | Yes | Accept `3,5` as a decimal number in new questions, as used in German-speaking courses |
| Maths keypad | Yes | Show the keypad button next to answer boxes in new questions |
| Number of variants | 50 | Default number of random variants in new questions |
| Live preview | Yes | Render the answer while the student types. The server checks the answer again on submission. |

## Quick start

1. In a question bank, choose *Create a new question > AlgebraPro*.
2. Select a starter template, for example *Calculus: single derivative with chain rule diagnostics*. The question text,
   variables, answer box and response tree are filled in.
3. Select *Preview variant* to see the values and the marks of the model answer, then run the stress test.
4. Save the question and add it to a quiz.

## STACK migration

The page *Migrate STACK questions* lists the latest version of the STACK questions in all question banks, previews and
stress-tests the converted copy, and duplicates selected questions as AlgebraPro questions in the same category. STACK
XML exports can be imported directly. Original questions and student attempts are not changed.

| Status | Meaning |
| --- | --- |
| Ready to migrate | All features of the question can be converted |
| Review after copy | Some features were approximated or dropped, for example assumptions or node penalties |
| Needs workaround | The question uses features AlgebraPro cannot evaluate, such as `desolve`, `solve`, `limit`, `integrate`, list functions, `[[if]]` and `[[foreach]]` blocks, plots or JSXGraph |

The report names each affected feature and, for common functions, a suggested change. Copying is possible with every
status. One page view reads at most 500 questions; the filters for question bank and category show the others.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `qtype/algebrapro:migrate` | Manager | Use the page *Migrate STACK questions*. Duplicating also needs `moodle/question:add` in the target category. |

Creating and editing questions uses the core capabilities `moodle/question:add`, `moodle/question:editmine` and
`moodle/question:editall`.

## Web services

Both functions are used by the editing form through AJAX. They need a login and one of the question capabilities above
in the given context, and they do not write to the database.

| Function | Purpose |
| --- | --- |
| `qtype_algebrapro_preview_variant` | Evaluates one variant of the question being edited and marks its model answers |
| `qtype_algebrapro_stress_test` | Evaluates up to 1000 variants and reports problems |

Parameters, responses and errors are described in [docs/web-services.md](docs/web-services.md).

## Security and privacy

- The work for one answer test is limited, so that a single answer cannot block the server.
- Feedback of response trees follows the review options of the activity.
- Student answers are stored by the Moodle question engine, which handles their export and deletion.
- The values an author last used for new questions (such as tolerance, decimal comma and number of variants) are kept as
  user preferences. The privacy provider declares them and includes them in data exports.

## Known limitations

- An answer test that needs more work than the limit allows ends with the note `toolarge` and counts as not passed.
  Usual answers, including long ones with dozens of terms and factors, stay far below the limit.
- The built-in engine covers the algebra and calculus of typical first and second-year questions. It does not solve
  equations, compute limits or integrate symbolically. `Int` checks an answer by differentiating it, and target values
  must be given as expressions or computed with `diff`, `subst`, `expand` and the matrix functions.
- Equivalence is decided by exact simplification where possible and otherwise by evaluating both sides at several random
  points. This is reliable for the usual elementary functions, but two expressions that differ only on a set of points
  (for example at a removable singularity) are treated as equal.
- A stress test stops after about 20 seconds and reports how many variants it checked.
- The Moodle app is not supported. AlgebraPro questions have to be answered in the browser.

## Roadmap

- Equation and inequality answers with comparison of solution sets
- Symbolic limits and definite integrals for teacher values
- Plot input and graph display in the question text
- Moodle app support for the keypad and the live preview
- Report builder data source for answer note statistics per response tree node

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
