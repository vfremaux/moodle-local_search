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
 * @author Michael Champanis (mchampan) [cynnical@gmail.com], Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 * @copyright 2026 Valery Fremaux
 */

defined('MOODLE_INTERNAL') || die();

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

require_once($CFG->dirroot.'/local/search/Zend/Search/Lucene.php');

define('DEFAULT_POPUP_SETTINGS', "\"menubar=0,location=0,scrollbars,resizable,width=600,height=450\"");

/**
 * a class that represents a single result record of the search engine
 */
class SearchResult {
    /** @var string Url. */
    public $url;
    /** @var string Title. */
    public $title;
    /** @var mixed Doctype. */
    public $doctype;
    /** @var mixed Author. */
    public $author;
    /** @var mixed Score. */
    public $score;
    /** @var mixed Number. */
    public $number;
    /** @var int Courseid. */
    public $courseid;
}

/**
 * Represents a single query with results
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class SearchQuery {
    /** @var mixed Index. */
    private $index;

    /** @var mixed Term. */
    private $term;

    /** @var mixed Pagenumber. */
    private $pagenumber;

    /** @var mixed Cache. */
    private $cache;

    /** @var mixed Validquery. */
    private $validquery;

    /** @var mixed Validindex. */
    private $validindex;

    /** @var array Results. */
    private $results;

    /** @var mixed Results per page. */
    private $results_per_page;

    /** @var array Total results. */
    private $total_results = 0;

    /** @var mixed Queryerror. */
    private $queryerror = '';

    /** @var array Courseaccess. */
    private $courseaccess = [];

    /**
     * constructor records query parameters
     *
     */
    public function __construct($term = '', $page = 1, $resultsperpage = 10, $cache = false) {

        $this->term       = $term;
        $this->pagenumber = max(1, (int)$page);
        $this->cache      = $cache;
        $this->validquery = true;
        $this->validindex = true;
        $this->results_per_page = $resultsperpage;

        $indexpath = SEARCH_INDEX_PATH;

        try {
            $this->index = Zend_Search_Lucene::open($indexpath);
        } catch (Exception $e) {
            $this->validindex = false;
            return;
        }

        if (empty($this->term)) {
            $this->validquery = false;
        } else {
            $this->set_query($this->term);
        }
    }

    /**
     * determines state of query object depending on query entry and
     * tries to lauch search if all is OK
     * @return void (this is only a state changing trigger).
     */
    public function set_query($term = '') {
        if (!empty($term)) {
            $this->term = $term;
        }

        if (empty($this->term)) {
            $this->validquery = false;
        } else {
            $this->validquery = true;
        }

        if ($this->validquery && $this->validindex) {
            $this->results = $this->get_results();
        } else {
            $this->results = [];
        }
    }

    /**
     * accessor to the result table.
     * @return an array of result records
     */
    public function results() {
        return $this->results;
    }

    /**
     * do the effective collection of results
     * @param boolean $all
     * @uses USER
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    private function process_results($all = false) {
        global $USER;

        $page = $this->pagenumber;
        $perpage = $this->results_per_page;

        try {
            $hits = $this->index->find($this->term);
        } catch (Zend_Search_Lucene_Exception $e) {
            // Syntax error in the user query (unbalanced parenthesis, misplaced wildcard...) or unreadable index.
            $this->validquery = false;
            $this->queryerror = $e->getMessage();
            $this->total_results = 0;
            return [];
        }

        $hitcount = count($hits);
        $this->total_results = $hitcount;

        if ($hitcount == 0) {
            return [];
        }

        $resultdocs = [];
        $searchables = search_collect_searchables(false, false);

        /*
         * Only the accessible hits are counted. Hits rejected by the access check do not consume
         * any place in the pages. We stop as soon as the requested page is filled; the hits
         * that were not checked yet are counted as potentially accessible in the total.
         */
        $visible = 0;
        $checked = 0;
        $firstvisible = ($page - 1) * $perpage;
        $lastvisible = $page * $perpage;

        foreach ($hits as $hit) {
            if ($visible >= $lastvisible) {
                break;
            }
            $checked++;

            try {
                $allowed = $this->can_display(
                    $USER,
                    $hit->docid,
                    $hit->doctype,
                    $hit->course_id,
                    $hit->group_id,
                    $hit->path,
                    $hit->itemtype,
                    $hit->context_id,
                    $searchables
                );
            } catch (Throwable $e) {
                // Stale or inconsistent index entry : never let one document break the whole result page.
                debugging('Search access check failed for document '.$hit->docid.' : '.$e->getMessage(), DEBUG_DEVELOPER);
                $allowed = false;
            }

            if (!$allowed) {
                continue;
            }

            if ($visible >= $firstvisible) {
                $resultdoc = new StdClass();
                $resultdoc->number  = $visible;
                $resultdoc->url     = $hit->url;
                $resultdoc->title   = $hit->title;
                $resultdoc->score   = $hit->score;
                $resultdoc->doctype = $hit->doctype;
                $resultdoc->author  = $hit->author;
                $resultdoc->courseid = $hit->course_id;
                $resultdoc->userid  = $hit->user_id;
                $resultdocs[] = $resultdoc;
            }
            $visible++;
        }

        // Accessible hits found + hits not checked yet.
        $this->total_results = $visible + ($hitcount - $checked);

        return $resultdocs;
    }

    /**
     * Gets the error message of the last query, if the query could not be run.
     * @return string
     */
    public function get_error() {
        return $this->queryerror;
    }

    /**
     * get results of a search query.
     * Results are permission filtered per user and per page, so they must never be shared through a cache keyed
     * on the query term only (the former session based SearchCache has been removed for that reason).
     * @return the result documents as an array of search objects
     */
    private function get_results() {
        return $this->process_results();
    }

    /**
     * constructs the results paging links on results.
     * @return string the results paging links
     */
    public function page_numbers() {

        $pages = $this->total_pages();
        $query = $this->term;
        $page = $this->pagenumber;
        $next = get_string('next', 'local_search');
        $back = get_string('back', 'local_search');

        $ret = "<div align='center' id='search_page_links'>";

        // Back is disabled if we're on page 1.
        if ($page > 1) {
            $queryurl = new moodle_url('/local/search/query.php', ['query_string' => $query, 'page' => $page - 1]);
            $ret .= '<a href="'.$queryurl.'">&lt; '.$back.'</a>&nbsp;';
        } else {
            $ret .= "&lt; {$back}&nbsp;";
        }

        // Don't <a href> the current page.
        for ($i = 1; $i <= $pages; $i++) {
            if ($page == $i) {
                $ret .= "($i)&nbsp;";
            } else {
                $queryurl = new moodle_url('/local/search/query.php', ['query_string' => $query, 'page' => $i]);
                $ret .= '<a href="'.$queryurl.'">'.$i.'</a>&nbsp;';
            }
        }

        // Next disabled if we're on the last page.
        if ($page < $pages) {
            $queryurl = new moodle_url('/local/search/query.php', ['query_string' => $query, 'page' => $page + 1]);
            $ret .= '<a href="'.$queryurl.'">'.$next.' &gt;</a>&nbsp;';
        } else {
            $ret .= "{$next} &gt;&nbsp;";
        }

        $ret .= '</div>';

        // Shorten really long page lists, to stop table distorting width-ways.
        if (strlen($ret) > 70) {
            $start = 4;
            $end = $page - 5;
            $ret = preg_replace("/<a\D+\d+\D+>$start<\/a>.*?<a\D+\d+\D+>$end<\/a>/", '...', $ret);

            $start = $page + 5;
            $end = $pages - 3;
            $ret = preg_replace("/<a\D+\d+\D+>$start<\/a>.*?<a\D+\d+\D+>$end<\/a>/", '...', $ret);
        }

        return $ret;
    }

    /**
     * can the user see this result ?
     * @param user a reference upon the user to be checked for access
     * @param this_id the item identifier
     * @param doctype the search document type. MAtches the module or block or
     * extra search source definition
     * @param course_id the course reference of the searched result
     * @param group_id the group identity attached to the found resource
     * @param path the path that routes to the local lib.php of the searched
     * surrounding object fot that document
     * @param item_type a subclassing information for complex module data models
     * @uses CFG
     * // TODO reorder parameters more consistently
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    private function can_display(&$user, $thisid, $doctype, $courseid, $groupid, $path, $itemtype, $contextid, &$searchables) {
        global $DB;

        /*
         * course related checks
         */
        // Admins can see everything, anyway.
        if (has_capability('moodle/site:config', context_system::instance())) {
            return true;
        }

        // The context holding the information must still exist (module, course or user deleted since indexing).
        if (!empty($contextid) && !context::instance_by_id($contextid, IGNORE_MISSING)) {
            return false;
        }

        /*
         * Site level information (users, blogs...) is not attached to any course : the course checks
         * do not apply and the document wrapper is entirely responsible of the access control.
         */
        if (!empty($courseid) && $courseid != SITEID) {
            if (!isset($this->courseaccess[$courseid])) {
                // A course deleted since indexing is not accessible.
                $course = $DB->get_record('course', ['id' => $courseid]);
                // Standard course access rules : visibility, enrolment, role based viewing and guest access.
                $this->courseaccess[$courseid] = $course && can_access_course($course, null, '', true);
            }
            if (!$this->courseaccess[$courseid]) {
                return false;
            }
        }

        /*
         * final checks
         */
        // Then give back indexing data to the module for local check.
        if (!array_key_exists($doctype, $searchables)) {
            // The document type is not searchable any more (plugin uninstalled or disabled).
            return false;
        }

        $wrapperclass = search_get_wrapper_class($searchables[$doctype], false);
        if ($wrapperclass) {
            return $wrapperclass::check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid);
        }

        // No wrapper : the access cannot be verified, so it is denied.
        return false;
    }

    /**
     *
     */
    public function count() {
        return $this->total_results;
    }

    /**
     *
     */
    public function is_valid() {
        return ($this->validquery && $this->validindex);
    }

    /**
     *
     */
    public function is_valid_query() {
        return $this->validquery;
    }

    /**
     *
     */
    public function is_valid_index() {
        return $this->validindex;
    }

    /**
     *
     */
    public function total_pages() {
        return ceil($this->count() / $this->results_per_page);
    }

    /**
     *
     */
    public function get_pagenumber() {
        return $this->pagenumber;
    }

    /**
     *
     */
    public function get_results_per_page() {
        return $this->results_per_page;
    }

    /**
     *
     */
    public function __destruct() {
        unset($this->index);
    }
}
