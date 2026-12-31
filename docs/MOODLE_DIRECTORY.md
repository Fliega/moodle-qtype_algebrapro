# Listing for the Moodle plugins directory

## Name

AlgebraPro: maths question type with algebraic answers

## Short summary

Maths question type for Moodle quizzes. Marks algebraic expressions, derivatives, matrices, numbers and units by their meaning, with random values and partial marks. No Maxima or separate algebra server. Moodle 5.0 to 5.3.

## Description

The sides of a rectangle are x and 1. What is its perimeter?

One student types 2x+2, the next one 2(x+1), a third 2+2x. All three are right. If your quiz compares text, you have to think of every spelling beforehand, and you will forget one.

AlgebraPro is a question type for the Moodle quiz that compares what the answers mean. It is made for maths, physics and chemistry courses at school and in the first years of university.

**And the student who types 2x+1?**

This student has counted the side of length 1 only once. You can plan for such a mistake: if the answer is 2x+1, give 40 percent and write one sentence about the forgotten side. The student gets a useful hint instead of a red cross, and you do not have to mark anything.

You build this as a small tree. The first test asks whether the answer is right. If not, the next test looks for a typical mistake, and so on. There are 17 tests. Some accept any form. Others want the result factorised or expanded, a number within a tolerance or with the right number of significant figures, a value with its unit, or a matrix. A question can have several boxes, and a later part can be marked with the student's own earlier result.

**Everybody gets other numbers**

Put random numbers into the question and each student gets their own version. The numbers stay the same in the review and when you regrade. Before you use the question, let the stress test run through its versions, up to 1000. It finds the one where you divide by zero before your students do.

**Do you already use STACK?**

Then you may not need this plugin. STACK works with Maxima and can do more mathematics. AlgebraPro runs in PHP inside Moodle, so there is nothing else to install and look after, but its engine is smaller. It does not solve equations, find limits, integrate symbolically or draw graphs. (It can still mark an integral, by differentiating the answer.)

If you want to compare, managers can copy existing STACK questions. A list shows which ones are ready and which need work. The originals are not changed, and STACK does not have to be installed: an XML export is enough.

**Writing the first question**

Start from one of the ten templates, for example derivatives or units. Choose Preview variant, answer it yourself, rightly and wrongly, and look at the marks. While typing, students see their answer as a formula. This uses the MathJax filter of Moodle, so check that it is on. A keypad helps with roots, powers and matrices, and you can allow the decimal comma.

**Before you install**

You need Moodle 5.0 or later and PHP 8.2 or later, but no other plugin. Moodle 4.5 and the Moodle app are not supported. Tolerance, decimal comma and keypad are set under Site administration > Plugins > Question types > AlgebraPro.

Where algebra alone does not settle whether two answers are the same, AlgebraPro compares them at several random points. Two expressions that differ only in a single point count as equal.

I have tried it with 300 students and 15 questions, in Chrome. Safari, Firefox and screen readers have not been tried with this version.

**Personal data**

Answers are marked on your own server and belong to the quiz attempt, so Moodle exports and deletes them with it. The plugin remembers the form settings a teacher used last. It contacts no outside service. The MathJax filter of Moodle loads its files from a public network unless your site hosts them.

## Picture

The header drawing of the README, as a still PNG in the ratio 2:1.

## Tags

maths question, algebra, calculus, question type, matrix, random variables, units, STACK migration

## Privacy field

Answers are evaluated on your Moodle server and stored with the quiz attempt; Moodle itself exports and deletes them. The form settings an author used last are stored as user preferences and exported by the Privacy API. The plugin contacts no outside service. The MathJax filter of Moodle loads its program files from a public delivery network unless your site hosts them.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qtype_algebrapro
- Documentation: https://github.com/Fliega/moodle-qtype_algebrapro#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_algebrapro/issues
