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

/**
 * Global Search Engine for Moodle
 *
 * @package local_search
 * @subpackage document_wrappers
 * @author Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Contributor: Tatsuva Shirai 20090530
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for assignment activity module
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use local_search\document_wrapper;
use moodle_url;
use context_module;
use StdClass;

/**
 * the document wrapper
 */
class assign_document_wrapper extends document_wrapper {
    /** @var string $modname */
    protected static $modname = 'assign';

    /**
     * constructs a valid link to an assign content
     * @param int instanceid this course module
     * @param contextid usually a context id, if link depends on context. Here used to transmit itemtype.
     * @return a well formed link to this search context display
     */
    public static function make_link($instanceid, $contextid = null) {

        $itemtype = $contextid;

        if ($itemtype == 'description') {
            return new moodle_url('/mod/assign/view.php', ['id' => $instanceid]);
        }
        if ($itemtype == 'submission') {
            return new moodle_url('/mod/assign/view.php', ['id' => $instanceid]);
        }
    }

    /**
     * part of search engine API
     * @return an array of instances
     */
    public static function get_iterator() {
        global $DB;

        if ($assignments = $DB->get_records('assign')) {
            return $assignments;
        } else {
            return [];
        }
    }

    /**
     * Gets the documents of an assignment : its description and the text of the submitted files.
     * @param object $instance an assign record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        global $DB;

        $cm = get_coursemodule_from_instance('assign', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [self::build_description($instance, $cm, $context)];

        $config = get_config('local_search');
        if (!empty($config->enable_file_indexing)) {
            $select = "contextid = ? AND component = 'assignsubmission_file' AND filearea = 'submission_files' AND filename <> '.'";
            foreach ($DB->get_fieldset_select('files', 'id', $select, [$context->id]) as $fileid) {
                if ($document = self::get_submission_document($fileid)) {
                    $documents[] = $document;
                }
            }
        }

        mtrace("finished assign {$instance->name}");
        return $documents;
    }

    /**
     * Returns the document of an assignment description or of a submitted file.
     * @param int $id the assignment id (description) or the file id (submission)
     * @param string $itemtype
     * @return \local_search\document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        if ($itemtype == 'submission') {
            return self::get_submission_document($id);
        }

        if (!$assignment = $DB->get_record('assign', ['id' => $id])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('assign', $assignment->id, $assignment->course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        return self::build_description($assignment, $cm, context_module::instance($cm->id));
    }

    /**
     * Returns the table definitions used for the differential update of the index. Submissions documents
     * are identified by the submitted files.
     * @return array
     */
    public static function db_names() {
        $config = get_config('local_search');

        $filewhere = "f.component = 'assignsubmission_file' AND f.filearea = 'submission_files' AND f.filename <> '.'";
        if (empty($config->enable_file_indexing)) {
            $filewhere = '1 = 0';
        }

        return [
            ['id', 'assign', 'timemodified', 'timemodified', 'description'],
            ['f.id', 'files', 'f.timecreated', 'f.timemodified', 'submission', $filewhere, ' f '],
        ];
    }

    /**
     * this function handles the access policy to contents indexed as searchable documents. If this
     * function does not exist, the search engine assumes access is allowed.
     * When this point is reached, we already know that :
     * - user is legitimate in the surrounding context
     * - user may be guest and guest access is allowed to the module
     * - the function may perform local checks within the module information logic
     * @param path the access path to the module script code
     * @param itemtype the information subclassing (usefull for complex modules, defaults to 'standard')
     * @param this_id the item id within the information class denoted by entry_type. In chats, this id
     * points out a session history which is a close sequence of messages.
     * @param user the user record denoting the user who searches
     * @param group_id the current group used by the user when searching
     * @uses CFG
     * @return true if access is allowed, false elsewhere
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $CFG, $DB;

        require_once($CFG->dirroot.'/mod/assign/locallib.php');

        if (!$cm = self::get_visible_cm($contextid, 'assign', $user)) {
            return false;
        }

        if ($itemtype == 'description') {
            if (!$assignment = $DB->get_record('assign', ['id' => $cm->instance])) {
                return false;
            }
            // The description may be hidden until submissions are open.
            if (!$assignment->alwaysshowdescription && time() < $assignment->allowsubmissionsfromdate) {
                return has_capability('mod/assign:grade', $cm->context, $user->id);
            }
            return true;
        }

        if ($itemtype == 'submission') {
            // Submission documents are identified by the submitted file.
            $file = get_file_storage()->get_file_by_id($thisid);
            if (!$file || $file->get_contextid() != $contextid) {
                return false;
            }
            $params = ['id' => $file->get_itemid(), 'assignment' => $cm->instance];
            if (!$submission = $DB->get_record('assign_submission', $params)) {
                return false;
            }
            $assign = new \assign($cm->context, $cm, $cm->get_course());
            if (empty($submission->userid)) {
                // Team submission.
                return $assign->can_view_group_submission($submission->groupid);
            }
            return $assign->can_view_submission($submission->userid);
        }

        // Unknown type of information.
        return false;
    }

    /**
     * this call back is called when displaying the link for some last post processing
     *
     */
    public static function link_post_processing($title) {
        // Translates the information type that prefixes the indexed title.
        $title = preg_replace_callback('/^(description|submission):/i', function ($matches) {
            if (strtolower($matches[1]) == 'description') {
                return get_string('description').':';
            }
            return get_string('submission', 'assign').':';
        }, $title);

        return parent::link_post_processing($title);
    }

    /**
     * Builds the description document of an assignment.
     * @param object $assignment an assign record
     * @param object $cm the course module
     * @param \context $context the module context
     * @return assign_document
     */
    protected static function build_description($assignment, $cm, $context) {
        $vars = get_object_vars($assignment);
        $vars['datemodified'] = $assignment->timemodified;
        return new assign_document($vars, $cm->id, 'description', $assignment->course, 0, $context->id);
    }

    /**
     * Builds the document of a submitted file, if file indexing is enabled and the file can be converted to text.
     * @param int $fileid
     * @return \local_search\document|null
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    protected static function get_submission_document($fileid) {
        global $DB;

        $config = get_config('local_search');
        if (empty($config->enable_file_indexing)) {
            return null;
        }

        $file = get_file_storage()->get_file_by_id($fileid);
        if (!$file || $file->get_component() != 'assignsubmission_file') {
            return null;
        }
        if (!$submission = $DB->get_record('assign_submission', ['id' => $file->get_itemid()])) {
            return null;
        }
        if (!$assignment = $DB->get_record('assign', ['id' => $submission->assignment])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('assign', $assignment->id, $assignment->course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $context = context_module::instance($cm->id);
        $owner = $submission->userid ? $DB->get_record('user', ['id' => $submission->userid]) : null;

        $object = new StdClass();
        $object->id = $submission->id;
        $object->fileid = $file->get_id();
        $object->name = $assignment->name;
        $object->assignmentname = $assignment->name;
        $object->timecreated = $submission->timecreated;
        $object->authors = $owner ? fullname($owner) : '';
        $object->cmid = $cm->id;
        $object->courseid = $assignment->course;

        $void = [];
        $document = search_get_physical_file(
            $void,
            $file,
            $object,
            $context->id,
            '\\local_search\\document\\assign_submission_document',
            true
        );
        return $document ?: null;
    }
}
