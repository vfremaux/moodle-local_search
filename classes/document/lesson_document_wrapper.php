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
 * @author Michael Campanis (mchampan) [cynnical@gmail.com], Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Contributor: Tatsuva Shirai 20090530
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for lesson activity module
 * This file contains the mapping between a lesson page and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/lesson/lib.php
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use context_course;
use context_module;
use local_search\document_wrapper;
use moodle_url;
use StdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/mod/lesson/lib.php');

/**
 * Lesson document wrapper class.
 */
class lesson_document_wrapper extends document_wrapper {

    /**
     * constructs a valid link to a chat content
     * @param int $lessonid the lesson module
     * @param int $itemid the id of a single page
     * @return a well formed link to lesson page
     */
    public static function make_link($instanceid, $contextid = null) {

        // Get an additional subentity id dynamically.
        $extravars = func_get_args();
        array_shift($extravars);
        $itemtype = array_shift($extravars);

        if ($itemtype == 'page') {

            $itemid = array_shift($extravars);
            return new moodle_url('/mod/lesson/view.php', ['id' => $instanceid, 'pageid' => $itemid]);
        }
        return new moodle_url('/mod/lesson/view.php', ['id' => $instanceid]);
    }

    /**
     * search standard API
     *
     */
    public static function get_iterator() {
        global $DB;

        if ($lessons = $DB->get_records('lesson')) {
            return $lessons;
        } else {
            return [];
        }
    }

    /**
     * Gets the documents of the pages of a lesson.
     * @param object $instance a lesson record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        global $DB;

        if (!$instance) {
            return [];
        }
        $cm = get_coursemodule_from_instance('lesson', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        foreach ($DB->get_records('lesson_pages', ['lessonid' => $instance->id]) as $page) {
            $vars = get_object_vars($page);
            $documents[] = new lesson_document($vars, $cm->id, $instance->course, 'page', $context->id);
        }
        return $documents;
    }

    /**
     * Returns the document of a lesson page.
     * @param int $id the lesson page id
     * @param string $itemtype
     * @return lesson_document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        if (!$page = $DB->get_record('lesson_pages', ['id' => $id])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('lesson', $page->lessonid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $vars = get_object_vars($page);
        return new lesson_document($vars, $cm->id, $cm->course, $itemtype, context_module::instance($cm->id)->id);
    }

    /**
     * returns the var names needed to build a sql query for addition/deletions
     *
     */
    public static function db_names() {
        /*
         * [primary id], [table name], [time created field name], [time modified field name] [itemtype]
         * [select for getting itemtype]
         */
        return [['id', 'lesson_pages', 'timecreated', 'timemodified', 'page']];
    }

    /**
     * this function handles the access policy to contents indexed as searchable documents. If this
     * function does not exist, the search engine assumes access is allowed.
     * When this point is reached, we already know that :
     * - user is legitimate in the surrounding context
     * - user may be guest and guest access is allowed to the module
     * - the function may perform local checks within the module information logic
     * @param string $path the access path to the module script code
     * @param string $itemtype the information subclassing (usefull for complex modules, defaults to 'standard')
     * @param int $thisid the item id within the information class denoted by itemtype. In lessons, this id
     * points out the individual page.
     * @param object $user the user record denoting the user who searches
     * @param int $groupid the current group used by the user when searching
     * @param int $contextid the id of the context used when indexing
     * @uses CFG, USER
     * @return true if access is allowed, false elsewhere
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $DB;

        if (!$cm = self::get_visible_cm($contextid, 'lesson', $user)) {
            return false;
        }

        $page = $DB->get_record('lesson_pages', ['id' => $thisid, 'lessonid' => $cm->instance]);
        $lesson = $DB->get_record('lesson', ['id' => $cm->instance]);
        if (!$page || !$lesson) {
            return false;
        }

        if (
            has_capability('mod/lesson:edit', $cm->context, $user->id) ||
            has_capability('mod/lesson:manage', $cm->context, $user->id)
        ) {
            return true;
        }

        // Lesson not yet open, or protected by a password that cannot be asked in search results.
        if (time() < $lesson->available || $lesson->usepassword) {
            return false;
        }

        // The user must have tried the page at least once.
        $params = ['lessonid' => $lesson->id, 'pageid' => $page->id, 'userid' => $user->id];
        if (!$DB->record_exists('lesson_attempts', $params)) {
            return false;
        }

        // With only one try allowed, the page is only shown if it has been correctly answered.
        return $lesson->retake || $DB->record_exists('lesson_attempts', $params + ['correct' => 1]);
    }

}
