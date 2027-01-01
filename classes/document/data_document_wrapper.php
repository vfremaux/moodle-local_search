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
 * @author Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Contributor: Tatsuva Shirai 20090530
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for data activity module
 * This file contains the mapping between a database object and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/data/lib.php
 *
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use stdCLass;
use moodle_url;
use context_module;
use local_search\document_wrapper;

/**
 * Document wrapper class.
 */
class data_document_wrapper extends document_wrapper {
    /**
     * constructs a valid link to a data record content
     * @param int $instanceid the database reference
     * @param int $contextid
     * @return a valid url top access the information as a string
     */
    public static function make_link($instanceid, $contextid = null) {
        // Get an additional subentity id dynamically.
        $extravars = func_get_args();
        array_shift($extravars);
        $recordid = array_shift($extravars);

        return new moodle_url('/mod/data/view.php', ['d' => $instanceid, 'rid' => $recordid]);
    }

    /**
     * fetches all the records for a given database
     * @param int $databaseid the database
     * @param string $typematch a comma separated list of types that should be considered for searching or *
     * @param $int $recordid
     * @return an array of objects representing the data records.
     */
    public static function get_data_records($databaseid, $typematch = '*', $recordid = 0) {
        global $DB;

        $fieldset = $DB->get_records('data_fields', ['dataid' => $databaseid]);
        $uniquerecordclause = ($recordid > 0) ? " AND c.recordid = $recordid " : '';
        $query = "
            SELECT
               c.*
            FROM
                {data_content} as c,
                {data_records} as r
            WHERE
                c.recordid = r.id AND
                r.dataid = ?
                $uniquerecordclause
            ORDER BY
                c.fieldid
        ";
        $data = $DB->get_records_sql($query, [$databaseid]);
        $records = [];
        if ($data) {
            foreach ($data as $adatum) {
                if (
                    $typematch == '*' ||
                        preg_match("/\\b{$fieldset[$adatum->fieldid]->type}\\b/", $typematch)
                ) {
                    if (!isset($records[$adatum->recordid])) {
                        $records[$adatum->recordid]['_first'] = $adatum->content.' '.$adatum->content1.' '.$adatum->content2;
                        $records[$adatum->recordid]['_first'] .= ' '.$adatum->content3.' '.$adatum->content4.' ';
                    } else {
                        $records[$adatum->recordid][$fieldset[$adatum->fieldid]->name] = $adatum->content.' '.$adatum->content1;
                        $records[$adatum->recordid][$fieldset[$adatum->fieldid]->name] .= ' '.$adatum->content2;
                        $records[$adatum->recordid][$fieldset[$adatum->fieldid]->name] .= ' '.$adatum->content3;
                        $records[$adatum->recordid][$fieldset[$adatum->fieldid]->name] .= ' '.$adatum->content4.' ';
                    }
                }
            }
        }
        return $records;
    }

    /**
     * part of search engine API
     *
     */
    public static function get_iterator() {
        global $DB;

        $databases = $DB->get_records('data');
        return $databases;
    }

