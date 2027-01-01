<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Language strings for the AlgebraPro question type.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addinput'] = 'Add another answer box';
$string['addnode'] = 'Add node';
$string['addprt'] = 'Add response tree';
$string['algebrapro:migrate'] = 'Migrate STACK questions to AlgebraPro';
$string['allbanks'] = 'All question banks';
$string['allcategories'] = 'All categories';
$string['allowdecimalcomma'] = 'Accept decimal commas';
$string['allowdecimalcomma_desc'] = 'Whether students may write 3,5 for 3.5 by default.';
$string['allowdecimalcomma_help'] = 'When this is on, a comma between two digits is read as a decimal point, so 3,5 means 3.5. Commas that separate list entries and function arguments, as in [1, 2] or rand(1, 5), still separate.

Turn it off when students must write lists of numbers without brackets.';
$string['allstatuses'] = 'All statuses';
$string['alreadymigrated'] = 'Copy exists';
$string['answerlabel'] = 'Answer {$a}';
$string['answernote'] = 'Answer note';
$string['answertest'] = 'Test';
$string['apply'] = 'Apply';
$string['at_AlgEquiv'] = 'AlgEquiv: algebraically equivalent';
$string['at_CasEqual'] = 'CasEqual: identical after simplification';
$string['at_Diff'] = 'Diff: derivative, with sign and integration checks';
$string['at_EqualComAss'] = 'EqualComAss: same up to order of terms';
$string['at_Expanded'] = 'Expanded: equivalent and fully expanded';
$string['at_FacForm'] = 'FacForm: equivalent and fully factorised';
$string['at_GT'] = 'GT: greater than';
$string['at_GTE'] = 'GTE: greater than or equal';
$string['at_Int'] = 'Int: antiderivative, constant optional';
$string['at_MatrixEquiv'] = 'MatrixEquiv: equivalent matrices';
$string['at_NumAbsolute'] = 'NumAbsolute: number within an absolute tolerance';
$string['at_NumRelative'] = 'NumRelative: number within a relative tolerance';
$string['at_SigFigs'] = 'SigFigs: value and significant figures';
$string['at_String'] = 'String: identical text';
$string['at_StringSloppy'] = 'StringSloppy: same text, ignoring case and spaces';
$string['at_Units'] = 'Units: value with compatible units';
$string['at_UnitsStrict'] = 'UnitsStrict: value in the same units';
$string['atfb_diffint'] = 'It looks like you integrated instead of differentiating.';
$string['atfb_facformcommonfactor'] = 'Your answer is equivalent, but a common factor can still be taken out.';
$string['atfb_facformnotproduct'] = 'Your answer is equivalent, but it is not written as a product of factors.';
$string['atfb_facformreducible'] = 'Your answer is equivalent, but it can be factorised further.';
$string['atfb_intdiff'] = 'It looks like you differentiated instead of integrating.';
$string['atfb_matrixdims'] = 'Your matrix is {$a->given}, but a {$a->expected} matrix was expected.';
$string['atfb_matrixentries'] = '{$a} entries of your matrix are not correct.';
$string['atfb_notexpanded'] = 'Your answer is equivalent, but it is not fully expanded.';
$string['atfb_notmatrix'] = 'Your answer should be a matrix.';
$string['atfb_notnumber'] = 'Your answer should be a number.';
$string['atfb_sigfigs'] = 'Give your answer to {$a} significant figures.';
$string['atfb_sign'] = 'Check the sign of your answer.';
$string['atfb_unitsincompatible'] = 'Your units do not measure the right quantity. The answer is a {$a}.';
$string['atfb_unitsmissing'] = 'Your answer needs a number followed by units.';
$string['atfb_unitsstrict'] = 'Give your answer in {$a}.';
$string['atfb_wrongtype'] = 'Your answer is a different kind of object than expected, for example a list instead of an expression.';
$string['atopt_none'] = 'No options for this test.';
$string['atopt_sigfigs'] = 'Significant figures, such as 3';
$string['atopt_tolerance'] = 'Tolerance, such as 0.01';
$string['atopt_variable'] = 'Variable, such as x';
$string['backtolist'] = 'Back to the list';
$string['brokenquestion'] = 'This question cannot be shown because its settings are missing. Ask the teacher or administrator to edit and save the question again.';
$string['cannotregraderenamed'] = 'an answer box has another name, so the answers would no longer belong to a box';
$string['columns'] = 'Columns';
$string['columnvector'] = 'Column vector';
$string['compatibility'] = 'Compatibility status';
$string['compatibilitysummary'] = 'Compatibility summary';
$string['conversionnotes'] = 'Conversion notes';
$string['converteddefinition'] = 'Converted definition';
$string['copied'] = 'Copied to the clipboard.';
$string['copy'] = 'Copy';
$string['correctansweris'] = 'A correct answer is:';
$string['countmanual'] = '{$a} need a workaround';
$string['countready'] = '{$a} ready';
$string['countreview'] = '{$a} to review after copying';
$string['defaultsheading'] = 'Defaults for new questions';
$string['defaultsheading_desc'] = 'These values are used for new questions. Teachers can change them in each question.';
$string['dimcheck'] = 'Dimensional check: {$a->rows} × {$a->cols} matrix';
$string['dimcheckempty'] = '{$a} empty entries';
$string['duplicated'] = '{$a} question(s) copied as AlgebraPro questions. The STACK originals were not changed.';
$string['duplicatefailed'] = 'Some questions could not be copied: {$a}';
$string['duplicatemanual'] = 'Some selected questions need a workaround. Their copies must be changed before students can use them.';
$string['duplicateselected'] = 'Duplicate selected as AlgebraPro';
$string['duplicatethis'] = 'Duplicate as AlgebraPro';
$string['err_arity'] = 'The function {$a->name} cannot take {$a->count} argument(s).';
$string['err_badchar'] = 'The character "{$a}" cannot be used in an answer.';
$string['err_badoption'] = 'The option "{$a}" is not valid for this test.';
$string['err_badstatement'] = 'Line {$a->line} is not a valid statement: {$a->text}';
$string['err_badsubst'] = 'subst() needs an equation such as x = 2.';
$string['err_badunits'] = 'The units "{$a}" could not be read.';
$string['err_difforder'] = 'The order of a derivative must be a whole number from 1 to 10.';
$string['err_digitafter'] = 'Write {$a->name}*{$a->digits} or {$a->name}^{$a->digits}, not {$a->name}{$a->digits}.';
$string['err_empty'] = 'The answer is empty.';
$string['err_instatement'] = 'Line {$a->line} ({$a->name}): {$a->error}';
$string['err_matrixdims'] = 'The matrices do not have matching sizes.';
$string['err_matrixop'] = 'The operation {$a} cannot be used with matrices here.';
$string['err_matrixtoolarge'] = 'Matrices can have at most {$a} rows and columns.';
$string['err_mismatched'] = 'The brackets {$a} do not match.';
$string['err_missingexpression'] = 'The test needs both a student answer and a target. If the student answer names an answer box, that box was blank or not valid.';
$string['err_missingoperand'] = 'Something is missing next to "{$a}".';
$string['err_needbrackets'] = '{$a} is a function. Put its argument in brackets, such as {$a}(x).';
$string['err_nodiff'] = 'Cannot differentiate {$a}.';
$string['err_nonumber'] = 'Start the answer with a number, followed by the units.';
$string['err_notavariable'] = 'Only a variable can be used here.';
$string['err_notevaluable'] = '"{$a}" has no numerical value.';
$string['err_notmatrix'] = 'The answer must be a matrix, such as [[1, 2], [3, 4]].';
$string['err_notnumber'] = 'The answer must be a number.';
$string['err_notscalar'] = 'A number was expected, not a matrix or list.';
$string['err_notsquare'] = 'This needs a square matrix.';
$string['err_nounits'] = 'Add the units after the number, such as 9.81 m/s^2.';
$string['err_randempty'] = 'A random choice needs at least one value.';
$string['err_randnotnumber'] = 'The limits of {$a}() must be numbers.';
$string['err_randomonlyinvars'] = '{$a}() can only be used in random variables.';
$string['err_randrange'] = '{$a}() has an empty or invalid range.';
$string['err_reservedname'] = 'Line {$a->line}: {$a->name} is a reserved name.';
$string['err_singular'] = 'The matrix cannot be inverted because its determinant is 0.';
$string['err_testarithmetic'] = 'The comparison ran into a division by zero or a number too large to handle. Check the target for values such as 1/0 or very large powers in some variants.';
$string['err_testinternal'] = 'The two expressions could not be compared with this test. Check that the target has the kind of value the test expects, such as a number for NumRelative or a matrix for MatrixEquiv.';
$string['err_toodeep'] = 'The expression is nested too deeply.';
$string['err_toolarge'] = 'The expression becomes too large.';
$string['err_toolong'] = 'The answer is too long. Use at most {$a} characters.';
$string['err_toomanystatements'] = 'Use at most {$a} statements.';
$string['err_twonumbers'] = 'Two numbers follow each other ({$a}). Add an operator such as * between them.';
$string['err_unbound'] = '"{$a}" has no value here.';
$string['err_unclosed'] = 'A bracket "{$a}" is not closed.';
$string['err_unexpected'] = '"{$a}" is not expected here.';
$string['err_unexpectedend'] = 'The answer ends too early.';
$string['err_unknownfunction'] = 'The function {$a} is not known.';
$string['err_unknownname'] = '"{$a->name}" is not known. Allowed variables: {$a->allowed}.';
$string['err_unknowntest'] = 'The answer test {$a} does not exist.';
$string['err_unknownunit'] = 'The unit "{$a}" is not known.';
$string['err_unopened'] = 'The bracket "{$a}" closes, but none was opened.';
$string['eventmigrationpageviewed'] = 'STACK migration page viewed';
$string['eventstackquestionduplicated'] = 'STACK question copied as AlgebraPro';
$string['eventstackxmlimported'] = 'STACK questions imported from XML';
$string['falsebranch'] = 'If false';
$string['feedback'] = 'Feedback';
$string['feedbackvars'] = 'Feedback variables';
$string['feedbackvars_desc'] = 'Optional statements evaluated before the nodes, such as residual = diff(ans1, x) - f. The answers can be used by name.';
$string['filterbank'] = 'Question bank';
$string['filtercategory'] = 'Question category';
$string['filtersearch'] = 'Search';
$string['filterstatus'] = 'Compatibility';
$string['firstnode'] = 'First node';
$string['fixproblems'] = 'Fix the problems marked in the form first.';
$string['gotonode'] = 'Go to node {$a}';
$string['hidejson'] = 'Hide JSON';
$string['importcategory'] = 'Import into';
$string['importcategory_help'] = 'The question category that receives the new AlgebraPro questions. Only categories of question banks where you can add questions are listed.';
$string['importdone'] = '{$a->count} STACK question(s) imported as AlgebraPro questions. {$a->skipped} question(s) of other types were skipped.';
$string['importfile'] = 'Moodle XML file';
$string['importfile_help'] = 'A Moodle XML file exported from a question bank that contains STACK questions, for example from another site.

