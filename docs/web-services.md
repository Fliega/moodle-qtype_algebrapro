# Web services of AlgebraPro

Both functions are used by the editing form through AJAX. They need a login and one of the capabilities
`moodle/question:add`, `moodle/question:editmine` or `moodle/question:editall` in the given context. They do not write to
the database, and the plugin defines no external service or token.

## `qtype_algebrapro_preview_variant`

Evaluates one variant of the question being edited and marks its model answers.

| Parameter | Type | Description |
| --- | --- | --- |
| `contextid` | int | Context of the question category |
| `questiontext` | raw | Question text (HTML) |
| `randomvars` | raw | Random variables |
| `variables` | raw | Student variables, comma-separated |
| `inputs` | raw | Answer boxes as JSON |
| `prts` | raw | Response trees as JSON |
| `tolerance` | float | Relative tolerance |
| `seed` | int | Variant number, 1 to 1000 |

Example request:

```json
[{"methodname": "qtype_algebrapro_preview_variant", "args": {
  "contextid": 42, "questiontext": "<p>Differentiate \\(\\sin({a}x^2)\\).</p><p>[[input:ans1]]</p>",
  "randomvars": "a = rand_nonzero(-5, 5)\nf = sin(a*x^2)\ndf = diff(f, x)", "variables": "x",
  "inputs": "[{\"name\":\"ans1\",\"type\":\"algebraic\",\"model\":\"df\"}]",
  "prts": "[...]", "tolerance": 0.00001, "seed": 3}}]
```

The response contains `ok`, `problems`, the evaluated `variables` (name and value), the rendered `questiontext`, the model
answers and the score of each response tree.

## `qtype_algebrapro_stress_test`

Evaluates variants 1 to `numvariants` (at most 1000, with a time limit of about 20 seconds) and reports problems. The
parameters are the same as above, with `numvariants` instead of `seed`.

Response: `total`, `checked`, `passed`, `failures` (list of `seed` and `message`), `timedout` and `ms`.

## Errors

- `invalidparameter` when a text is longer than 200,000 bytes
- `nopermissions` without a question editing capability
- `requireloginerror` without a login

Problems in the question itself, such as malformed JSON or division by zero in a variant, are reported in the result
rather than as exceptions.
