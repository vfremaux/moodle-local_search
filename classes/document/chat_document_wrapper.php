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
 * document handling for chat activity module
 * This file contains the mapping between a chat history and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/chat/lib.php
 *
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use local_search\document_wrapper;
use moodle_url;
use StdClass;
use context_module;

/**
 * Document wrapper class.
 */
class chat_document_wrapper extends document_wrapper {
    /**
     * constructs a valid link to a chat content
     * @param cm_id the chat course module
     * @param start the start time of the session
     * @param end th end time of the session
     * @return a well formed link to session display
     */
    public static function make_link($instanceid, $contextid = null) {

        // Get an additional subentity id dynamically.
        $extravars = func_get_args();
        array_shift($extravars);
        $start = array_shift($extravars);
        $end = array_shift($extravars);

        return new moodle_url('/mod/chat/report.php', ['id' => $instanceid, 'start' => $start, 'end' => $end]);
    }

    /**
     * Splits the messages of a chat into sessions. A silence of 5 minutes starts a new session.
     * In separate groups mode, each group has its own sessions.
     * @param int $chatid
     * @param int $fromtime
     * @param int $totime
     * @return array of session tracks
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    protected static function get_session_tracks($chatid, $fromtime = 0, $totime = 0) {
        global $DB;

        if (!$chat = $DB->get_record('chat', ['id' => $chatid])) {
            return [];
        }
        $cm = get_coursemodule_from_instance('chat', $chat->id, $chat->course, false, IGNORE_MISSING);
        if (!$cm) {
            mtrace("Missing this chat: Course=".$chat->course."/ ChatID=".$chatid);
            return [];
        }
        $groupmode = groups_get_activity_groupmode($cm);

        $select = 'chatid = ? AND issystem = 0';
        $params = [$chatid];
        if ($fromtime) {
            $select .= ' AND timestamp >= ?';
            $params[] = $fromtime;
        }
        if ($totime) {
            $select .= ' AND timestamp <= ?';
            $params[] = $totime;
        }

        $groupedmessages = [];
        $messages = $DB->get_recordset_select('chat_messages', $select, $params, 'timestamp DESC');
        foreach ($messages as $message) {
            $groupid = ($groupmode == SEPARATEGROUPS) ? $message->groupid : -1;
            $groupedmessages[$groupid][] = $message;
        }
        $messages->close();

        $sessiongap = 5 * 60;
        $tracks = [];
        foreach ($groupedmessages as $groupid => $groupmessages) {
            // We are walking BACKWARDS through the messages.
            $track = null;
            foreach ($groupmessages as $message) {
                if (!$track || ($track->sessionstart - $message->timestamp) >= $sessiongap) {
                    if ($track) {
                        $tracks[] = $track;
                    }
                    $track = new StdClass();
                    $track->sessionend = $message->timestamp;
                    $track->content = '';
                    $track->sessionusers = [];
                    $track->groupid = $groupid;
                }
                $track->sessionstart = $message->timestamp;
                $track->content = $message->message.' '.$track->content;
                if ($message->userid) {
                    $track->sessionusers[$message->userid] = $message->userid;
                }
            }
            if ($track) {
                $tracks[] = $track;
            }
        }

        return $tracks;
    }

    /**
     * part of search engine API
     *
     */
    public static function get_iterator() {
        global $DB;

        $chatrooms = $DB->get_records('chat');
        return $chatrooms;
    }

    /**
     * Gets one search document per chat session.
     * @param object $instance a chat record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        $cm = get_coursemodule_from_instance('chat', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        foreach (self::get_session_tracks($instance->id) as $track) {
            $documents[] = self::build_document($track, $instance, $cm, $context);
        }
        return $documents;
    }

    /**
     * Returns the document of a chat session.
     * @param string $id <chatid>-<sessionstart>-<sessionend>
     * @param string $itemtype
     * @return chat_track_document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        list($chatid, $sessionstart, $sessionend) = explode('-', $id);
        if (!$chat = $DB->get_record('chat', ['id' => $chatid])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('chat', $chat->id, $chat->course, false, IGNORE_MISSING);
        $tracks = self::get_session_tracks($chat->id, $sessionstart, $sessionend);
        if (!$cm || !$tracks) {
            return null;
        }
        return self::build_document($tracks[0], $chat, $cm, context_module::instance($cm->id));
    }

    /**
     * returns the var names needed to build a sql query for addition/deletions
     * // TODO chat indexable records are virtual. Should proceed in a special way
     * [primary id], [table name], [time created field name], [time modified field name]
     */
    public static function db_names() {
        return null;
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
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $DB;

        if (!$cm = self::get_visible_cm($contextid, 'chat', $user)) {
            return false;
        }

        // The document identifier is <chatid>-<sessionstart>-<sessionend>.
        $parts = explode('-', $thisid);
        if ($parts[0] != $cm->instance || !$DB->record_exists('chat', ['id' => $cm->instance])) {
            return false;
        }

        if (!has_capability('mod/chat:readlog', $cm->context, $user->id)) {
            return false;
        }

        // In separate groups mode, only sessions of the user own groups are visible.
        if (
            groups_get_activity_groupmode($cm) == SEPARATEGROUPS &&
            !has_capability('moodle/site:accessallgroups', $cm->context, $user->id)
        ) {
            return $groupid > 0 && groups_is_member($groupid, $user->id);
        }

        return true;
    }

    /**
     * Builds the document of a session track.
     * @param object $track the session track
     * @param object $chat the chat record
     * @param object $cm the course module
     * @param \context $context the module context
     * @return chat_track_document
     */
    protected static function build_document($track, $chat, $cm, $context) {
        global $DB;

        static $authors = [];

        $names = [];
        foreach ($track->sessionusers as $userid) {
            if (!isset($authors[$userid])) {
                $user = $DB->get_record('user', ['id' => $userid]);
                $authors[$userid] = $user ? fullname($user) : '';
            }
            $names[] = $authors[$userid];
        }
        $track->authors = implode(', ', array_filter($names));

        $vars = get_object_vars($track);
        return new chat_track_document($vars, $chat->id, $cm->id, $chat->course, $track->groupid, $context->id);
    }
}