Only STACK questions are imported. Use the standard question bank import for the other question types in the file.';
$string['importintro'] = 'Upload a Moodle XML export that contains STACK questions. Each STACK question becomes an AlgebraPro question in the category you choose; other question types in the file are skipped.';
$string['importnocategories'] = 'You cannot add questions to any question bank.';
$string['importstack'] = 'Import STACK XML file';
$string['inputgroup'] = 'Answer box';
$string['inputgroup_help'] = 'Name, type, model answer and width of one answer box.

* Algebraic: any expression in the student variables.
* Number: a numerical value or a constant expression such as 3/4 or sqrt(2).
* Matrix: a matrix written as [[1, 2], [3, 4]], with a grid builder.
* Value with units: a number followed by units, such as 9.81 m/s^2.

The model answer may use random variables and is shown to students as the right answer.';
$string['inputmodel'] = 'Model answer';
$string['inputname'] = 'Name';
$string['inputno'] = 'Answer box {$a}';
$string['inputsheader'] = 'Answer boxes';
$string['inputsintro'] = 'Place each answer box in the question text with [[input:name]] and its check message with [[validation:name]].';
$string['inputsize'] = 'Width';
$string['inputtype'] = 'Type';
$string['inputtype_algebraic'] = 'Algebraic expression';
$string['inputtype_matrix'] = 'Matrix';
$string['inputtype_numeric'] = 'Number';
$string['inputtype_units'] = 'Value with units';
$string['inserted'] = '{$a} inserted.';
$string['insertintoanswer'] = 'Insert into answer';
$string['insertmatrix'] = 'Insert matrix';
$string['invalidinput'] = 'Please check the answer in box {$a->name}: {$a->error}';
$string['invalidsyntax'] = 'Check your answer';
$string['key_cos'] = 'Cosine';
$string['key_exp'] = 'Exponential function';
$string['key_fraction'] = 'Fraction';
$string['key_inf'] = 'Infinity';
$string['key_ln'] = 'Natural logarithm';
$string['key_pi'] = 'Pi';
$string['key_power'] = 'Power';
$string['key_sin'] = 'Sine';
$string['key_sqrt'] = 'Square root';
$string['key_tan'] = 'Tangent';
$string['keypadcaption'] = 'Maths and matrix keypad';
$string['keypadclosed'] = 'Maths keypad closed.';
$string['keypadopened'] = 'Maths keypad opened.';
$string['livepreview'] = 'Live preview while typing';
$string['livepreview_desc'] = 'Show the typed answer as a formatted formula while the student types. The server always checks the answer again when it is submitted.';
$string['livepreviewlabel'] = 'Live preview';
$string['markingheader'] = 'Marking';
$string['mathkeypad'] = 'Maths keypad';
$string['matrixbuilder'] = 'Insert matrix';
$string['matrixbuilder_sub'] = 'Visual grid builder';
$string['matrixentries'] = 'Matrix entries';
$string['matrixentry'] = 'Row {$a->row}, column {$a->col}';
$string['matrixinserted'] = '{$a->rows} × {$a->cols} matrix inserted into the answer.';
$string['matrixpreview'] = 'Live preview';
$string['mig_answertest'] = 'The answer test {$a} is not available in AlgebraPro.';
$string['mig_approximated'] = 'Approximated: {$a}. Check that the converted question behaves as before.';
$string['mig_assume'] = 'STACK assumptions (assume_pos, assume_real) were dropped. AlgebraPro compares answers for all real values, so check answers that are only equal for positive values.';
$string['mig_badxml'] = 'The file is not a valid Moodle XML question file.';
$string['mig_importnotice'] = 'STACK question "{$a->name}" imported as AlgebraPro: {$a->status}. {$a->issues}';
$string['mig_inputoptions'] = 'Some options of input {$a} (forbidden words, allowed words or lowest terms) have no equivalent and were dropped.';
$string['mig_inputtype'] = 'Input {$a->name} uses the STACK input type "{$a->type}", which AlgebraPro does not have.';
$string['mig_missingoptions'] = 'The STACK options of this question are missing in the database.';
$string['mig_notstack'] = 'This is not a STACK question, or the STACK data is missing.';
$string['mig_penalty'] = 'Node penalties were dropped. AlgebraPro uses the question penalty for each try.';
$string['mig_specificfeedback'] = 'The specific feedback contained text besides the response tree feedback. It was moved to the general feedback.';
$string['mig_stringinput'] = 'Input {$a} was a string input. It became an algebraic input; use the String answer test for text answers.';
$string['mig_unitsfigures'] = 'Significant figure checks of the units test were dropped; the value and units are still compared.';
$string['mig_unsupported'] = '{$a}() is not supported by AlgebraPro.';
$string['mig_unsupported_desolve'] = 'desolve() is not supported. Workaround: check the ODE by its residual in feedback variables, such as residual = diff(ans1, x, 2) + w*ans1, and test residual = 0.';
$string['mig_unsupported_factor'] = 'factor() is not supported in variables. Workaround: write the factorised form and use expand() for the other form; the FacForm test checks student answers.';
$string['mig_unsupported_integrate'] = 'integrate() is not supported in variables. Workaround: write the antiderivative and use the Int answer test, which differentiates the student answer.';
$string['mig_unsupported_limit'] = 'limit() is not supported. Workaround: compute the limit when writing the question and store it as a variable.';
$string['mig_unsupported_ode2'] = 'ode2() is not supported. Workaround: test the residual of the ODE in feedback variables.';
$string['mig_unsupported_solve'] = 'solve() is not supported. Workaround: build the question from its solutions, for example p = expand((x-r1)*(x-r2)).';
$string['migrateheading'] = 'Migrate STACK questions to AlgebraPro';
$string['migrateintro'] = 'Copies the selected STACK questions as AlgebraPro questions in the same category, without changing the original questions or copying student attempts.';
$string['migratenone'] = 'No STACK questions match these filters';
$string['migratenone_desc'] = 'Change the filters or reset them to see all STACK questions.';
$string['migratenostack'] = 'No STACK questions on this site';
$string['migratenostack_desc'] = 'The STACK question type is not installed, or it was never used. You can still import STACK questions from a Moodle XML file.';
$string['migratenotice'] = '<strong>Notice:</strong> Student attempts and quiz results stay with the STACK questions. Copies are independent AlgebraPro questions that you can add to quizzes when you are ready.';
$string['migratepage'] = 'Migrate STACK questions';
$string['migratetable'] = 'STACK questions and their compatibility with AlgebraPro';
$string['migratetruncated'] = 'Only the first {$a} questions are shown. Choose a question bank or category to see the others.';
$string['migrationheading_desc'] = 'Copy STACK questions to AlgebraPro on the <a href="{$a}">STACK migration page</a>.';
$string['mode_add'] = 'Add';
$string['mode_set'] = 'Set to';
$string['mode_subtract'] = 'Subtract';
$string['modelanswerscore'] = 'Model answer {$a}:';
$string['morenotes'] = '(+{$a} more)';
$string['nextnode'] = 'Then';
$string['nextvariant'] = 'Next variant';
$string['noanswer'] = 'The server did not answer. Everything you entered is still on this page. Check your connection and try again.';
$string['nodeadded'] = 'Node {$a} added.';
$string['nodedescription'] = 'Description';
$string['noderemoved'] = 'Node {$a} removed.';
$string['nodetitle'] = 'Node {$a}';
$string['nothingselected'] = 'No questions were selected.';
$string['numvariants'] = 'Number of variants';
$string['numvariants_desc'] = 'How many different random versions a question with random variables has by default.';
$string['numvariants_help'] = 'Questions with random variables come in this many versions. Each student gets one of them, and the same version is shown again when the attempt is reviewed.

