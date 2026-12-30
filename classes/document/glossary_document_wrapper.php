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
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for glossary activity module
 * This file contains a mapping between a glossary entry and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/glossary/lib.php
 *
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

use context_course;
use context_module;
use local_search\document_wrapper;
use moodle_url;
use StdClass;

/**
 * Glossary document wrapper class.
 */
class glossary_document_wrapper extends document_wrapper {

    /**
     * constructs valid access links to information
     * @param entry_id the id of the glossary entry
     * @return a full featured link element as a string
     */
    public static function make_link($instanceid, $contextid = null) {
        return new moodle_url('/mod/glossary/showentry.php', ['eid' => $instanceid]);
    }

    /**
     * part of search engine API
     *
     */
    public static function get_iterator() {
        global $DB;

        $glossaries = $DB->get_records('glossary');
        return $glossaries;
    }

    /**
     * Gets the documents of the entries of a glossary and of their comments.
     * @param object $instance a glossary record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        global $DB;

        $cm = get_coursemodule_from_instance('glossary', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        foreach ($DB->get_records('glossary_entries', ['glossaryid' => $instance->id]) as $entry) {
            $vars = get_object_vars($entry);
            $documents[] = new glossary_document($vars, $instance->course, $context->id);
        }

        foreach (self::get_comments('ge.glossaryid = ?', [$instance->id]) as $comment) {
            $vars = get_object_vars($comment);
            $documents[] = new glossary_comment_document($vars, $instance->course, $context->id);
        }
        return $documents;
    }

    /**
     * Returns the document of a glossary entry or of an entry comment.
     * @param int $id the entry or comment id
     * @param string $itemtype 'standard' or 'comment'
     * @return \local_search\document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        if ($itemtype == 'comment') {
            $comments = self::get_comments('c.id = ?', [$id]);
            if (!$object = reset($comments)) {
                return null;
            }
        } else if (!$object = $DB->get_record('glossary_entries', ['id' => $id])) {
            return null;
        }

        $cm = get_coursemodule_from_instance('glossary', $object->glossaryid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $context = context_module::instance($cm->id);

        $vars = get_object_vars($object);
        if ($itemtype == 'comment') {
            return new glossary_comment_document($vars, $cm->course, $context->id);
        }
        return new glossary_document($vars, $cm->course, $context->id);
    }

    /**
     * Returns the table definitions used for the differential update of the index.
     * @return array
     */
    public static function db_names() {
        return [
            ['id', 'glossary_entries', 'timecreated', 'timemodified', 'standard'],
            ['c.id', 'comments', 'c.timecreated', 'c.timecreated', 'comment', "c.component = 'mod_glossary'",
                    ' c JOIN {glossary_entries} ge ON ge.id = c.itemid '],
        ];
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
     * @param int $thisid the item id within the information class denoted by itemtype. In glossaries, this id
     * points out the indexed glossary item.
     * @param object $user the user record denoting the user who searches
     * @param int $groupid the current group used by the user when searching
     * @param int $contextid the current group used by the user when searching
     * @return true if access is allowed, false elsewhere
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $CFG, $DB;

        require_once($CFG->dirroot.'/mod/glossary/lib.php');

        if (!$cm = self::get_visible_cm($contextid, 'glossary', $user)) {
            return false;
        }

        if ($itemtype == 'standard') {
            $entryid = $thisid;
        } else if ($itemtype == 'comment') {
            // The commented item is the glossary entry.
            $entryid = $DB->get_field('comments', 'itemid', ['id' => $thisid]);
        } else {
            return false;
        }

        $entry = $DB->get_record('glossary_entries', ['id' => $entryid, 'glossaryid' => $cm->instance]);
        if (!$entry) {
            return false;
        }

        // Approval check.
        return glossary_can_view_entry($entry, $cm);
    }

    /**
     * Gets entry comments with the information needed to build their documents.
     * @param string $where
     * @param array $params
     * @return array
     */
    protected static function get_comments($where, $params) {
        global $DB;

        $sql = "
            SELECT
                c.id,
                c.userid,
                c.content,
                c.timecreated,
                c.timecreated AS timemodified,
                ge.id AS entryid,
                ge.glossaryid,
                ge.concept
            FROM
                {comments} c
            JOIN
                {glossary_entries} ge
            ON
                ge.id = c.itemid
            WHERE
                c.component = 'mod_glossary' AND
                {$where}
        ";
        return $DB->get_records_sql($sql, $params);
    }
}
