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

namespace local_devassist\form;

use local_devassist\local\backup_set;
use local_devassist\local\restore\restore_base;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Restoring form by uploading a zip file.
 *
 * @package    local_devassist
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore extends \moodleform {
    /**
     * Form definition.
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('restore', 'local_devassist'));
        $mform->addHelpButton('general', 'restore', 'local_devassist');

        $sets = ['' => get_string('restore_upload', 'local_devassist')];
        foreach (backup_set::find(make_temp_directory('local_devassist')) as $key => $set) {
            $sets[$key] = get_string('backup_' . $set->thing, 'local_devassist') . ', ' . userdate($set->time)
                . ', ' . $set->format . ', ' . display_size($set->size);
        }
        $mform->addElement('select', 'set', get_string('restore_source', 'local_devassist'), $sets);

        $mform->addElement(
            'filemanager',
            'archives',
            get_string('restore_files_upload', 'local_devassist'),
            null,
            ['maxbytes' => 0, 'subdirs' => 0, 'maxfiles' => -1]
        );
        $mform->hideIf('archives', 'set', 'neq', '');
        $mform->addHelpButton('set', 'restore_source', 'local_devassist');
        $mform->addHelpButton('archives', 'restore_files_upload', 'local_devassist');

        $options = ['' => get_string('restore_auto', 'local_devassist')] + restore_base::get_options();
        $mform->addElement('select', 'type', get_string('restore_type', 'local_devassist'), $options);
        $mform->addHelpButton('type', 'restore_type', 'local_devassist');

        backup::add_maintenance_note($mform);
        $mform->addElement('checkbox', 'confirm', get_string('restore_confirm', 'local_devassist'));
        $mform->addHelpButton('confirm', 'restore_confirm', 'local_devassist');
        $mform->addRule('confirm', null, 'required', null, 'client');

        $this->add_action_buttons(true, get_string('restore', 'local_devassist'));
    }

    /**
     * Find the files to restore and the kind of backup they are.
     *
     * @param object $data submitted data.
     * @return array{0: string|null, 1: array} the kind and the paths keyed by name.
     */
    public static function get_source(object $data): array {
        global $USER;
        $source = [];
        if (!empty($data->set)) {
            $sets = backup_set::find(make_temp_directory('local_devassist'));
            $source = isset($sets[$data->set]) ? $sets[$data->set]->files : [];
        } else if (!empty($data->archives)) {
            $context = \context_user::instance($USER->id);
            $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $data->archives, 'filename', false);
            $directory = make_request_directory();
            foreach ($files as $file) {
                $path = $directory . '/' . $file->get_filename();
                $file->copy_content_to($path);
                $source[$file->get_filename()] = $path;
            }
        }
        $type = !empty($data->type) ? $data->type : backup_set::thing(array_keys($source));
        return [$type, $source];
    }

    /**
     * Check there is something to restore.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = [];
        [$type, $source] = self::get_source((object)$data);
        if (!$source) {
            $errors['archives'] = get_string('required');
        } else if (($named = backup_set::thing(array_keys($source))) && $type && $named !== $type) {
            $errors['type'] = get_string('restore_wrongtype', 'local_devassist');
        } else if (!$type) {
            $errors['type'] = get_string('restore_unknowntype', 'local_devassist');
        }
        return $errors;
    }
}
