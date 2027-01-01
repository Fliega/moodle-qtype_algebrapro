# Upgrading

Notes for administrators and developers who move between versions of AlgebraPro.

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Changes that need action, and changes to an API or the database, are listed here by version from now on. Earlier ones are
described in the changelog.

## 1.0.6

No step is needed. A regrade can raise the mark of answers that were read wrongly before: raised digits such as `x¹²`, and decimal
commas in the brackets of a function, such as `sin(0,5)`.

## 1.0.5

- **Answer boxes for units.** The update sets boxes back to "Value with units" that the editing form had turned into
  "Algebraic expression". As long as such a box was wrong, students could only enter a number without a unit, and some
  response trees gave marks for the number. The box now refuses an answer without a unit, so a regrade of these attempts
  takes those marks away. Do not regrade attempts from that time, or set their marks by hand.
- **Small numbers.** Answers below 1 that are off by more than 0.1 % and by more than the tolerance are wrong after a regrade,
  for example 0 for 6.6*10^-34 or 0.000012 for 0.0000123. They were accepted before.
- **Rounding noise stored by an earlier version.** If a question variable should be 0 but was calculated as a tiny number, such as
  0.1+0.2-0.3 = 5.55*10^-17, attempts keep that number. The answer 0 counts as wrong for them after a regrade. New attempts are
  not affected.
- The upgrade does not change stored answers, marks or the numbers shown in an attempt.
