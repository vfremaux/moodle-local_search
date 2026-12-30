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
 * Global Search Engine for Moodle : index construction and maintenance.
 *
 * @package local_search
 * @author Valery Fremaux [valery.fremaux@gmail.com]
 * @copyright 2026 Valery Fremaux
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 */

namespace local_search;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use IndexDBControl;
use Throwable;
use Traversable;
use Zend_Search_Lucene;
use Zend_Search_Lucene_Analysis_Analyzer;
use Zend_Search_Lucene_Analysis_Analyzer_Common_Utf8Num_CaseInsensitive;
use Zend_Search_Lucene_Field;
use Zend_Search_Lucene_Index_Term;
use Zend_Search_Lucene_Search_QueryParser;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/local/search/lib.php');
require_once($CFG->dirroot.'/local/search/indexlib.php');

/**
 * Builds the whole index or maintains it incrementally. All writing operations on the index go through
 * this class, which guarantees that only one process writes in the index at a time.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class indexer {

    /** Number of added documents between two commits. */
    const COMMIT_EVERY = 2000;

    /** Number of documents Lucene keeps in memory before writing a segment. */
    const BUFFERED_DOCS = 200;

    /** @var object The Lucene index. */
    protected $index = null;

    /** @var object The plugin configuration. */
    protected $config;

    /** @var IndexDBControl Access to the document table. */
    protected $dbcontrol;

    /** @var bool If true, the first document error stops the process. */
    protected $breakonerror;

    /** @var int Number of documents added and not yet committed. */
    protected $pending = 0;

    /** @var array Counters of the operations. */
    protected $stats = ['added' => 0, 'deleted' => 0, 'errors' => 0];

    /**
     * Constructor.
     * @param bool $breakonerror if true, the first document error stops the process.
     */
    public function __construct($breakonerror = false) {
        $this->config = get_config('local_search');
        $this->dbcontrol = new IndexDBControl();
        $this->breakonerror = $breakonerror;
    }

    /**
     * Sets up the text analysis. Indexing and querying MUST use the same analyzer. This one handles
     * UTF-8 words and keeps the digits.
     */
    public static function set_analyzer() {
        Zend_Search_Lucene_Analysis_Analyzer::setDefault(new Zend_Search_Lucene_Analysis_Analyzer_Common_Utf8Num_CaseInsensitive());
        Zend_Search_Lucene_Search_QueryParser::setDefaultEncoding('utf-8');
    }

    /**
     * Opens the index. The returned proxy object keeps the index open as long as it is used : a directly
     * instanciated Zend_Search_Lucene closes itself as soon as a first set of results is released.
     * @param bool $create if true, a new empty index is created.
     * @return \Zend_Search_Lucene_Proxy
     * @throws \Zend_Search_Lucene_Exception if the index does not exist or cannot be opened.
     */
    public static function open_index($create = false) {
        global $CFG;

        require_once($CFG->dirroot.'/local/search/Zend/Search/Lucene.php');

        self::set_analyzer();
        return $create ? Zend_Search_Lucene::create(SEARCH_INDEX_PATH) : Zend_Search_Lucene::open(SEARCH_INDEX_PATH);
    }

    /**
     * Rebuilds the index from scratch, either completely or for one document type only.
     * @param string $doctype restricts to one document type.
     * @return bool false if the indexing could not be run.
     */
    public function rebuild($doctype = null) {
        global $DB;

        if (!$lock = $this->prepare()) {
            return false;
        }

        try {
            set_config('indexer_busy', '1', 'local_search');

            if (empty($doctype)) {
                make_writable_directory(SEARCH_INDEX_PATH);
                $this->index = self::open_index(true);
                $DB->delete_records(SEARCH_DATABASE_TABLE);
            } else {
                $this->index = self::open_index();
                $ids = $DB->get_fieldset_select(SEARCH_DATABASE_TABLE, 'id', 'doctype = ?', [$doctype]);
                $this->delete_documents($ids);
                $this->index->commit();
            }
            $this->index->setMaxBufferedDocs(self::BUFFERED_DOCS);

            foreach ($this->get_wrappers($doctype) as $name => $wrapperclass) {
                $this->index_all($name, $wrapperclass);
            }

            $this->finish(true);

            $now = time();
            set_config('indexer_busy', '0', 'local_search');
            if (empty($doctype)) {
                foreach (['indexer_run_date', 'run_date', 'update_date', 'cleanup_date'] as $key) {
                    set_config($key, $now, 'local_search');
                }
            }
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * Incrementally updates the index : removes obsolete documents, rebuilds the modified ones and
     * adds the new ones.
     * @param string $doctype restricts to one document type.
     * @return bool false if the indexing could not be run.
     */
    public function update($doctype = null) {

        if (!$lock = $this->prepare()) {
            return false;
        }

        try {
            try {
                $this->index = self::open_index();
            } catch (\Zend_Search_Lucene_Exception $e) {
                mtrace('Could not open a valid index. Maybe the first indexation was never made, or files are corrupted. '
                        .'Run a complete indexation again. '.$e->getMessage());
                return false;
            }
            $this->index->setMaxBufferedDocs(self::BUFFERED_DOCS);
            $start = time();

            foreach ($this->get_wrappers($doctype) as $name => $wrapperclass) {
                $this->update_doctype($name, $wrapperclass);
            }

            $this->finish($this->stats['added'] + $this->stats['deleted'] > 0);

            if (empty($doctype)) {
                foreach (['run_date', 'update_date', 'cleanup_date'] as $key) {
                    set_config($key, $start, 'local_search');
                }
            }
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * Checks the engine is enabled, raises the process limits and gets the writing lock.
     * @return \core\lock\lock|false
     */
    protected function prepare() {
        if (empty($this->config->enable)) {
            mtrace(get_string('globalsearchdisabled', 'local_search'));
            return false;
        }

        \core_php_time_limit::raise();
        raise_memory_limit(MEMORY_HUGE);

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_search');
        if (!$lock = $lockfactory->get_lock('index', 5)) {
            mtrace('Another indexing process is running. Giving up.');
            return false;
        }
        return $lock;
    }

    /**
     * Gets the wrapper classes of the document types to process.
     * @param string $doctype restricts to one document type.
     * @return array of wrapper class names, indexed by document type name.
     */
    protected function get_wrappers($doctype = null) {
        $wrappers = [];

        foreach (search_collect_searchables(false, true) as $searchable) {
            if (!empty($doctype) && $searchable->name != $doctype) {
                continue;
            }
            $key = 'search_in_'.$searchable->name;
            if (empty($this->config->$key)) {
                mtrace(" module $key has been administratively disabled. Skipping...");
                continue;
            }
            if ($wrapperclass = search_get_wrapper_class($searchable)) {
                $wrappers[$searchable->name] = $wrapperclass;
            }
        }
        return $wrappers;
    }

    /**
     * Indexes all the content of one document type.
     * @param string $name the document type
     * @param string $wrapperclass
     */
    protected function index_all($name, $wrapperclass) {
        mtrace("Indexing $name");
        $before = $this->stats['added'];

        try {
            $sources = $wrapperclass::get_iterator();
            if ($sources) {
                foreach ($sources as $source) {
                    try {
                        $documents = $wrapperclass::get_content_for_index($source);
                        if ($documents) {
                            foreach ($documents as $document) {
                                $this->add_document($document);
                            }
                        }
                    } catch (Throwable $e) {
                        $this->report_error("$name : ".($source->id ?? '?'), $e);
                    }
                }
                if ($sources instanceof Traversable && method_exists($sources, 'close')) {
                    $sources->close();
                }
            }
        } catch (Throwable $e) {
            $this->report_error($name, $e);
        }

        $this->commit();
        mtrace('-- '.($this->stats['added'] - $before).' documents indexed');
    }

    /**
     * Applies the differences between the source tables of a document type and the index.
     * Document types that do not describe their tables (db_names()) are only updated by a full rebuild.
     * @param string $name the document type
     * @param string $wrapperclass
     */
    protected function update_doctype($name, $wrapperclass) {
        $definitions = $wrapperclass::db_names();
        if (!$definitions) {
            return;
        }

        foreach ($definitions as $definition) {
            try {
                $this->update_definition($name, $wrapperclass, $definition);
            } catch (Throwable $e) {
                $this->report_error("$name : ".$definition[1], $e);
            }
        }
        $this->commit();
    }

    /**
     * Applies the differences for one source table definition.
     * @param string $name the document type
     * @param string $wrapperclass
     * @param array $definition [id field, table, created field, modified field, item type, restriction, joins]
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    protected function update_definition($name, $wrapperclass, array $definition) {
        global $DB;

        $idfield = $definition[0];
        $table = $definition[1];
        $modifiedfield = $definition[3];
        $itemtype = $definition[4] ?? '*';
        $where = !empty($definition[5]) ? 'WHERE ('.$definition[5].')' : '';
        $join = $definition[6] ?? '';

        // The current state of the source records.
        $sources = [];
        $sql = "SELECT {$idfield} AS id, {$modifiedfield} AS modified FROM {{$table}} {$join} {$where}";
        $records = $DB->get_recordset_sql($sql);
        foreach ($records as $record) {
            $sources[$record->id] = $record->modified;
        }
        $records->close();

        // What is in the index.
        $select = 'doctype = ?';
        $params = [$name];
        if ($itemtype != '*' && $itemtype != 'any') {
            $select .= ' AND itemtype = ?';
            $params[] = $itemtype;
        }
        $indexed = [];
        $records = $DB->get_recordset_select(SEARCH_DATABASE_TABLE, $select, $params, '', 'id, docid, itemtype, updated');
        foreach ($records as $record) {
            $indexed[$record->docid][] = $record;
        }
        $records->close();

        // Removes the documents whose source does not exist any more.
        $obsolete = [];
        foreach (array_diff_key($indexed, $sources) as $entries) {
            foreach ($entries as $entry) {
                $obsolete[] = $entry->id;
            }
        }
        $this->delete_documents($obsolete);

        // Rebuilds modified (or duplicated) documents.
        foreach (array_intersect_key($indexed, $sources) as $docid => $entries) {
            $first = reset($entries);
            if (count($entries) == 1 && $sources[$docid] <= $first->updated) {
                continue;
            }
            try {
                // If the new version cannot be built, the old one is kept.
                if ($document = $wrapperclass::single_document($docid, $first->itemtype)) {
                    $this->delete_documents(array_column($entries, 'id'));
                    $this->add_document($document);
                }
            } catch (Throwable $e) {
                $this->report_error("$name $docid", $e);
            }
        }

        // Adds the new ones.
        foreach (array_keys(array_diff_key($sources, $indexed)) as $docid) {
            try {
                if ($document = $wrapperclass::single_document($docid, $itemtype)) {
                    $this->add_document($document);
                }
            } catch (Throwable $e) {
                $this->report_error("$name $docid", $e);
            }
        }
    }

    /**
     * Adds a document both in the database table and in the index.
     * @param document $document
     */
    protected function add_document($document) {
        $dbid = $this->dbcontrol->add_document($document);

        try {
            // Synchronise db with index.
            $document->addField(Zend_Search_Lucene_Field::Keyword('dbid', $dbid));
            $this->index->addDocument($document);
        } catch (Throwable $e) {
            $this->dbcontrol->delete_document((object)['dbid' => $dbid]);
            throw $e;
        }

        $this->stats['added']++;
        if (++$this->pending >= self::COMMIT_EVERY) {
            $this->commit();
            mtrace('.. '.$this->stats['added']);
        }
    }

    /**
     * Removes documents from the index and from the database table.
     * @param array $dbids ids of the document table records
     */
    protected function delete_documents(array $dbids) {
        global $DB;

        foreach (array_chunk($dbids, 500) as $chunk) {
            foreach ($chunk as $dbid) {
                // Exact term lookup : no query parsing nor text analysis involved.
                $term = new Zend_Search_Lucene_Index_Term((string)$dbid, 'dbid');
                foreach ($this->index->termDocs($term) as $internalid) {
                    if (!$this->index->isDeleted($internalid)) {
                        $this->index->delete($internalid);
                    }
                }
            }
            $DB->delete_records_list(SEARCH_DATABASE_TABLE, 'id', $chunk);
            $this->stats['deleted'] += count($chunk);
        }
    }

    /**
     * Writes pending changes of the index.
     */
    protected function commit() {
        $this->index->commit();
        $this->pending = 0;
        set_config('index_size', $this->index->numDocs(), 'local_search');
    }

    /**
     * Final commit, optimization and report.
     * @param bool $optimize if true, merges the index segments.
     */
    protected function finish($optimize) {
        $this->commit();
        if ($optimize) {
            mtrace('Optimizing the index');
            $this->index->optimize();
        }
        set_config('index_size', $this->index->numDocs(), 'local_search');
        mtrace("Done : {$this->stats['added']} documents added, {$this->stats['deleted']} removed, "
                ."{$this->stats['errors']} errors. Index size : ".$this->index->numDocs());
    }

    /**
     * Reports a document error without stopping the process, unless asked for.
     * @param string $what the failing item
     * @param Throwable $e
     * @throws Throwable
     */
    protected function report_error($what, Throwable $e) {
        $this->stats['errors']++;
        mtrace("Indexing error on $what : ".$e->getMessage());
        if ($this->breakonerror) {
            throw $e;
        }
    }
}
