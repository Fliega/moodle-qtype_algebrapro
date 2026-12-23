<!--
This file is part of Moodle - https://moodle.org/
Copyright 2026 Fliega (https://github.com/Fliega). Author: Fliega.
License: GNU GPL v3 or later.
-->

# AlgebraPro question type for Moodle

Randomised maths questions with live input preview, a visual response tree editor and a STACK migration path. Pure PHP, no external CAS server.

![Moodle 5.0 – 5.3](https://img.shields.io/badge/Moodle-5.0%20%E2%80%93%205.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
[![CI](https://github.com/Fliega/moodle-qtype_algebrapro/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_algebrapro/actions/workflows/ci.yml)
![License GPL v3+](https://img.shields.io/badge/license-GPL%20v3%2B-blue)

AlgebraPro (`qtype_algebrapro`) lets teachers write maths questions where students type expressions, matrices or quantities with units, and get marked on mathematical meaning rather than exact text. Each question can draw random values for every student, and response trees award partial credit for typical mistakes with targeted feedback.

It is built for sites that run large maths exams: all evaluation happens in PHP inside Moodle, so there is no Maxima installation, no CAS server to scale for the 9:00 quiz start, and no external network dependency in an exam room. Sites that already use STACK can copy their questions into AlgebraPro and check each copy before students see it.

## Key features

- **Student input with live preview.** Typed answers are rendered as formatted maths while the student types (MathJax), with syntax messages in plain words such as "missing closing bracket" or "use * between 2 and x". Implicit multiplication, `sin^2(x)`, decimal commas and function names are understood.
- **Maths keypad and matrix builder.** An optional keypad inserts fractions, roots, powers and functions at the cursor. The matrix builder opens a dialog with a grid, size presets, raw syntax with copy, and a dimension check.
- **Answer tests.** 17 tests: AlgEquiv, EqualComAss, CasEqual, Expanded, FacForm, Diff, Int, NumRelative, NumAbsolute, SigFigs, GT, GTE, Units, UnitsStrict, MatrixEquiv, String and StringSloppy.
- **Response trees.** A visual editor with one card per node, true and false branches side by side, score modes (set, add, subtract), answer notes, feedback variables, and live checks for unreachable nodes, loops and missing targets. Several trees per question with weights, so multi-part questions can mark follow-through.
- **Random variables.** `rand`, `rand_nonzero`, `rand_with_step`, `rand_with_prohib`, matrices and derived values such as `df = diff(f, x)`. Each variant is fixed by Moodle's variant number, so every student keeps the same values on review and regrade.
- **Authoring help.** Starter templates (chain rule, polynomial derivative, factorising, expanding, integrals, follow-through, matrix product, units), a variant preview that shows values and marks the model answers, and a stress test that runs every variant (up to 1000) and reports division by zero, undefined values and wrong model answers before the exam.
- **STACK migration.** An admin page lists STACK questions from all question banks with a compatibility status, previews and stress-tests the converted copy, and duplicates selected questions as AlgebraPro questions. STACK XML exports can be imported directly. Original questions and student attempts are not changed.
- **Moodle integration.** Interactive, adaptive and deferred behaviours, hints with parts to clear, combined feedback, backup and restore, Moodle XML import and export, events for migration actions, privacy API.

## Use cases

- A first-year analysis course ("Grundlagen der Analysis") with weekly randomised derivative and integral practice.
- A large written-exam replacement where 1,500 students start the same quiz at once on a site without a CAS server.
- An engineering department that needs answers with units ("9.81 m/s^2") and significant figures.
- A faculty moving from STACK that wants to try a second question type on a copy of its question bank without touching existing quizzes.

## Screenshots

Student view with the keypad open and the live preview:

![Student answer with keypad and live preview](docs/screenshots/student-live-preview.png)

Feedback from a response tree after a partially correct answer:

![Partial credit feedback](docs/screenshots/student-feedback.png)

Matrix builder:

![Matrix builder dialog](docs/screenshots/matrix-builder.png)

Editing form: random variables with the variant preview, the response tree editor and the stress test:

![Variant preview](docs/screenshots/variant-preview.png)

![Response tree editor](docs/screenshots/authoring-response-tree.png)

![Stress test result](docs/screenshots/stress-test.png)

STACK migration list and the report for one question:

![Migrate STACK questions](docs/screenshots/migration.png)

![Migration report](docs/screenshots/migration-report.png)

## Requirements

- Moodle 5.0, 5.1, 5.2 or 5.3 (`$plugin->requires = 2025041400`).
- PHP 8.2 or later (as required by Moodle 5.0+).
- No other plugins. The MathJax filter (`filter_mathjaxloader`, part of core) should be enabled for formatted maths. Without it, the preview shows plain text.
- STACK (`qtype_stack`) is optional. The migration page reads its tables when they exist.

### Why not Moodle 4.5

Moodle 4.5 was checked and is not supported. The question editing form, the migration page and the dialogs use Bootstrap 5.3 markup and helpers that 4.5 (Bootstrap 4) does not ship, and the migration list is built on the shared question banks (`mod_qbank`) introduced in 5.0. Supporting 4.5 would mean a second set of templates and a second question bank lookup, which is a larger risk for exam sites than requiring 5.0.

## Installation

1. Download the zip and unpack it so that the folder is `question/type/algebrapro` (Moodle 5.1 and later: `public/question/type/algebrapro`). Or install the zip from *Site administration > Plugins > Install plugins*.
2. Visit *Site administration > Notifications* to finish the installation.
3. Optional: review the defaults under *Site administration > Plugins > Question types > AlgebraPro > Settings*.

To build the JavaScript after changing files in `amd/src`, run `npx grunt amd` from the Moodle root.

### Quick start

1. In a question bank, choose *Create a new question > AlgebraPro*.
2. Pick a starter template, for example *Calculus: single derivative with chain rule diagnostics*. The question text, variables, answer box and response tree are filled in.
3. Click *Preview variant* to see the values and the marks of the model answer, then *Run stress test*.
4. Save and add the question to a quiz.

### Configuration

| Setting | Default | Purpose |
|---|---|---|
| Relative tolerance | 0.00001 | Default tolerance for numerical equivalence in new questions. |
| Decimal comma | Yes | Accept `3,5` as a decimal number in new questions, as used in German-speaking courses. |
| Maths keypad | Yes | Show the keypad button next to answer boxes in new questions. |
| Number of variants | 50 | Default number of random variants in new questions. |
| Live preview | Yes | Render the student's answer while typing. Turn off to reduce browser work on very old devices. |

### Uninstalling

Delete all AlgebraPro questions or move them to another type, then uninstall from *Site administration > Plugins > Plugins overview*. The plugin's tables and settings are removed. Questions that were duplicated from STACK are independent questions and are removed with the plugin; the STACK originals stay.

## Capabilities and roles

| Capability | Default roles | Purpose |
|---|---|---|
| `qtype/algebrapro:migrate` | Manager | Use the *Migrate STACK questions* page. Duplicating also needs `moodle/question:add` in the target category. |

Creating and editing AlgebraPro questions uses the core question capabilities (`moodle/question:add`, `moodle/question:editmine`, `moodle/question:editall`).

## Web services

Both functions are AJAX-only (`ajax => true`) and used by the editing form. They need a login and one of the question editing capabilities in the given context. They do not write to the database, so no external service or token is created.

### `qtype_algebrapro_preview_variant`

Evaluates one variant of the question being edited and marks its model answers.

| Parameter | Type | Description |
|---|---|---|
| `contextid` | int | Context of the question category |
| `questiontext` | raw | Question text (HTML) |
| `randomvars` | raw | Random variables |
| `variables` | raw | Student variables, comma-separated |
| `inputs` | raw | Answer boxes as JSON |
| `prts` | raw | Response trees as JSON |
| `tolerance` | float | Relative tolerance |
| `seed` | int | Variant number, 1 or more |

Example request:

```json
[{"methodname": "qtype_algebrapro_preview_variant", "args": {
  "contextid": 42, "questiontext": "<p>Differentiate \\(\\sin({a}x^2)\\).</p><p>[[input:ans1]]</p>",
  "randomvars": "a = rand_nonzero(-5, 5)\nf = sin(a*x^2)\ndf = diff(f, x)", "variables": "x",
  "inputs": "[{\"name\":\"ans1\",\"type\":\"algebraic\",\"model\":\"df\"}]",
  "prts": "[...]", "tolerance": 0.00001, "seed": 3}}]
```

The response contains `ok`, `problems`, the evaluated `variables` (name and value), the rendered `questiontext`, the model answers and the score of each response tree.

### `qtype_algebrapro_stress_test`

Evaluates variants 1 to `numvariants` (at most 1000, with a time limit) and reports problems. Same parameters as above, with `numvariants` instead of `seed`.

Response: `total`, `checked`, `passed`, `failures` (list of `seed` and `message`), `timedout`, `ms`.

Errors: `invalidparameter` when a text is longer than 200,000 characters, `nopermissions` without a question editing capability, and `requireloginerror`. Problems in the question itself, such as malformed JSON or division by zero in a variant, are reported in the result rather than as exceptions.

## Privacy

AlgebraPro stores no personal data of its own. Student answers are stored by the core question engine, which handles export and deletion. The plugin implements the null privacy provider.

## Known limitations

- The work for one answer test is limited, so that no answer can block the server. An answer test that needs more ends with the note `toolarge` and counts as not passed. Usual answers, also long ones with dozens of terms and factors, stay far below the limit.
- The built-in CAS covers the algebra and calculus used in typical first and second-year questions. It does not solve equations, compute limits or integrate symbolically: `Int` checks an answer by differentiating it, and target values must be given as expressions or computed with `diff`, `subst`, `expand` and the matrix functions.
- Equivalence of expressions is decided by exact simplification where possible and otherwise by evaluating both sides at several random points. This is reliable for the usual elementary functions, but two expressions that differ only on a set of points (for example at a removable singularity) are treated as equal.
- STACK questions that use `desolve`, `solve`, `limit`, `integrate`, list functions, `[[if]]` and `[[foreach]]` blocks, plots or JSXGraph are marked *Needs workaround*. The report names the feature and a suggested change; the copy is still possible.
- No Moodle App support yet: the app offers to open AlgebraPro questions in the browser.

## Roadmap

- Equation and inequality answers with solution-set comparison.
- Symbolic limits and definite integrals for teacher values.
- Plot input (sketch a graph) and graph display in question text.
- Moodle App support for the keypad and live preview.
- Report builder datasource for answer-note statistics per response tree node.

## Contributing

Issues and pull requests are welcome on GitHub. Please run `moodle-plugin-ci` locally (codechecker, phpdoc, mustache, grunt, PHPUnit and Behat) and keep the built AMD files in sync with `amd/src`.

## License and author

Copyright 2026 [Fliega](https://github.com/Fliega).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

Use at your own risk.
