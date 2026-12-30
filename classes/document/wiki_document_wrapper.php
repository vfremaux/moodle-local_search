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
 * document handling for wiki activity module
 * This file contains the mapping between a wiki page and it's indexable counterpart,
 * e.g. searchdocument->title = wikipage->pagename
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/wiki/lib.php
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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/mod/wiki/lib.php');
require_once($CFG->dirroot.'/mod/wiki/locallib.php');

/**
 * Wiki document wrapper class.
 */
class wiki_document_wrapper extends document_wrapper {
    /**
     * Constructs a link to a wiki page.
     * @param int $instanceid the page id
     * @param int $contextid
     * @return moodle_url
     */
    public static function make_link($instanceid, $contextid = null) {
        return new moodle_url('/mod/wiki/view.php', ['pageid' => $instanceid]);
    }

    /**
     * part of search engine API
     *
     */
    public static function get_iterator() {
        global $DB;

        $wikis = $DB->get_records('wiki');
        return $wikis;
    }

    /**
     * Gets the documents of all pages of all sub wikis of a wiki.
     * @param object $wiki a wiki record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$wiki) {
        $cm = get_coursemodule_from_instance('wiki', $wiki->id, $wiki->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        foreach (self::get_wiki_pages('s.wikiid = ?', [$wiki->id]) as $page) {
            $documents[] = self::build_document($page, $wiki->course, $context);
        }
        return $documents;
    }

    /**
     * Returns the document of a wiki page.
     * @param int $id the page id
     * @param string $itemtype
     * @return wiki_document|null
     */
    public static function single_document($id, $itemtype) {
        $pages = self::get_wiki_pages('p.id = ?', [$id]);
        if (!$page = reset($pages)) {
            return null;
        }
        $cm = get_coursemodule_from_instance('wiki', $page->wikiid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        return self::build_document($page, $cm->course, context_module::instance($cm->id));
    }

    /**
     * Returns the var names needed to build a sql query for addition/deletions
     * [primary id], [table name], [time created field name], [time modified field name]
     */
    public static function db_names() {
        return [['id', 'wiki_pages', 'timecreated', 'timemodified', 'standard']];
    }

    /**
     * This function handles the access policy to contents indexed as searchable documents. If this
     * function does not exist, the search engine assumes access is allowed.
     * When this point is reached, we already know that :
     * - user is legitimate in the surrounding context
     * - user may be guest and guest access is allowed to the module
     * - the function may perform local checks within the module information logic
     * @param path the access path to the module script code
     * @param itemtype the information subclassing (usefull for complex modules, defaults to 'standard')
     * @param this_id the item id within the information class denoted by itemtype. In wikies, this id
     * points out the indexed wiki page.
     * @param user the user record denoting the user who searches
     * @param group_id the current group used by the user when searching
     * @return true if access is allowed, false elsewhere
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        global $CFG, $DB;

        require_once($CFG->dirroot.'/mod/wiki/locallib.php');

        if (!$cm = self::get_visible_cm($contextid, 'wiki', $user)) {
            return false;
        }

        if (!$page = $DB->get_record('wiki_pages', ['id' => $thisid])) {
            return false;
        }
        $subwiki = $DB->get_record('wiki_subwikis', ['id' => $page->subwikiid, 'wikiid' => $cm->instance]);
        if (!$subwiki) {
            return false;
        }

        // Applies the wiki own rules (collaborative or individual mode, groups).
        return (bool)wiki_user_can_view($subwiki);
    }

    /**
     * Gets wiki pages with their sub wiki information.
     * @param string $where
     * @param array $params
     * @return array
     */
    protected static function get_wiki_pages($where, $params) {
        global $DB;

        $sql = "
            SELECT
                p.*,
                s.wikiid,
                s.groupid
            FROM
                {wiki_pages} p
            JOIN
                {wiki_subwikis} s
            ON
                s.id = p.subwikiid
            WHERE
                {$where}
        ";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Builds the document of a wiki page.
     * @param object $page the page, as given by get_wiki_pages()
     * @param int $courseid
     * @param \context $context the module context
     * @return wiki_document
     */
    protected static function build_document($page, $courseid, $context) {
        $vars = get_object_vars($page);
        return new wiki_document($vars, $page->wikiid, $courseid, $page->groupid, $page->userid, $context->id);
    }
}
