# Listing for the Moodle plugins directory

## Name

AlgebraPro: maths question type with algebraic answers

## Short summary

Maths question type for Moodle 5.0 to 5.3: marks algebraic expressions, matrices, numbers and units automatically, with random values and partial credit. No separate algebra server is needed.

## Description

2(x+1), 2x+2 and 2+2x are the same answer. A question that compares text accepts one of them, and the teacher types in the others by hand until the list is long and still incomplete.

AlgebraPro compares what an answer means mathematically. It is made for algebra, calculus, linear algebra and science courses at school and in the first years of university.

### Marking rules you can choose

All answers are marked automatically. Seventeen tests are available, among them:

- equivalent to the model answer, in any form
- fully expanded, or factorised, when the form matters
- the derivative or an antiderivative of a given function
- a number within a relative or absolute tolerance, or with the right significant figures
- a quantity with a unit
- a matrix with the right entries

Tests are joined in a response tree. If the first test fails, the next can check for a typical mistake, for example a forgotten inner derivative, and give 40 percent with a hint about the chain rule. A question can have several answer boxes and several weighted trees, so later parts can be marked on the student's own earlier result.

### A different version for every student

Define random numbers, matrices and values calculated from them. Regrading and review use the same values as the attempt. Before anybody sees the question, a stress test goes through all versions, up to 1000, and reports divisions by zero and model answers that would be marked wrong.

Ten starter templates cover topics such as derivatives, factorising, integrals, matrix products, units and significant figures.

### Typing maths as a student

A preview shows the typed answer as a formula and explains problems such as a missing bracket. A keypad inserts fractions, roots and powers, and matrices are filled in on a grid. Implicit multiplication works, and a decimal comma can be allowed.

### Moving from STACK

If your site has STACK questions, managers can open Migrate STACK questions, see which ones convert fully and which need work, and copy them. XML exports can be imported too. The originals and all student attempts stay as they are. Questions that use plots, JSXGraph, equation solving or symbolic limits need changes by hand, and the report names the parts concerned.

### Installation and first question

1. Install the plugin. PHP 8.2 or later is required, but no other software or plugin.
2. Check that the MathJax filter of Moodle is on. Without it, formulas in the preview appear as plain text.
3. Review tolerance, decimal comma and keypad under Site administration > Plugins > Question types > AlgebraPro > Settings.
4. In a question bank, create an AlgebraPro question and pick a starter template.
5. Choose Preview variant, run the stress test, save, and add the question to a quiz.

### Access and privacy

Teachers need only the usual question bank permissions. The migration page has its own capability, `qtype/algebrapro:migrate`, given to managers by default.

Answers are evaluated on your Moodle server and stored with the quiz attempt. The plugin itself contacts no outside service. Moodle's MathJax filter loads its program files from a public delivery network unless your site hosts them; this is a setting of that filter. AlgebraPro remembers the form settings an author used last and includes them in Privacy API exports. Export and deletion of student answers are handled by Moodle itself.

### What the engine cannot do

- It does not solve equations, find limits or integrate symbolically. To mark an integral, it differentiates the student's answer.
- Where simplification does not settle a comparison, both expressions are evaluated at several random points. Two expressions that differ only at single points count as equal.
- Extremely large answers stop at a work limit and do not pass the test.
- Graphs cannot be drawn or shown by the question type.
- Moodle 4.5 and the Moodle App are not supported.

## Tags

maths question, algebra, calculus, question type, matrix, random variables, units, STACK migration

## Links

- Source code: https://github.com/Fliega/moodle-qtype_algebrapro
- Documentation: https://github.com/Fliega/moodle-qtype_algebrapro#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_algebrapro/issues
