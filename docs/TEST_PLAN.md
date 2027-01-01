# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 5.0 to 5.3 with PHP 8.2 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/algebrapro` (from Moodle 5.1 on `public/question/type/algebrapro`) and installed under
  *Site administration > Notifications*
- The filter MathJax switched on
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- Chrome or Firefox, and a phone or the phone view of the browser with 390 pixels width

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/algebrapro/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about a minute. It prints the addresses of the quizzes and the names of the people. Delete the
course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Students | 300 with names such as `<b>Ann</b>`, D'Arcy, 李 and Мария in six separate groups; every fiftieth is in no group |
| `...teacher` | teacher, sees all groups |
| `...tutor` | non-editing teacher, only in one group |
| `...nogroup` | non-editing teacher without a group |
| Quiz "AlgebraPro: all kinds" | 15 questions, deferred feedback, one finished attempt per student |
| Quiz "AlgebraPro: several tries" | the same questions, "Interactive with multiple tries", hints with "Clear incorrect responses" |
| Answers | for each question about 40 % right, 30 % partly right, 20 % wrong or broken, 10 % empty |

| Question | Content |
|---|---|
| 1 to 5 | chain rule, derivative of a polynomial, factorising, expanding, integral |
| 6 | two parts with follow-through |
| 7 to 10 | matrix product, value with units, significant figures, differential equation |
| 11 | "Planck constant": number box, model answer `6.62607*10^-34` |
| 12 | "Fall with a decimal comma": units, `9.81 m/s^2` within 1 % |
| 13 | "Order of terms": `x - 1` with EqualComAss |
| 14 | "Line through (0, 1)": equation `y = 2*x + 1` |
| 15 | "Charge A & B: p<0.05": 1 within 0.05 |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_algebrapro_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_regrade_with_corrected_variables` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_algebrapro` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | no failure |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/algebrapro` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Preview question 2 as `...teacher` and type `6x - 1`. The preview says "Valid maths syntax" and shows the
  formula. (automatic)
- [ ] TP-02 Type `sin x`. The message asks for brackets. (automatic)
- [ ] TP-03 Open the maths keypad, press "Pi", then a fraction. Both appear at the cursor. (automatic)
- [ ] TP-04 Preview question 1, answer with the derivative without the inner derivative, `cos(a*x^2)` with the shown
  number. 40 % and the feedback on the inner derivative. (automatic)
- [ ] TP-05 Question 7: open the matrix builder, fill a 2 by 2 grid, insert it. The text is `[[a, b], [c, d]]`.
- [ ] TP-06 Edit question 8. The type of the answer box is "Value with units". Save without a change and open it again:
  still "Value with units". (automatic)
- [ ] TP-07 Edit question 1, *Preview variant*, *Next variant*, *Run stress test*. 50 of 50 variants pass. (automatic)
- [ ] TP-08 Create a question from the template for units and save it. The preview accepts the model answer.
- [ ] TP-09 Open the review of one attempt as the student. Answers, feedback and right answers fit together.
- [ ] TP-10 Open the statistics of the quiz. No error, 15 questions. (automatic)
- [ ] TP-11 Look at an attempt with 390 pixels width and in dark mode. Nothing is cut off, all text can be read.
- [ ] TP-12 Look at the browser console on the attempt, the review and the form. No errors of the plugin.

## Typing answers, as a student

For TP-20 to TP-24 the browser and the server must agree: compare the preview with the text shown after submitting.

- [ ] TP-20 `2xy^2` reads as 2·x·y², `x^2y` as x²·y, `1/2x` as (1/2)·x in a question with the variables `x, y`.
- [ ] TP-21 `\frac{1}{\frac{2}{x}}`, `\sqrt[3]{x}`, `$x^{2}+1$` and `x²` are read. (automatic)
- [ ] TP-22 `log(x)` is shown as ln. `log(8, 2)` is the logarithm to base 2.
- [ ] TP-23 `3,5x` is 3.5·x. In `[[1,2],[3,4]]` and `log(8,2)` the comma separates.
- [ ] TP-24 Units: `1,5*10^3 m`, `1/2 m`, `9.81 m*s^-2` and `5 µm` are valid. `3 Nm`, `5 foo`, `20 °C` and `5` are refused,
  each with a message.
- [ ] TP-25 `x+😀` and `x+你` name the whole character in the message. (automatic)
- [ ] TP-26 Switch the network off and type `2x+` after `2x`. The "valid" note disappears. Switch it on again: the next key
  shows the message.
- [ ] TP-27 An answer of 4001 characters is refused as too long, one with 130 nested brackets as nested too deeply.

- [ ] TP-28 Question 7, matrix builder: a column vector with the entries `1,5` and `2,5` is inserted as `[[1.5], [2.5]]`.
  *Insert* cannot be pressed while an entry is empty.
- [ ] TP-13 Question 7: type `[[5, 4, 9], [1, 2, 9]]`, open the matrix builder. All six entries are there. Set the columns to
  2 and insert: `[[5, 4], [1, 2]]`. (automatic)
- [ ] TP-14 Put questions 2 and 7 on one page of a quiz, answer both and finish. Each keeps its own answer and mark.
  (automatic)
- [ ] TP-29 `sin(0,5)`, `2(1,5+x)`, `x¹²` and `10⁻³x` are valid and shown as meant. `1/0` in a box for a number is not valid.
  (automatic)

## Marking

Expected marks in the preview of the question named.

- [ ] TP-30 Question 11: `6,62607e-34`, `6.62607*10^-34` and `6.626e-34` are right. `0`, `6.6e-34` and `6.62607*10^-33` are
  wrong. With the right answer 1/60, `0.01667` is right and `0.0167` is wrong.
  (automatic)
- [ ] TP-31 Question 12: `9,81 m/s²`, `981 cm/s^2` and `9.9 m/s^2` are right; `9.7 m/s^2`, `9.81 m/s` and `9.81` are not.
  (automatic)
- [ ] TP-32 Question 13: `-1+x` is right, `x+1`, `1-x` and `x-2+1` are wrong. (automatic)
- [ ] TP-33 Question 14: `2y = 4x + 2` and `y - 1 = 2x` are right, `y = 2x` and `2x + 1` are wrong.
- [ ] TP-34 Question 15: `0.95` and `1,05` are right, `0.9499` and `1.0501` are wrong. (automatic)
- [ ] TP-39 A question with the answer `0.5`, test `AlgEquiv` and tolerance 0.05: `0.475` and `0.525` are right, `0.474` is wrong.
  With `0.2`, `0.19` and `0.21` are right. The edge counts as right on both sides. (automatic)
- [ ] TP-35 Question 5: with `+c`, `+k` and without a constant the feedback is the one of the integral test; `2x` is wrong.
- [ ] TP-36 Question 6: a wrong answer in (a) and the value that fits to it in (b) gives 50 %. (automatic)
- [ ] TP-37 `sin(x)^2 + cos(x)^2`, `(x^2-1)/(x-1)` and `exp(ln(x))` are equal to `1`, `x+1` and `x`. (automatic)
- [ ] TP-38 `((((x+1)^12)^12)^12)^12` is marked within a second and does not block the page. (automatic)

## Several tries

- [ ] TP-40 Quiz "several tries", question 6: (a) right, (b) wrong, *Check*, *Try again*. The text in (a) is as it was
  typed, (b) is empty. (automatic)
- [ ] TP-41 The same with a broken answer such as `((x + 1`. It is refused with a message and costs no try. (automatic)
- [ ] TP-42 Go to another page of the quiz and back, then reload. All answers are where they were.
- [ ] TP-43 End the session in a second tab and press *Next page*. After the login the last saved answer is there.
- [ ] TP-44 Type `((x`, see the red frame, empty the box. The frame is gone. (automatic)

## Review options

- [ ] TP-50 Switch off "Marks" and "Whether correct". Percentages, icons and coloured borders are gone. (automatic)
- [ ] TP-51 Switch off "Right answer". The model answer is neither on the page nor in its source.
- [ ] TP-52 Look into the page source of an open question. The right answer and the feedback are not there. (automatic)

## Authoring, as a teacher

- [ ] TP-60 Edit and save each of the 15 questions without a change. The XML export is the same as before.
- [ ] TP-61 Import a STACK question with a syntax hint, edit and save it. The hint is still in the answer box. (automatic)
- [ ] TP-69 The same question, then take a template. The hint is gone.
- [ ] TP-81 Press the return key in the field for the variant number. The variant is shown, the question is not saved.
  (automatic)
- [ ] TP-82 Rename a response tree and press the tab key. The focus is in the next field. (automatic)
- [ ] TP-83 Open *Import STACK XML file*, sign out in another tab, press *Import*, sign in. The import form is there again.
  (automatic for the address of the form)
- [ ] TP-62 Random variables `m = 9.1*10^-31`, `q = 1.6*10^-19`, `r = q/m`. The variant preview shows about 1.758*10^11 for
  `r`, not 0. (automatic)
- [ ] TP-63 Random variable `a = 1/0`. The stress test names the variable as undefined.
- [ ] TP-64 Leave the answer box out of the question text and save. The form names the missing box. (automatic)
- [ ] TP-65 Log out in a second tab, then press *Preview variant*. A message says that the session has ended, the form stays
  open with all texts.
- [ ] TP-66 Stop the web server while the form is open and run the stress test. After at most a minute a message appears;
  the button can be used again.
- [ ] TP-67 Open the editing form as `...tutor` and as a student. It is refused.
- [ ] TP-68 Open *Migrate STACK questions* as manager and as teacher. The teacher is refused. (automatic)

## Reports, regrading and copies, as a teacher

- [ ] TP-70 Open the reports Grades, Responses and Statistics. 300 attempts, `<b>Ann</b>` appears as text.
- [ ] TP-71 As `...tutor`, the same reports list only the own group. As `...nogroup`, they show no students.
- [ ] TP-72 Regrade all attempts without a change. No mark changes.
- [ ] TP-73 Question 2: change `f = a*x^2 + b*x + c` to `f = a*x^2 + 2*b*x + c`, save and regrade. `a`, `b` and `c` of each
  student are as before, the right answer follows the new formula. (automatic)
- [ ] TP-79 The same with the random variables `a: rand(9)+1` and `a: a+1`: after a change of another variable and a regrade,
  `a` is as the student saw it. The same when an own function calls `rand`. (automatic)
- [ ] TP-74 Rename the answer box `ans1` to `slope`, also in the text and the tree, save and regrade. The regrade is refused
  with an explanation. (automatic)
- [ ] TP-75 Duplicate the quiz. The copy has 15 questions and no attempts.
- [ ] TP-76 Back up the course with users and restore it as a new course, twice. Attempts, marks and answers are the same.
  (automatic)
- [ ] TP-80 Put a link to a page of the course into a feedback of the response tree of question 1, back up the course and
  restore it as a new course. In a preview of the restored question the link opens the page of the new course, and the
  other feedback, with formulas, `A & B` and `p<0.05`, is the same as before. (automatic)
- [ ] TP-77 Reset the course with "Remove all quiz attempts". No attempts are left, the questions work.
- [ ] TP-78 Export and delete the data of one student under *Data requests*. The export contains the answers; afterwards
  the attempts of this student are gone, all others remain.

## Real test

300 students, 15 questions, 300 attempts per quiz.

1. Run the script. Open every report of both quizzes as teacher, tutor and the teacher without a group.
2. Answer both quizzes yourself, once on a computer and once on a phone.
3. Collect at least 100 pairs of answers that mean the same and 100 that do not, with signs, fractions, roots, powers,
   trigonometry, units and decimal commas. Preview each pair in a question with the fitting test.
4. Install the previous release, make attempts, then update. Texts and marks of finished attempts are the same as before.
   Regrade: only marks of very small numbers and of answers named in the change log differ.
5. Back up the course, restore it twice and compare the number of attempts, the marks and the answers.

| Measured with version 1.0.5 on 26 December 2026 | Result | Limit for a pass |
|---|---|---|
| Pairs with the same meaning | 206, slowest below 0.5 s | all marked right, except those listed under known limits |
| Pairs with another meaning | 147, slowest below 0.5 s | all marked wrong, except those listed under known limits |
| Texts read by browser and server | 4,135, of these 3,000 made at random | the same expression or a message in both |
| Update from 1.0.4 with 600 attempts | marks, texts and stored values the same | no change without a regrade |
| Regrade of 9,000 answers after the update | only the 420 answers `0` to question 11 changed, from right to wrong | no other change |
| Review with 15 questions | 0.4 s, 80 database reads | 2 s |
| Editing form | 0.5 s, 225 database reads | 2 s |
| Reports Grades and Responses with 298 attempts | 0.6 s | 3 s |
| Backup with users, 30 questions and 595 attempts | 32 s | 2 min |
| Restore | 68 s and 86 s, 50,522 stored values the same | 5 min |

Moodle 5.3, PHP 8.3, PostgreSQL 18 in a container on a laptop that was busy with other work.

Known limits: a value within the relative tolerance counts as equal (`1000000.5` for `1000000`), `x/0` equals `x/0`, `°C` is
not a unit, commas between entries of a matrix are never decimal commas, and variables are case sensitive.

## Tracing a bug

- An answer gets the wrong mark: preview the question, submit the answer and open *Technical information*. The summary
  holds the answer notes, such as `prt1-1-F`, and the message of the answer test, such as `ATAlgEquiv_false`.
- `toolarge` in a note: the comparison needed more work than allowed, see "Known limitations" in the README.
- The values a student got: table `question_attempt_step_data`, first step, names `_seed` and `_var_...`.
- The definition of a question: table `qtype_algebrapro_options`, columns `inputs`, `prts` and `randomvars`.
- Preview and server disagree: the parser of the browser is `amd/src/mathparser.js`, that of the server
  `classes/cas/parser.php`. Purge all caches after changes to the JavaScript.
- "Call to a member function has_subparts() on false" in the statistics of one question: the question was edited after the
  attempts. This happens in the report of Moodle for other question types too; regrade the attempts.
- A report needs: version of the plugin and of Moodle, the XML export of the question, the seed, the exact text typed, what
  was expected and what appeared.
