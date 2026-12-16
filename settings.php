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
 * Admin settings and pages of the AlgebraPro question type.
 *
 * @package    qtype_algebrapro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$hidden = $qtype->is_enabled() === false;
$ADMIN->add('qtypesettings', new admin_category(
    'qtypealgebraprofolder',
    new lang_string('pluginname', 'qtype_algebrapro'),
    $hidden
));

$settings = new admin_settingpage(
    $section,
    new lang_string('settings', 'qtype_algebrapro'),
    'moodle/question:config',
    $hidden
);

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'qtype_algebrapro/defaultsheading',
        new lang_string('defaultsheading', 'qtype_algebrapro'),
        new lang_string('defaultsheading_desc', 'qtype_algebrapro')
    ));

    // A pattern instead of PARAM_FLOAT: PHP turns 0.00001 into "1.0E-5", which the float check reports as invalid.
    // Accepts 0.00001, .001, 0,01 and 1e-5; the value is read with \qtype_algebrapro\local\tolerance::parse().
    // Only core classes are used here, because settings load before Moodle sees new plugin classes on upgrade.
    $settings->add(new admin_setting_configtext(
        'qtype_algebrapro/tolerance',
        new lang_string('tolerance', 'qtype_algebrapro'),
        new lang_string('tolerance_desc', 'qtype_algebrapro'),
        '0.00001',
        '/^\s*(0*[.,]\d*[1-9]\d*|[1-9](?:[.,]\d+)?[eE]-[1-9]\d*)\s*$/',
        10
    ));

    $settings->add(new admin_setting_configselect(
        'qtype_algebrapro/allowdecimalcomma',
        new lang_string('allowdecimalcomma', 'qtype_algebrapro'),
        new lang_string('allowdecimalcomma_desc', 'qtype_algebrapro'),
        1,
        [0 => new lang_string('no'), 1 => new lang_string('yes')]
    ));

    $settings->add(new admin_setting_configselect(
        'qtype_algebrapro/showkeypad',
        new lang_string('showkeypad', 'qtype_algebrapro'),
        new lang_string('showkeypad_desc', 'qtype_algebrapro'),
        1,
        [0 => new lang_string('no'), 1 => new lang_string('yes')]
    ));

    $settings->add(new admin_setting_configtext_with_maxlength(
        'qtype_algebrapro/numvariants',
        new lang_string('numvariants', 'qtype_algebrapro'),
        new lang_string('numvariants_desc', 'qtype_algebrapro'),
        50,
        PARAM_INT,
        5,
        4
    ));

    $settings->add(new admin_setting_heading(
        'qtype_algebrapro/studentheading',
        new lang_string('studentheading', 'qtype_algebrapro'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'qtype_algebrapro/livepreview',
        new lang_string('livepreview', 'qtype_algebrapro'),
        new lang_string('livepreview_desc', 'qtype_algebrapro'),
        1
    ));

    $settings->add(new admin_setting_heading(
        'qtype_algebrapro/migrationheading',
        new lang_string('migratepage', 'qtype_algebrapro'),
        new lang_string(
            'migrationheading_desc',
            'qtype_algebrapro',
            (new moodle_url('/question/type/algebrapro/migrate.php'))->out()
        )
    ));
}

$ADMIN->add('qtypealgebraprofolder', $settings);
$ADMIN->add('qtypealgebraprofolder', new admin_externalpage(
    'qtype_algebrapro_migrate',
    new lang_string('migratepage', 'qtype_algebrapro'),
    new moodle_url('/question/type/algebrapro/migrate.php'),
    'qtype/algebrapro:migrate',
    $hidden
));

// Everything was added to the category above.
$settings = null;