The stress test checks every version, so the number you set is also the number of versions that are tested. Use 1 to 1000.';
$string['openbank'] = 'Open question bank';
$string['pleaseanswerall'] = 'Please answer every box.';
$string['pluginname'] = 'AlgebraPro';
$string['pluginname_admin'] = 'AlgebraPro';
$string['pluginname_help'] = 'An algebraic question with one or more answer boxes. Answers are checked by meaning, not by spelling: x*(x+1) and x^2+x are the same answer. Random values make a different question for every student, and response trees give targeted feedback for common mistakes.';
$string['pluginname_link'] = 'question/type/algebrapro';
$string['pluginnameadding'] = 'Adding an AlgebraPro question';
$string['pluginnameediting'] = 'Editing an AlgebraPro question';
$string['pluginnamesummary'] = 'Algebraic answers marked by meaning, with randomised values, step-by-step feedback trees, a live formula preview and a maths keypad. Runs without an external computer algebra system.';
$string['previewloading'] = 'Evaluating variant...';
$string['previewproblems'] = 'This variant has problems';
$string['previewtest'] = 'Preview / Test';
$string['previewvariant'] = 'Preview variant';
$string['privacy:preference:allowdecimalcomma'] = 'Whether decimal commas were accepted in the last new question.';
$string['privacy:preference:defaultmark'] = 'The default mark set for a given question.';
$string['privacy:preference:numvariants'] = 'The number of variants last used for a new question.';
$string['privacy:preference:penalty'] = 'The penalty for each incorrect try when questions are run using the \'Interactive with multiple tries\' or \'Adaptive mode\' behaviour.';
$string['privacy:preference:showkeypad'] = 'Whether the maths keypad was shown in the last new question.';
$string['privacy:preference:tolerance'] = 'The numerical tolerance last used for a new question.';
$string['privacy:preference:variables'] = 'The student variables last used for a new question.';
$string['prt_fielderror_sans'] = 'the student answer could not be evaluated. {$a->reason}';
$string['prt_fielderror_tans'] = 'the target could not be evaluated. {$a->reason}';
$string['prt_nodeerror'] = 'Node {$a->node} ({$a->test}, student answer "{$a->sans}", target "{$a->tans}"): {$a->reason}';
$string['prtadded'] = 'Response tree {$a} added.';
$string['prtname'] = 'Name';
$string['prtnodes'] = 'PRT ({$a} nodes)';
$string['prtproblems'] = 'Problems in the response trees';
$string['prtremoved'] = 'Response tree {$a} removed.';
$string['prts'] = 'Response trees';
$string['prts_help'] = 'A response tree decides the mark and feedback for one or more answer boxes. Each node compares an expression (usually the student answer) with a target using an answer test, then follows the true or false branch: it sets or changes the score, adds feedback and goes to another node or stops.

