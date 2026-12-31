<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_devassist\local;

/**
 * The lib.php callbacks which can be added, with their documentation. Names and parameters follow Moodle 5.2.
 *
 * In a template {function} is the full name of the function and {component} the plugin.
 *
 * @package    local_devassist
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lib_callbacks {
    /**
     * The callbacks core calls for a type of plugin.
     *
     * @param string $type
     * @return string[] template by callback.
     */
    public static function for_type(string $type): array {
        $templates = [];
        foreach (self::all() as $name => [$only, $not, $template]) {
            if ((!$only || in_array($type, $only)) && !in_array($type, $not)) {
                $templates[$name] = $template;
            }
        }
        return $templates;
    }

    /**
     * Every template: types which have it (empty for all), types which do not, code.
     *
     * @return array[]
     */
    protected static function all(): array {
        $pluginfile = <<<'CODE'
/**
 * Serve the files of the plugin. Send the file and exit, returning means it was not found.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args item id, path and file name
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function {function}($course, $cm, $context, $filearea, array $args, $forcedownload, array $options = []) {
    require_login($course, false, $cm);
    // Check the capability which the files of this area need.
    require_capability('moodle/site:config', $context);
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, '{component}', $filearea, $itemid, $filepath, $filename);
    if (!$file) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
}
CODE;
        $node = function (string $summary, string $params, string $arguments): string {
            return "/**\n * $summary\n *\n$params */\nfunction {function}($arguments) {\n}";
        };
        $course = " * @param navigation_node \$node\n * @param stdClass \$course\n * @param context \$context\n";
        $user = " * @param navigation_node \$node\n * @param stdClass \$user\n * @param context_user \$usercontext\n"
            . " * @param stdClass \$course\n * @param context_course \$coursecontext\n";
        $userargs = 'navigation_node $node, $user, $usercontext, $course, $coursecontext';

        return [
            'pluginfile' => [[], ['block'], $pluginfile],
            'extend_navigation' => [['local'], [], $node(
                'Add to the navigation.',
                " * @param global_navigation \$navigation\n",
                'global_navigation $navigation'
            )],
            'extend_settings_navigation' => [['local'], [], $node(
                'Add to the settings menu.',
                " * @param settings_navigation \$navigation\n * @param context \$context\n",
                'settings_navigation $navigation, context $context'
            )],
            'extend_navigation_course' => [[], [], $node(
                'Add to the menu of a course.',
                $course,
                'navigation_node $node, stdClass $course, context $context'
            )],
            'extend_navigation_frontpage' => [[], [], $node(
                'Add to the menu of the front page.',
                $course,
                'navigation_node $node, stdClass $course, context $context'
            )],
            'extend_navigation_user' => [[], ['report'], $node('Add to the menu of a user.', $user, $userargs)],
            'extend_navigation_user_settings' => [[], [], $node('Add to the preferences of a user.', $user, $userargs)],
            'extend_navigation_category_settings' => [[], [], $node(
                'Add to the menu of a course category.',
                " * @param navigation_node \$node\n * @param context_coursecat \$context\n",
                'navigation_node $node, context_coursecat $context'
            )],
            'myprofile_navigation' => [[], [], <<<'CODE'
/**
 * Add to the profile page of a user.
 *
 * @param \core_user\output\myprofile\tree $tree
 * @param stdClass $user
 * @param bool $iscurrentuser
 * @param stdClass $course
 */
function {function}(\core_user\output\myprofile\tree $tree, $user, bool $iscurrentuser, $course) {
}
CODE],
            'output_fragment' => [[], [], <<<'CODE'
/**
 * A piece of a page which JavaScript loads. Core validates the context only, check the capability here.
 *
 * @param array $args the context is in $args['context']
 * @return string html
 */
function {function}(array $args): string {
    require_capability('moodle/site:config', $args['context']);
    return '';
}
CODE],
            'inplace_editable' => [[], [], <<<'CODE'
/**
 * Save a value edited in place. Core checks nothing, validate the context and the capability here.
 *
 * @param string $itemtype
 * @param int $itemid
 * @param mixed $newvalue
 * @return \core\output\inplace_editable
 */
function {function}($itemtype, $itemid, $newvalue) {
    $context = \core\context\system::instance();
    \core_external\external_api::validate_context($context);
    require_capability('moodle/site:config', $context);
    $value = clean_param($newvalue, PARAM_TEXT);
    return new \core\output\inplace_editable('{component}', $itemtype, $itemid, true, s($value), $value);
}
CODE],
            'user_preferences' => [[], [], <<<'CODE'
/**
 * The user preferences of the plugin which may be set by AJAX and web services.
 *
 * @return array[]
 */
function {function}(): array {
    return [
        '{component}_example' => ['type' => PARAM_INT, 'null' => NULL_NOT_ALLOWED, 'default' => 0],
    ];
}
CODE],
            'get_fontawesome_icon_map' => [[], [], <<<'CODE'
/**
 * Font Awesome icons of the plugin.
 *
 * @return string[]
 */
function {function}(): array {
    return ['{component}:example' => 'fa-star'];
}
CODE],
            'coursemodule_standard_elements' => [[], [], <<<'CODE'
/**
 * Add to the settings form of every activity.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function {function}($formwrapper, $mform): void {
}
CODE],
            'coursemodule_validation' => [[], [], <<<'CODE'
/**
 * Check what was added to the settings form of an activity.
 *
 * @param moodleform_mod $formwrapper
 * @param array $data
 * @return array errors by element
 */
function {function}($formwrapper, array $data): array {
    return [];
}
CODE],
            'coursemodule_edit_post_actions' => [[], [], <<<'CODE'
/**
 * Save what was added to the settings form of an activity.
 *
 * @param stdClass $moduleinfo
 * @param stdClass $course
 * @return stdClass the module info
 */
function {function}($moduleinfo, $course) {
    return $moduleinfo;
}
CODE],
            'supports' => [['mod'], [], <<<'CODE'
/**
 * What the activity supports.
 *
 * @param string $feature one of the FEATURE_ constants
 * @return mixed
 */
function {function}(string $feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO => true,
        default => null,
    };
}
CODE],
            'add_instance' => [['mod'], [], <<<'CODE'
/**
 * Add an activity.
 *
 * @param stdClass $data
 * @param mod_form|null $mform
 * @return int id of the new record
 */
function {function}(stdClass $data, $mform = null): int {
    global $DB;
    $data->timemodified = time();
    return $DB->insert_record('{component}', $data);
}
CODE],
            'update_instance' => [['mod'], [], <<<'CODE'
/**
 * Change an activity.
 *
 * @param stdClass $data
 * @param mod_form|null $mform
 * @return bool
 */
function {function}(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    return $DB->update_record('{component}', $data);
}
CODE],
            'delete_instance' => [['mod'], [], <<<'CODE'
/**
 * Delete an activity.
 *
 * @param int $id
 * @return bool
 */
function {function}(int $id): bool {
    global $DB;
    return $DB->delete_records('{component}', ['id' => $id]);
}
CODE],
            'get_coursemodule_info' => [['mod'], [], <<<'CODE'
/**
 * What the course page knows about the activity.
 *
 * @param stdClass $cm
 * @return cached_cm_info|null
 */
function {function}($cm) {
    return null;
}
CODE],
        ];
    }
}
