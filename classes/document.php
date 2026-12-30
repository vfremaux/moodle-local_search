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
 * Contributor: Tatsuva Shirai on UTF-8 multibyte fixing
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * Base search document from which other module/block types can
 * extend.
 * @copyright 2026 Valery Fremaux
 */

namespace local_search;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

use Zend_Search_Lucene_Document;
use Zend_Search_Lucene_field;

/**
 * Document class.
 */
abstract class document extends Zend_Search_Lucene_Document {
    /**
     * Constructor.
     * @param document $doc specialized document object
     * @param object $data
     * @param object $courseid
     * @param object $groupid
     * @param object $userid
     * @param object $path
     * @param object $additionalkeyset
     */
    public function __construct($doc, $data, $courseid, $groupid, $userid, $path, $additionalkeyset = null) {
        $encoding = 'UTF-8';

        // Document identification and indexing.
        $this->addField(Zend_Search_Lucene_Field::Keyword('docid', $doc->docid, $encoding));
        // Document type : the name of the Moodle element that manages it.
        $this->addField(Zend_Search_Lucene_Field::Keyword('doctype', $doc->documenttype, $encoding));
        // Allows subclassing information from complex modules.
        $this->addField(Zend_Search_Lucene_Field::Keyword('itemtype', $doc->itemtype, $encoding));
        // Caches the course context.
        $this->addField(Zend_Search_Lucene_Field::Keyword('course_id', $courseid, $encoding));
        // Caches the originator's group.
        $this->addField(Zend_Search_Lucene_Field::Keyword('group_id', $groupid, $encoding));
        // Caches the originator if any.
        $this->addField(Zend_Search_Lucene_Field::Keyword('user_id', $userid, $encoding));
        /*
         * caches the context of this information. i-e, the context in which this information
         * is being produced/attached. Speeds up the "check for access" process as context in
         * which the information resides (a course, a module, a block, the site) is stable.
         */
        $this->addField(Zend_Search_Lucene_Field::UnIndexed('context_id', $doc->contextid, $encoding));

        // Data for document.
        $this->addField(Zend_Search_Lucene_Field::Text('title', $this->filter_extended_chars($doc->title), $encoding));
        $this->addField(Zend_Search_Lucene_Field::Text('author', $this->filter_extended_chars($doc->author), $encoding));
        $this->addField(Zend_Search_Lucene_Field::UnStored('contents', $this->filter_extended_chars($doc->contents), $encoding));
        $this->addField(Zend_Search_Lucene_Field::UnIndexed('url', $doc->url, $encoding));
        $this->addField(Zend_Search_Lucene_Field::UnIndexed('date', $doc->date, $encoding));

        // Additional data added on a per-module basis.
        $this->addField(Zend_Search_Lucene_Field::Binary('data', serialize($data)));

        /*
         * adding a path allows the document to know where to find specific library calls
         * for checking access to a module or block content. The Lucene records should only
         * be responsible to bring back to that call sufficient and consistent information
         * in order to perform the check.
         */
        $this->addField(Zend_Search_Lucene_Field::UnIndexed('path', $path, $encoding));
        /*
         * adding a capability set required for viewing. -1 if no capability required.
         * the capability required for viewing is depending on the local situation
         * of the document. each module should provide this information when pushing
         * out search document structure. Although capability model should be kept flat
         * there is no exclusion some module or block developpers use logical combinations
         * of multiple capabilities in their code. This possibility should be left open here.
         * $this->addField(Zend_Search_Lucene_Field::UnIndexed('capabilities', $caps));
         */

        /*
         * Additional key set allows a module to ask for extensible criteria based search
         * depending on the module internal needs.
         */
        if (!empty($additionalkeyset)) {
            foreach ($additionalkeyset as $keyname => $keyvalue) {
                $this->addField(Zend_Search_Lucene_Field::Keyword($keyname, $this->filter_extended_chars($keyvalue), $encoding));
            }
        }
    }

    /**
     * Adds a field to the document. Field values are always stored as strings : integer or null values
     * corrupt the Lucene term dictionary on PHP 7.4 and above.
     * @param \Zend_Search_Lucene_Field $field
     */
    public function addField(\Zend_Search_Lucene_Field $field) { // phpcs:ignore moodle.NamingConventions
        if (!$field->isBinary) {
            $field->value = (string)$field->value;
        }
        parent::addField($field);
    }

    /**
     * Gets the full name of a document author. Names are cached as indexing often asks the same ones.
     * @param int $userid
     * @return string the full name, empty if the user is unknown
     */
    protected static function get_author_name($userid) {
        global $DB;

        static $names = [];

        if (empty($userid)) {
            return '';
        }
        if (!isset($names[$userid])) {
            // A bounded cache to keep memory use under control on large sites.
            if (count($names) > 5000) {
                $names = [];
            }
            $user = $DB->get_record('user', ['id' => $userid]);
            $names[$userid] = $user ? fullname($user) : '';
        }
        return $names[$userid];
    }

    /**
     * Filtaerig damageable chars
     * @param string $text
     * @return filtered string.
     */
    protected function filter_extended_chars($text) {
        return local_search_filter_extended_chars((string)$text);
    }
}

