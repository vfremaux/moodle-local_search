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
 *
 * Index info class
 *
 * Used to retrieve information about an index.
 * Has methods to check for valid database and data directory,
 * and the index itself.
 * @copyright 2026 Valery Fremaux
 */

defined('MOODLE_INTERNAL') || die();

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

require_once($CFG->dirroot.'/local/search/lib.php');
require_once($CFG->dirroot.'/local/search/Zend/Search/Lucene.php');

/**
 * main class for searchable information in the Lucene index
 */
class IndexInfo {

    /** @var mixed Index data directory. */
    private $path;

    /** @var mixed Size of directory (i.e. the whole index). */
    private $size;

    /** @var mixed Number of files. */
    private $filecount;

    /** @var mixed Number of docs in index. */
    private $indexcount;

    /** @var mixed Number of docs in db. */
    private $dbcount;

    /** @var mixed Array of [document types => count]. */
    private $types;

    /** @var mixed Is index completely formed? */
    private $complete;

    /** @var mixed Date index was generated. */
    private $time;

    /**
     * Constructor.
     * @param string $path
     */
    public function __construct($path = SEARCH_INDEX_PATH) {
        global $DB;

        $this->path = $path;

        // Test to see if there is a valid index on disk, at the specified path.

        $config = get_config('local_search');

        try {
            $testindex = Zend_Search_Lucene::open($this->path);
            $validindex = true;
        } catch (Exception $e) {
            $validindex = false;
        }

        // Retrieve file system info about the index if it is valid.
        if ($validindex) {
            $this->size = display_size(get_directory_size($this->path));
            $indexdir = get_directory_list($this->path, '', false, false);
            $this->filecount = count($indexdir);
            $this->indexcount = $testindex->numDocs();
        } else {
            $this->size = 0;
            $this->filecount = 0;
            $this->indexcount = 0;
        }

        // Retrieve database information if it does.

        // Total documents.
        $this->dbcount = $DB->count_records(SEARCH_DATABASE_TABLE);

        // Individual document types.
        $types = search_collect_searchables(true, false);
        sort($types);

        foreach ($types as $type) {
            $c = $DB->count_records(SEARCH_DATABASE_TABLE, ['doctype' => $type]);
            $this->types[$type] = (int)$c;
        }

        // Check if the busy flag is set.
        if (isset($config->indexer_busy) && $config->indexer_busy == '1') {
            $this->complete = false;
        } else {
            $this->complete = true;
        }

        // Get the last run date for the indexer.
        if ($this->valid() && $config->indexer_run_date) {
            $this->time = $config->indexer_run_date;
        } else {
            $this->time = 0;
        }
    }

    /**
     * returns false on error, and the error message via referenced variable $err
     * @param array $err array of errors
     */
    public function valid(&$err = null) {
        $err = [];
        $ret = true;

        if (!$this->is_valid_dir()) {
            $err['dir'] = get_string('invalidindexerror', 'local_search');
            $ret = false;
        }

        if (!$this->is_valid_db()) {
            $err['db'] = get_string('emptydatabaseerror', 'local_search');
            $ret = false;
        }

        if (!$this->complete) {
            $err['index'] = get_string('uncompleteindexingerror', 'local_search');
            $ret = false;
        }

        return $ret;
    }

    /**
     * is the index dir valid
     *
     */
    public function is_valid_dir() {
        if ($this->filecount > 0) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * is the db table valid
     *
     */
    public function is_valid_db() {
        if ($this->dbcount > 0) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * shorthand get method for the class variables
     * @param object $var
     */
    public function __get($var) {
        if (in_array($var, array_keys(get_class_vars(get_class($this))))) {
            return $this->$var;
        }
    }
}

/**
 * DB Index control class
 *
 * Used to control the search index database table
 */
class IndexDBControl {

    /**
     * add a document record to the table
     * @param document must be a Lucene SearchDocument instance
     * @uses db, CFG
     */
    public function add_document($document = null) {
        global $DB;

        if ($document == null) {
             return false;
        }

        // Object to insert into db.
        $doc = new StdClass;
        $doc->doctype   = $document->doctype;
        $doc->docid     = $document->docid;
        $doc->itemtype  = $document->itemtype;
        // Over long values must not stop the whole indexing.
        $doc->title     = core_text::substr((string)$document->title, 0, 255);
        $doc->url       = core_text::substr((string)$document->url, 0, 255);
        $doc->updated   = time();
        $doc->docdate   = max(0, (int)$document->date);
        $doc->courseid  = max(0, (int)$document->course_id);
        $doc->groupid   = (int)$document->group_id;

        if ($doc->groupid < 0) {
            $doc->groupid = 0;
        }

        // Insert summary into db.
        try {
            $id = $DB->insert_record(SEARCH_DATABASE_TABLE, $doc);
        } catch (dml_write_exception $ex) {
            $message = SEARCH_DATABASE_TABLE.' : '.$doc->doctype.' '.$doc->docid.' : '.$ex->error;
            throw new moodle_exception('generalexceptionmessage', 'error', '', $message);
        }

        return $id;
    }

    /**
     * remove a document record from the index
     * @param document must be a Lucene document instance, or at least a dbid enveloppe
     * @uses db
     */
    public function delete_document($document) {
        global $DB;

        $DB->delete_records(SEARCH_DATABASE_TABLE, ['id' => $document->dbid]);
    }
}
