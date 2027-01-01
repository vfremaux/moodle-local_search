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
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * special (EXTRA) document handling for user related data
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use context_course;
use context_module;
use context_system;
use context_user;
use local_search\document_wrapper;
use moodle_exception;
use moodle_url;
use StdClass;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/blog/lib.php');
require_once($CFG->dirroot.'/user/lib.php');

/**
 * User document wrapper class.
 */
class user_document_wrapper extends document_wrapper {
    /**
     * Constructs a link to a user related information.
     * @param int $instanceid the user or blog post id
     * @param string $contextid actually the item type
     * @return moodle_url|null
     */
    public static function make_link($instanceid, $contextid = null) {

        // Get an additional subentity id dynamically.
        $extravars = func_get_args();
        array_shift($extravars);
        $itemtype = array_shift($extravars);

        if ($itemtype == 'user') {
            return new moodle_url('/user/view.php', ['id' => $instanceid]);
        }
        if ($itemtype == 'post' || $itemtype == 'attachment') {
            return new moodle_url('/blog/index.php', ['entryid' => $instanceid]);
        }
        return null;
    }

    /**
     * Gets the users to index, one at a time.
     * @return \moodle_recordset
     */
    public static function get_iterator() {
        global $DB;

        return $DB->get_recordset('user', ['deleted' => 0]);
    }

    /**
     * Gets the documents of a user : profile, blog posts and their attachments.
     * @param object $user a user record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$user) {
        global $DB;

        $userhash = get_object_vars($user);
        $documents = [new user_document($userhash, $user->id, null)];

        foreach ($DB->get_records('post', ['userid' => $user->id, 'module' => 'blog'], 'created') as $post) {
            $documents[] = self::build_post($post);
            if ($attachment = self::get_attachment_document($post)) {
                $documents[] = $attachment;
            }
        }
        return $documents;
    }

    /**
     * Returns a single user related document.
     * @param int $id the user or blog post id
     * @param string $itemtype 'user', 'post' or 'attachment'
     * @return \local_search\document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        if ($itemtype == 'user') {
            if (!$user = $DB->get_record('user', ['id' => $id, 'deleted' => 0])) {
                return null;
            }
            $userhash = get_object_vars($user);
            return new user_document($userhash, $user->id, null);
        }

        if (!$post = $DB->get_record('post', ['id' => $id, 'module' => 'blog'])) {
            return null;
        }
        if ($itemtype == 'attachment') {
            return self::get_attachment_document($post);
        }
        return self::build_post($post);
    }

    /**
     * Returns the table definitions used for the differential update of the index.
     * [primary id], [table name], [time created field name], [time modified field name], [itemtype], [restriction]
     * Attachments are indirect records, linked to their post.
     * @return array
     */
    public static function db_names() {
        $config = get_config('local_search');

        $attachmentwhere = "module = 'blog' AND attachment IS NOT NULL AND attachment <> ''";
        if (empty($config->enable_file_indexing)) {
            $attachmentwhere = '1 = 0';
        }

        return [
            ['id', 'user', 'timecreated', 'timemodified', 'user', 'deleted = 0'],
            ['id', 'post', 'created', 'lastmodified', 'post', "module = 'blog'"],
            ['id', 'post', 'created', 'lastmodified', 'attachment', $attachmentwhere],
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

        include_once("{$CFG->dirroot}/{$path}/lib.php");
        $config = get_config('local_search');

        if ($itemtype == 'user') {
            // Get the user.
            $userrecord = $DB->get_record('user', ['id' => $thisid]);

            // The index may be out of date : deleted users are never shown.
            if (!$userrecord || $userrecord->deleted) {
                return false;
            }

            // Respects the standard profile visibility rules (shared courses, forced login for profiles, etc.).
            if (!user_can_view_profile($userrecord)) {
                return false;
            }

            // We cannot see nothing from unconfirmed users.
            if (
                !$userrecord->confirmed &&
                    !has_capability('moodle/site:config', context_system::instance())
            ) {
                if (!empty($config->access_debug)) {
                    echo "search reject : unconfirmed user ";
                }
                return false;
            }
        } else if ($itemtype == 'post' || $itemtype == 'attachment') {
            // Get the post.
            if (!$post = $DB->get_record('post', ['id' => $thisid])) {
                return false;
            }
            $userrecord = $DB->get_record('user', ['id' => $post->userid]);
            if (!$userrecord || $userrecord->deleted) {
                return false;
            }

            // Own entries are always visible. Others need the site capability, then the blog visibility rules.
            require_once($CFG->dirroot.'/blog/lib.php');
            if (
                $post->userid != $user->id
                    && !has_capability('moodle/blog:view', context_system::instance(), $user->id)
            ) {
                return false;
            }
            return blog_user_can_view_user_entry($post->userid, $post);
        }
        $context = $DB->get_record('context', ['id' => $contextid]);

        return true;
    }

    /**
     * Builds the document of a blog post.
     * @param object $post a post record
     * @return user_post_document
     */
    protected static function build_post($post) {
        $object = clone($post);
        $object->description = implode(' ', [$post->subject, $post->summary, $post->content]);
        $vars = get_object_vars($object);
        return new user_post_document($vars, $post->userid, null);
    }

    /**
     * Builds the document of a blog post attachment, if file indexing is enabled and the file can be converted to text.
     * @param object $post a post record
     * @return \local_search\document|null
     */
    protected static function get_attachment_document($post) {
        $config = get_config('local_search');
        if (empty($config->enable_file_indexing) || empty($post->attachment)) {
            return null;
        }

        $context = context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'blog', 'attachment', $post->id, 'filename', false);
        if (!$files) {
            return null;
        }
        $file = reset($files);

        $object = clone($post);
        $void = [];
        $document = search_get_physical_file(
            $void,
            $file,
            $object,
            $context->id,
            '\\local_search\\document\\user_blog_attachment_document',
            true
        );
        return $document ?: null;
    }
}