Add nodes for common mistakes, such as a missing inner derivative, so students get specific advice. Place the feedback of a tree in the question text with [[feedback:name]]; trees that are not placed are shown after the question. The question mark is shared between trees by their weight.';
$string['prtsheader'] = 'Response trees';
$string['prttitle'] = 'Response tree {$a}';
$string['prtweight'] = 'Weight';
$string['questionname'] = 'Question name';
$string['quickpresets'] = 'Quick presets';
$string['quiet'] = 'Hide automatic feedback';
$string['randomvaluesof'] = 'Values';
$string['randomvars'] = 'Random variables';
$string['randomvars_help'] = 'One statement per line, such as a = rand_nonzero(-5, 5) or f(x) := a*x^2. Use the values in the question text as {a} or as a formula with {@diff(f(x), x)@}.

Random functions: rand(n), rand([list]), rand(a, b), rand_nonzero(a, b), rand_with_step(a, b, step) and rand_with_prohib(a, b, [values]). Each variant gets its own values. If you change a statement, attempts that are already running keep the values they were started with.';
$string['rawsyntax'] = 'Raw syntax';
$string['removenode'] = 'Remove node {$a}';
$string['removeprt'] = 'Remove tree';
$string['resetfilters'] = 'Reset';
$string['review'] = 'Review';
$string['rows'] = 'Rows';
$string['runstresstest'] = 'Run stress test';
$string['sans'] = 'Student answer';
$string['score'] = 'Value';
$string['scoremode'] = 'Score';
$string['searchquestions'] = 'Search questions...';
$string['selectedcount'] = '{$a->selected} selected of {$a->total} questions';
$string['settings'] = 'AlgebraPro settings';
$string['showjson'] = 'Show JSON';
$string['showkeypad'] = 'Show maths keypad';
$string['showkeypad_desc'] = 'Whether the maths keypad is offered under each answer box by default.';
$string['showkeypad_help'] = 'Shows a row of buttons under each answer box for fractions, roots, powers, constants and common functions. For matrix answers it also offers the matrix grid builder.