    /**
     * Gets the documents of the records of a database and of their comments.
     * @param object $instance a data record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        global $DB;

        $cm = get_coursemodule_from_instance('data', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        $titles = [];
        $records = $DB->get_records('data_records', ['dataid' => $instance->id]);
        foreach (self::get_data_records($instance->id, 'text,textarea') as $recordid => $fields) {
            if (!isset($records[$recordid])) {
                continue;
            }
            $record = self::add_record_text($records[$recordid], $fields);
            $titles[$recordid] = $record->title;
            $vars = get_object_vars($record);
            $documents[] = new data_document($vars, $instance->course, $context->id);
        }

        foreach (self::get_comments('dr.dataid = ?', [$instance->id]) as $comment) {
            $comment->title = $titles[$comment->recordid] ?? '';
            $vars = get_object_vars($comment);
            $documents[] = new data_comment_document($vars, $instance->course, $context->id);
        }
        return $documents;
    }

    /**
     * Returns the document of a database record or of a record comment.
     * @param int $id the record or comment id
     * @param string $itemtype 'record' or 'comment'
     * @return \local_search\document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        $comment = null;
        $recordid = $id;
        if ($itemtype == 'comment') {
            $comments = self::get_comments('c.id = ?', [$id]);
            if (!$comment = reset($comments)) {
                return null;
            }
            $recordid = $comment->recordid;
        } else if ($itemtype != 'record') {
            mtrace('Error : bad or missing item type');
            return null;
        }

        if (!$record = $DB->get_record('data_records', ['id' => $recordid])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('data', $record->dataid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $context = context_module::instance($cm->id);

        $contents = self::get_data_records($record->dataid, 'text,textarea', $record->id);
        $fields = $contents[$record->id] ?? null;

        if ($comment) {
            $comment->title = $fields['_first'] ?? '';
            $vars = get_object_vars($comment);
            return new data_comment_document($vars, $cm->course, $context->id);
        }

        if (!$fields) {
            return null;
        }
        $record = self::add_record_text($record, $fields);
        $vars = get_object_vars($record);
        return new data_document($vars, $cm->course, $context->id);
    }

    /**
     * Returns the table definitions used for the differential update of the index.
     * @return array
     */
    public static function db_names() {
        return [
            ['id', 'data_records', 'timecreated', 'timemodified', 'record'],
            ['c.id', 'comments', 'c.timecreated', 'c.timecreated', 'comment', "c.component = 'mod_data'",
                    ' c JOIN {data_records} dr ON dr.id = c.itemid '],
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
     * @param int $thisid the item id within the information class denoted by itemtype. In databases, this id
     * points out an indexed data record page.
     * @param object $user the user record denoting the user who searches
     * @param int $groupid the current group used by the user when searching
     * @param int $contextid
     * @return true if access is allowed, false elsewhere
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $CFG, $DB;

        require_once($CFG->dirroot.'/mod/data/locallib.php');

        if (!$cm = self::get_visible_cm($contextid, 'data', $user)) {
            return false;
        }

        if ($itemtype == 'record') {
            $recordid = $thisid;
        } else if ($itemtype == 'comment') {
            // The commented item is the database record.
            $recordid = $DB->get_field('comments', 'itemid', ['id' => $thisid]);
        } else {
            // We do not know what type of information is required.
            return false;
        }

        $record = $DB->get_record('data_records', ['id' => $recordid, 'dataid' => $cm->instance]);
        $data = $DB->get_record('data', ['id' => $cm->instance]);
        if (!$record || !$data) {
            return false;
        }

        if (has_capability('mod/data:manageentries', $cm->context, $user->id)) {
            return true;
        }

        $isowner = $record->userid == $user->id;
        if (!$isowner && !has_capability('mod/data:viewentry', $cm->context, $user->id)) {
            return false;
        }

        // Group check : in separate groups mode, entries of other groups are not visible.
        if (
            $record->groupid > 0 &&
            groups_get_activity_groupmode($cm) == SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', $cm->context, $user->id) &&
            !groups_is_member($record->groupid, $user->id)
        ) {
            return false;
        }

        // Approval check.
        if (!data_can_view_record($data, $record, 0, false)) {
            return false;
        }

        // The user may need to post some entries before viewing the others.
        if (!$isowner && $data->requiredentriestoview > 0) {
            $params = ['dataid' => $data->id, 'userid' => $user->id];
            if ($DB->count_records('data_records', $params) < $data->requiredentriestoview) {
                return false;
            }
        }

        // Read only period check.
        $now = time();
        if ($data->timeviewfrom > 0 && $now < $data->timeviewfrom) {
            return false;
        }
        if ($data->timeviewto > 0 && $now > $data->timeviewto) {
            return false;
        }

        // Activity availability period.
        [$available] = data_get_time_availability_status($data, false, $cm->context);
        return $available;
    }

    /**
     * Adds title and content to a database record.
     * @param object $record the data record
     * @param array $fields the text fields of the record, as given by get_data_records()
     * @return object the completed record
     */
    protected static function add_record_text($record, array $fields) {
        $record->title = $fields['_first'] ?? '';
        unset($fields['_first']);
        $record->content = implode(' ', $fields);
        return $record;
    }

    /**
     * Gets record comments with the information needed to build their documents.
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
                c.timecreated AS modified,
                dr.id AS recordid,
                dr.dataid,
                dr.groupid
            FROM
                {comments} c
            JOIN
                {data_records} dr
            ON
                dr.id = c.itemid
            WHERE
                c.component = 'mod_data' AND
                {$where}
        ";
        $comments = $DB->get_records_sql($sql, $params);
        foreach ($comments as $comment) {
            $user = $DB->get_record('user', ['id' => $comment->userid]);
            $comment->author = $user ? fullname($user) : '';
        }
        return $comments;
    }
}
