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
 * Contributor: Tatsuva Shirai 20090530
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * document handling for all resources
 * This file contains the mapping between a resource and it's indexable counterpart,
 *
 * Functions for iterating and retrieving the necessary records are now also included
 * in this file, rather than mod/resource/lib.php
 * @copyright 2026 Valery Fremaux
 */

namespace local_search\document;

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

use local_search\document_wrapper;
use context_course;
use context_module;
use moodle_url;

/**
 * Document wrapper for core resource.
 */
class resource_document_wrapper extends document_wrapper {
    /**
     * constructs valid access links to information
     * @param resourceId the of the resource
     * @return a full featured link element as a string
     */
    public static function make_link($instanceid, $contextid = null) {
        return new moodle_url('/mod/resource/view.php', ['id' => $instanceid]);
    }

    /**
     * Gets the records to index, one at a time.
     * @return \moodle_recordset
     */
    public static function get_iterator() {
        global $DB;

        return $DB->get_recordset('resource');
    }

    /**
     * Gets the search documents of one resource instance.
     * @param object $resource a resource record
     * @return array of searchable documents
     */
    public static function get_content_for_index(&$resource) {
        $document = self::build_document($resource);
        return $document ? [$document] : [];
    }

    /**
     * Returns the search document of a resource.
     * @param int $id the resource instance id
     * @param string $itemtype
     * @return resource_document|null
     */
    public static function single_document($id, $itemtype) {
        global $DB;

        $resource = $DB->get_record('resource', ['id' => $id]);
        return $resource ? self::build_document($resource) : null;
    }

    /**
     * Returns the table definitions used for the differential update of the index.
     * @return array
     */
    public static function db_names() {
        return [['id', 'resource', 'timemodified', 'timemodified', 'file']];
    }

    /**
     * this function handles the access policy to contents indexed as searchable documents. If this
     * function does not exist, the search engine assumes access is allowed.
     * @param path the access path to the module script code
     * @param itemtype the information subclassing (usefull for complex modules, defaults to 'standard')
     * @param this_id the item id within the information class denoted by itemtype. In resources, this id
     * points to the resource record and not to the module that shows it.
     * @param user the user record denoting the user who searches
     * @param group_id the current group used by the user when searching
     * @return true if access is allowed, false elsewhere
     */
    public static function check_text_access($path, $itemtype, $thisid, $user, $groupid, $contextid) {
        return self::get_visible_cm($contextid, 'resource', $user) !== null;
    }

    /**
     * Builds the document of a resource, with the text of its main file if file indexing is possible.
     * @param object $resource a resource record
     * @return resource_document|null null if the course module does not exist
     */
    protected static function build_document($resource) {
        $cm = get_coursemodule_from_instance('resource', $resource->id, $resource->course, false, IGNORE_MISSING);
        if (!$cm) {
            return null;
        }
        $context = context_module::instance($cm->id);

        $object = clone($resource);
        // The document is identified by the instance, the link uses the course module.
        $object->trueid = $resource->id;
        $object->id = $cm->id;
        $object->alltext = '';

        $config = get_config('local_search');
        if (!empty($config->enable_file_indexing)) {
            $fs = get_file_storage();
            $files = $fs->get_area_files($context->id, 'mod_resource', 'content', 0, 'sortorder DESC, id ASC', false);
            if ($files) {
                $file = reset($files);
                $void = [];
                $physical = clone($object);
                $document = search_get_physical_file(
                    $void,
                    $file,
                    $physical,
                    $context->id,
                    '\\local_search\\document\\resource_document',
                    true
                );
                if ($document) {
                    return $document;
                }
                mtrace("No text extracted from the file of \"{$resource->name}\" : indexed as record.");
            }
        }

        $vars = get_object_vars($object);
        return new resource_document($vars, $context->id);
    }
}