The keypad only inserts text into the answer box, so students can always type instead. It starts closed and can be opened with the keypad button.';
$string['simulator'] = 'Variant preview';
$string['simulator_help'] = 'Shows the values of the random variables, the question text and the score of the model answers for one variant. Use it to check variants before students see them.';
$string['st_modelinvalid'] = 'The model answer of {$a->name} ({$a->value}) is not valid: {$a->error}';
$string['st_modelscore'] = 'The model answers get {$a->score} instead of full marks in response tree {$a->prt}.';
$string['st_prterror'] = 'Response tree {$a->prt}: {$a->error}';
$string['st_undefined'] = 'Variable {$a->name} is undefined ({$a->value}).';
$string['stackfeatures'] = 'STACK features detected';
$string['status_manual'] = 'Needs workaround';
$string['status_ready'] = 'Ready to migrate';
$string['status_review'] = 'Review after copy';
$string['stop'] = 'Stop';
$string['stressfailed'] = '{$a->passed}/{$a->total} variants passed. Failing variants are listed below.';
$string['stressnotrun'] = 'The stress test does not run until the problems above are fixed.';
$string['stresspassed'] = '{$a->passed}/{$a->total} variants passed (no division by zero or NaN)';
$string['stressresult'] = '{$a->passed}/{$a->checked} variants passed in {$a->ms} ms.';
$string['stresstest'] = 'Stress test';
$string['stresstest_help'] = 'Checks every variant of the question: all random variables must be defined (no division by zero or NaN), every model answer must be valid, and every response tree must give the model answers full marks.

