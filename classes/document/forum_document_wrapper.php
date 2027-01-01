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
 * Contributor: Tatsuva Shirai 20090530
 * @author Michael Campanis (mchampan) [cynnical@gmail.com], Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for forum activity module
 * This file contains the mapping between a forum post and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/forum/lib.php
 *
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use context;
use context_course;
use context_module;
use context_system;
use local_search\document_wrapper;
use moodle_url;
use StdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/mod/forum/lib.php');

/**
 * Forum document wrapper class.
 */
class forum_document_wrapper extends document_wrapper {
    /**
     * constructs a valid link to a chat content
     * @param discussion_id the discussion
     * @param post_id the id of a single post
     * @return a well formed link to forum message display
     */
    public static function make_link($discussionid, $contextid = null) {
        // Get an additional subentity id dynamically.
        $extravars = func_get_args();
        array_shift($extravars);
        array_shift($extravars);

        return new moodle_url('/mod/forum/discuss.php', ['d' => $discussionid]);
    }

    /**
     * search standard API
     *
     */
    public static function get_iterator() {
        global $DB;

        $forums = $DB->get_records('forum');
        return $forums;
    }

    /**
     * Gets the search documents of all the posts of a forum, whatever their depth in the discussions.
     * Documents are generated one at a time to limit the memory use.
     * @param object $forum a forum record
     * @return \Generator of searchable documents
     */
    public static function get_content_for_index(&$forum) {
        global $DB;

        $cm = get_coursemodule_from_instance('forum', $forum->id, $forum->course, false, IGNORE_MISSING);
        if (!$cm) {
            return;
        }
        $context = context_module::instance($cm->id);

        $sql = "
            SELECT
                p.*,
                d.groupid
            FROM
                {forum_discussions} d
            JOIN
                {forum_posts} p
            ON
                p.discussion = d.id
            WHERE
                d.forum = ? AND
                p.deleted = 0
        ";
        $posts = $DB->get_recordset_sql($sql, [$forum->id]);
        foreach ($posts as $post) {
            $itemtype = empty($post->parent) ? 'head' : 'post';
            $vars = get_object_vars($post);
            yield new forum_document($vars, $forum->id, $forum->course, $itemtype, $context->id);
        }
        $posts->close();
    }

    /**
     * Returns a single forum search document based on a forum post id.
     * @param int $id the post id
     * @param string $itemtype 'head' or 'post'
     * @return forum_document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        // Both known item types are posts so get them the same way.
        $post = $DB->get_record('forum_posts', ['id' => $id, 'deleted' => 0]);
        if (!$post) {
            return null;
        }
        if (!$discussion = $DB->get_record('forum_discussions', ['id' => $post->discussion])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('forum', $discussion->forum, $discussion->course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $post->groupid = $discussion->groupid;
        $vars = get_object_vars($post);
        return new forum_document(
            $vars,
            $discussion->forum,
            $discussion->course,
            $itemtype,
            context_module::instance($cm->id)->id
        );
    }

    /**
     * Returns the table definitions used for the differential update of the index :
     * [primary id], [table name], [time created field name], [time modified field name], [itemtype], [restriction]
     * @return array
     */
    public static function db_names() {
        return [
            ['id', 'forum_posts', 'created', 'modified', 'head', 'parent = 0 AND deleted = 0'],
            ['id', 'forum_posts', 'created', 'modified', 'post', 'parent <> 0 AND deleted = 0'],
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
     * @param this_id the item id within the information class denoted by itemtype. In forums, this id
     * points out the individual post.
     * @param user the user record denoting the user who searches
     * @param group_id the current group used by the user when searching
     * @uses CFG, USER
     * @return true if access is allowed, false elsewhere
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $CFG, $DB;

        $config = get_config('local_search');

        include_once("{$CFG->dirroot}/{$path}/lib.php");

        // Get the forum post and all related stuff. Index may be out of date : any missing record means no access.
        if (!$post = $DB->get_record('forum_posts', ['id' => $thisid])) {
            return false;
        }
        if (!$discussion = $DB->get_record('forum_discussions', ['id' => $post->discussion])) {
            return false;
        }
        if (!$forum = $DB->get_record('forum', ['id' => $discussion->forum])) {
            return false;
        }
        $context = context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context || $context->contextlevel != CONTEXT_MODULE) {
            return false; // Shirai 20093005 - MDL19342 - course module might have been delete.
        }
        $cm = get_fast_modinfo($discussion->course)->get_cm($context->instanceid);
        if (empty($cm)) {
            return false;
        }

        if (!$cm->uservisible) {
            if (!empty($config->access_debug)) {
                echo "search reject : hidden forum resource ";
            }
            return false;
        }

        /*
         * Delegates to the forum own access policy, so all rules are honored : deleted posts, private replies,
         * timed discussions, separate groups, Q&A restrictions, etc.
         */
        if (!forum_user_can_see_post($forum, $discussion, $post, $user, $cm->get_course_module_record())) {
            if (!empty($config->access_debug)) {
                echo "search reject : forum post not visible to user ";
            }
            return false;
        }

        return true;
    }
}
