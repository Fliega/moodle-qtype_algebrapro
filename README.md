<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="AlgebraPro. A rectangle has the sides x and 1. What is its perimeter? 2(x+1), 2x+2 and 2+2x all get 100 percent. 2x+1 gets 40 percent and the hint: you counted the side of length 1 only once."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_algebrapro/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#stack-migration"><img src="docs/images/button-stack.svg" width="194" alt="Coming from STACK?"></a>
<a href="docs/reference.md#known-limitations"><img src="docs/images/button-limits.svg" width="172" alt="What it cannot do"></a>
</p>

AlgebraPro is a Moodle question type that marks mathematics by meaning. The teacher of this example expected `2x+2`, and thought of
one typical mistake: `2x+1` leads to another branch, with its own mark and its own sentence.

![A student has answered cos(4x^2) instead of 8x cos(4x^2): 40 percent, with the feedback that the inner derivative is missing](docs/screenshots/student-feedback.png)

It all runs in PHP inside Moodle: no Maxima, no separate algebra server, no calls to the outside. The price is a smaller engine. It
covers the algebra and calculus of a typical first and second year. It does **not** solve equations, compute limits or integrate
symbolically.

### Every student gets other numbers

```text
a  = rand_nonzero(-6, 6)
f  = sin(a*x^2)
df = diff(f, x)
```

The values stay the same in the review and in a regrade. Before students see the question, a stress test runs up to 1000 variants and
reports division by zero, undefined values and model answers that would be marked wrong.

<details>
<summary><b>Not only expressions</b>: matrices, numbers with a tolerance, units, significant figures</summary>

<br>

There are 17 answer tests. One accepts any equivalent form, others want it factorised or expanded, or check an integral up to its
constant. A question can have several answer boxes and mark follow-through. `9,81 m/s^2` with a decimal comma is fine. While typing,
students see their answer as formatted mathematics; this needs the MathJax filter of Moodle.

</details>

<details>
<summary><b>You already have STACK questions?</b> Copy them; the originals stay untouched.</summary>

<br>

The page *Migrate STACK questions* lists what is ready, what needs a look after copying, and what AlgebraPro cannot evaluate, such as
`solve`, `limit`, `integrate`, plots or JSXGraph. You can test each copy before students see it. STACK itself is not needed: XML
exports can be imported too.

</details>

<details>
<summary><b>How sure is "the same expression"?</b> Exact where possible, else compared at several random points</summary>

<br>

This is reliable for the usual elementary functions. Two expressions that differ only at single points, for example at a removable
singularity, count as equal. An answer that needs too much work is not marked as passed and gets the note `toolarge`; usual
answers stay far below this limit.

</details>

**Install** on Moodle 5.0 to 5.3: [ZIP](https://github.com/Fliega/moodle-qtype_algebrapro/releases), folder `question/type/algebrapro`, from 5.1 under `public/`. Moodle 4.5 and the Moodle
App are not supported. After an update from before 1.0.5, read [UPGRADING.md](UPGRADING.md) before you regrade.

## Quality

<details>
<summary>264 unit tests, 300 students, and 4,135 inputs compared between preview and server. Not tried on Safari or Firefox.</summary>

<br>

| What | How much (version 1.0.6; the rows marked * were measured with 1.0.5) |
|---|---|
| Unit tests | 264 tests with 864 checks, Moodle 5.3, PostgreSQL and MariaDB |
| Browser tests | 9 scenarios with 127 steps in Chrome on Moodle 5.3, with accessibility checks |
| JavaScript | 90 tests of the scripts of the page with Node, among them slow, silent and refusing servers |
| Mathematics * | 206 pairs of inputs with the same meaning and 147 with another one; 4,135 inputs read by preview and server and compared; 200,000 pairs of numbers from 1e-40 to 1e6 |
| Trial * | 300 students, 15 questions, two quizzes with 300 attempts each, with reports, regrading, backup and restore |
| Update from 1.0.4 * | 600 attempts kept marks and texts; a regrade of 9,000 answers changed only wrong answers for very small numbers |
| Outages * | server slow, silent or refusing, and session ended, while a question was edited |
| Security * | called as manager, teacher, tutor of one group, teacher without a group, student and visitor |

Also not tested: screen readers in this version, Moodle on Windows servers, more than 300 students at the same moment. The [test
plan](https://github.com/Fliega/moodle-qtype_algebrapro/blob/main/docs/TEST_PLAN.md) has all cases and measured times.

</details>

---

[Reference](docs/reference.md) | [Web services](docs/web-services.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