Run it after changing variables or trees. Failing variants are listed with the reason, so you can change the ranges of the random values.';
$string['stresstestidle'] = 'Checks every variant before students see it.';
$string['stresstestrunning'] = 'Testing {$a} variants...';
$string['stresstimedout'] = 'The test stopped after {$a->checked} of {$a->total} variants because it took too long. Reduce the number of variants or simplify the variables.';
$string['stressvariant'] = 'Variant {$a}';
$string['studentheading'] = 'Student view';
$string['tans'] = 'Target';
$string['templateapplied'] = 'Template "{$a}" applied. Check the question text and model answers.';
$string['templateconfirm'] = 'Replace the question text, variables, answer boxes and response trees with this template?';
$string['templateconfirmtitle'] = 'Apply template';
$string['templatenone'] = 'Empty question';
$string['templates'] = 'Start from a template';
$string['templates_help'] = 'Fills the question text, random variables, answer boxes and response tree with a working example. Choose the template that is closest to your question and change it.

The template replaces the values in these fields, so pick one before you start writing. It is only offered for new questions.';
$string['testingheader'] = 'Testing';
$string['testoptions'] = 'Options';
$string['tolerance'] = 'Numerical tolerance';
$string['tolerance_desc'] = 'Default relative tolerance for numerical comparisons, for example 0.00001.';
$string['tolerance_help'] = 'The relative difference allowed when two numbers are compared, for example by NumRelative, Units and the numeric checks inside AlgEquiv.

