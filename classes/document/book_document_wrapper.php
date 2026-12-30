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

use moodle_url;
use local_search\document_wrapper;
use context_module;

/**
 * Document Wrapper.
 */
class book_document_wrapper extends document_wrapper {
    /**
     * Constructs a link to a book chapter.
     * @param int $instanceid the book id
     * @param int $contextid
     * @return moodle_url
     */
    public static function make_link($instanceid, $contextid = null) {
        $extravars = func_get_args();
        array_shift($extravars);
        $chapterid = array_shift($extravars);

        return new moodle_url('/mod/book/view.php', ['b' => $instanceid, 'chapterid' => $chapterid]);
    }

    /**
     * part of search engine API
     *
     */
    public static function get_iterator() {
        global $DB;

        $books = $DB->get_records('book');
        return $books;
    }

    /**
     * Gets the documents of all chapters of a book.
     * @param object $instance a book record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$instance) {
        global $DB;

        $cm = get_coursemodule_from_instance('book', $instance->id, $instance->course, false, IGNORE_MISSING);
        if (!$cm) {
            return [];
        }
        $context = context_module::instance($cm->id);

        $documents = [];
        foreach ($DB->get_records('book_chapters', ['bookid' => $instance->id]) as $chapter) {
            $vars = get_object_vars($chapter);
            $documents[] = new book_page_document($vars, $instance->course, $context->id);
        }
        return $documents;
    }

    /**
     * Returns the document of a book chapter.
     * @param int $id the chapter id
     * @param string $itemtype
     * @return book_page_document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        if (!$chapter = $DB->get_record('book_chapters', ['id' => $id])) {
            return null;
        }
        $cm = get_coursemodule_from_instance('book', $chapter->bookid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $vars = get_object_vars($chapter);
        return new book_page_document($vars, $cm->course, context_module::instance($cm->id)->id);
    }

    /**
     * returns the var names needed to build a sql query for addition/deletions
     * [primary id], [table name], [time created field name], [time modified field name].
     *
     */
    public static function db_names() {
        return [
            ['id', 'book_chapters', 'timecreated', 'timemodified', 'standard'],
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
        global $DB;

        if (!$cm = self::get_visible_cm($contextid, 'book', $user)) {
            return false;
        }

        // The chapter must still exist and belong to this book.
        $chapter = $DB->get_record('book_chapters', ['id' => $thisid, 'bookid' => $cm->instance]);
        if (!$chapter) {
            return false;
        }

        return !$chapter->hidden || has_capability('mod/book:viewhiddenchapters', $cm->context, $user->id);
    }
}
