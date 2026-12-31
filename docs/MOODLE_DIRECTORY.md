# Listing for the Moodle Marketplace

## Name

AlgebraPro: maths question type with algebraic answers

## Short summary

Maths question type for Moodle quizzes. Marks algebraic expressions, derivatives, matrices, numbers and units by their meaning, with random values and partial marks. No Maxima or separate algebra server. Moodle 5.0 to 5.3.

## Description

`Question type [question/type/algebrapro]`

2x+2, 2(x+1) and 2+2x are the same answer, and this question type knows it. AlgebraPro marks maths in Moodle quizzes by its meaning. It needs no other plugin and no separate algebra server.

**Highlights**

- **Any correct form**: or a certain one, such as factorised or expanded, if you ask for it
- **Typical mistakes**: give part of the marks and one helpful sentence for a known error
- **Live preview**: students see their answer as a formula while they type, with a keypad for roots and fractions
- **Matrices, numbers and units**: with tolerance and significant figures
- **Mistakes carried forward**: a later part can be marked with the student's own earlier result
- **Random values**: each student gets other numbers, and a test finds versions that do not work
- **Ten templates**: for example derivatives and units
- **STACK**: copy existing STACK questions to compare. STACK does not have to be installed

*Limits: Needs Moodle 5.0 or later. Does not solve equations, find limits or draw graphs. Not available in the Moodle app. Tried in Chrome only.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. AlgebraPro. A rectangle has the sides x and 1. What is its perimeter? 2(x+1), 2x+2 and 2+2x all get 100 percent. 2x+1 gets 40 percent and the hint: you counted the side of length 1 only once.
2. A maths question in a quiz: a rectangle has the sides x and 1. The student has typed 2(x+1), and a preview shows it as a formula. A keypad offers fractions, roots, powers and functions.
3. Review of the answer 2x+1. It gets 40 percent with the sentence that the side of length 1 was counted only once. The correct answer 2x+2 is shown below.
4. A physics question in two parts. The speed in (a) is wrong and gets 0 percent. The energy in (b) is right for that speed and gets 100 percent, so the student has 1 of 2 marks.
5. The dialogue for entering a matrix. The student has chosen two rows and two columns and typed 4, 8, 6 and 0. A preview shows the matrix, and a check confirms its size.
6. Part of the editing form for teachers. The second test compares the answer with 2x+1. If it matches, the score is 0.4 and the student reads a sentence about the forgotten side.
7. Random variables in the editing form, for example a speed from 4 to 9. Below, variant 1 is previewed with its values, the question text and the model answers, which both get 100 percent.

## Tags

maths question, algebra, calculus, question type, matrix, random variables, units, STACK migration

## Privacy field

Answers are evaluated on your Moodle server and stored with the quiz attempt; Moodle itself exports and deletes them. The form settings an author used last are stored as user preferences and exported by the Privacy API. The plugin contacts no outside service. The MathJax filter of Moodle loads its program files from a public delivery network unless your site hosts them.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qtype_algebrapro
- Documentation: https://github.com/Fliega/moodle-qtype_algebrapro#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_algebrapro/issues