Use a larger value (such as 0.01) when students work with rounded values. If the value is too large, wrong answers that are close to the right one are accepted. Enter a number between 0 and 1.';
$string['tpl_chainrule'] = 'Calculus: single derivative with chain rule diagnostics';
$string['tpl_chainrule_fb_inner'] = 'You differentiated the outer function, but the inner derivative is missing. Apply the chain rule.';
$string['tpl_chainrule_fb_sign'] = 'Check the sign of your answer.';
$string['tpl_chainrule_general'] = 'By the chain rule, the derivative is the derivative of the outer function times the derivative of the inner function.';
$string['tpl_chainrule_text'] = '<p>Differentiate \\(f(x) = \\sin({a}x^2)\\) with respect to \\(x\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_expand'] = 'Algebra: expand brackets';
$string['tpl_expand_fb_equiv'] = 'Your answer is equal to the expression, but it is not fully expanded.';
$string['tpl_expand_text'] = '<p>Expand and simplify \\({@p@}\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_factorise'] = 'Algebra: factorise a quadratic';
$string['tpl_factorise_fb_equiv'] = 'Your answer is equal to the expression, but it is not fully factorised.';
$string['tpl_factorise_text'] = '<p>Factorise \\({@p@}\\) completely.</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_fb_correct'] = 'Correct, well done.';
$string['tpl_fb_incorrect'] = 'Not quite. Check your working and try again.';
$string['tpl_followthrough'] = 'Two parts with follow-through marking';
$string['tpl_followthrough_text'] = '<p>Let \\(f(t) = {@f(t)@}\\).</p><p>(a) For which value of \\(t\\) is \\(f(t)\\) smallest?</p><p>(b) What is the value of \\(f\\) at your answer to (a)?</p><p>(a) [[input:ans1]] [[validation:ans1]] [[feedback:prt1]]</p><p>(b) [[input:ans2]] [[validation:ans2]] [[feedback:prt2]]</p>';
$string['tpl_integral'] = 'Calculus: indefinite integral';
$string['tpl_integral_fb_check'] = 'Differentiate your answer to check it: it should give the integrand.';
$string['tpl_integral_text'] = '<p>Find \\(\\displaystyle\\int {@f@}\\,\\mathrm{d}x\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_matrix'] = 'Linear algebra: matrix product';
$string['tpl_matrix_fb_order'] = 'You computed BA instead of AB. Matrix multiplication is not commutative.';
$string['tpl_matrix_text'] = '<p>Compute \\(AB\\) for \\(A = {@A@}\\) and \\(B = {@B@}\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_ode'] = 'Differential equation by residual check';
$string['tpl_ode_fb_residual'] = 'Your function does not satisfy the differential equation. Substitute it to check.';
$string['tpl_ode_fb_zero'] = 'y = 0 is a solution, but the question asks for a non-zero solution.';
$string['tpl_ode_text'] = '<p>Find a non-zero solution \\(y(x)\\) of \\(y\'\' + {w}y = 0\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_polyderivative'] = 'Calculus: derivative of a polynomial';
$string['tpl_polyderivative_text'] = '<p>Differentiate \\(f(x) = {@f@}\\) with respect to \\(x\\).</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_sigfigs'] = 'Numerical answer to significant figures';
$string['tpl_sigfigs_text'] = '<p>A circle has radius {r} cm. Give its area in cm² to 3 significant figures.</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['tpl_units'] = 'Physics: value with units';
$string['tpl_units_text'] = '<p>A cyclist rides at a constant {v} m/s for {t} s. How far does the cyclist travel? Include the units.</p><p>[[input:ans1]] [[validation:ans1]]</p>';
$string['truebranch'] = 'If true';
$string['typing'] = 'Checking...';
$string['validsyntax'] = 'Valid maths syntax';
$string['variableerror'] = 'This question version has a problem with its random values: {$a}. Your teacher can fix it with the stress test.';
$string['variables'] = 'Student variables';
$string['variables_help'] = 'Letters that students may use in their answers, separated by commas, such as x, y, t. Other single letters are reported as unknown, which catches typing mistakes early.

When a student types xy, it is read as x*y if both are listed here.';
$string['variablesheader'] = 'Variables';
$string['variantno'] = 'Variant';
$string['vd_badinputname'] = '"{$a}" is not a valid answer box name. Use up to 20 letters, digits and underscores, starting with a letter, such as ans1.';
$string['vd_badjson'] = 'The response trees could not be read. Use the visual editor or check the JSON syntax.';
$string['vd_badmodel'] = 'The model answer of "{$a->name}" is not valid: {$a->error}';
$string['vd_badnext'] = 'Node {$a->node} of response tree "{$a->prt}" goes to node {$a->next}, which does not exist.';
$string['vd_badoption'] = 'Node {$a->node} of response tree "{$a->prt}": the test option is not valid for this test.';
$string['vd_badprtname'] = '"{$a}" is not a valid response tree name. Use up to 20 letters, digits and underscores, starting with a letter, such as prt1.';
$string['vd_badscore'] = 'Node {$a->node} of response tree "{$a->prt}" has a score that is not a number from 0 to 1.';
$string['vd_badvariable'] = '"{$a}" is not a valid variable name. Use letters, digits and underscores, starting with a letter.';
$string['vd_duplicateinput'] = 'There are two answer boxes called "{$a}".';
$string['vd_duplicatenode'] = 'Response tree "{$a->prt}" has two nodes with the number {$a->node}.';
$string['vd_duplicateprt'] = 'There are two response trees called "{$a}".';
$string['vd_feedbackvars'] = 'Feedback variables of response tree "{$a->prt}": {$a->error}';
$string['vd_inputnameclash'] = 'The answer box "{$a}" has the same name as a random or student variable.';
$string['vd_inputnotintext'] = 'The answer box "{$a}" is not in the question text. Add [[input:{$a}]].';
$string['vd_inputtwice'] = 'The answer box "{$a}" appears more than once in the question text.';
$string['vd_inputunused'] = 'The answer box "{$a}" is not used by any response tree, so it is never marked.';
$string['vd_loop'] = 'Response tree "{$a->prt}" can return to node {$a->node}, which would loop forever.';
$string['vd_nametoolong'] = 'The name "{$a}" is too long. Use at most 32 characters.';
$string['vd_nodeempty'] = 'Node {$a->node} of response tree "{$a->prt}" needs a student answer and a target.';
$string['vd_nodeexpr'] = 'Node {$a->node} of response tree "{$a->prt}": {$a->error}';
$string['vd_nofirstnode'] = 'The first node of response tree "{$a->prt}" does not exist.';
$string['vd_noinputs'] = 'Add at least one answer box.';
$string['vd_nomodel'] = 'Enter a model answer for the answer box "{$a}".';
$string['vd_noprts'] = 'Add at least one response tree.';
$string['vd_numvariants'] = 'Enter a number of variants from 1 to 1000.';
$string['vd_prtnoinputs'] = 'Response tree "{$a->prt}" does not use any answer box.';
$string['vd_prtnonodes'] = 'Response tree "{$a->prt}" has no nodes.';
$string['vd_prttoomanynodes'] = 'Response tree "{$a->prt}" has more than {$a->max} nodes.';
$string['vd_prttwice'] = 'The feedback of response tree "{$a}" appears more than once in the question text.';
$string['vd_prtweight'] = 'The weight of response tree "{$a->prt}" must be greater than 0.';
$string['vd_tolerance'] = 'Enter a number less than 1 and not less than 0.00000001, such as 0.00001 or 1e-5.';
$string['vd_toomanyinputs'] = 'A question can have at most {$a} answer boxes.';
$string['vd_toomanyprts'] = 'A question can have at most {$a} response trees.';
$string['vd_unknowninput'] = 'The question text uses the answer box "{$a}", which is not defined.';
$string['vd_unknownprt'] = 'The question text uses the response tree "{$a}", which is not defined.';
$string['vd_unreachable'] = 'Node {$a->node} of response tree "{$a->prt}" can never be reached.';
$string['versionno'] = 'version {$a}';
