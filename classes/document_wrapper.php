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
// phpcs:disable moodle.Commenting.ValidTags.Invalid

use StdClass;
use moodle_url;
use core_text;

/**
 * Base abstract class for all document wrappers.
 */
abstract class document_wrapper implements indexable {
    /**
     * If the searchable object is a course module, the module name here.
     * @var mixed
     */
    protected static $modname;

    /**
     * Gets the course module holding an indexed document, provided it still exists and is visible to the user.
     * This covers deleted or hidden modules, availability restrictions and the module viewing capability.
     * @param int $contextid the module context id recorded in the index
     * @param string $modname the expected module type
     * @param object $user the searching user
     * @return \cm_info|null null if the user cannot access the module
     */
    protected static function get_visible_cm($contextid, $modname, $user) {
        $context = \context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context || $context->contextlevel != CONTEXT_MODULE) {
            return null;
        }

        $cmrecord = get_coursemodule_from_id($modname, $context->instanceid, 0, false, IGNORE_MISSING);
        if (!$cmrecord) {
            return null;
        }

        $cm = get_fast_modinfo($cmrecord->course, $user->id)->get_cm($cmrecord->id);
        if (!$cm->uservisible) {
            return null;
        }
        return $cm;
    }

    /**
     * constructs valid access links to information
     * @param int $instanceid the of the instance
     * @param int $contextid the context
     * @return a full featured link element as a string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public static function make_link($instanceid, $contextid = null) {
        if (!empty(static::$modname)) {
            return new moodle_url('/mod/'.static::$modname.'/view.php', ['id' => $instanceid]);
        }
        return null;
    }

    /**
     * Dummy delete function that aggregates id with itemtype.
     * this was here for a reason, but I can't remember it at the moment.
     * @param object $info
     * @param string $itemtype
     */
    public static function delete($info, $itemtype) {
        $object = new StdClass();
        $object->id = $info;
        $object->itemtype = $itemtype;
        return $object;
    }

    /**
     * TODO : Check is deprecated.
     * post processes the url for cleaner output.
     * @param string $title
     */
    public static function link_post_processing($title) {
        setlocale(LC_TIME, core_text::substr(current_language(), 0, 2));
        $title = preg_replace_callback('/TT_(\d+)_TT/', function ($matches) {
            return userdate($matches[1]);
        }, $title);

        $config = get_config('local_search');

        if (empty($config->utf8dir)) {
            return $title;
        }
        if ($config->utf8dir) {
            return mb_convert_encoding($title, 'UTF-8', 'auto');
        }
        return mb_convert_encoding($title, 'auto', 'UTF-8');
    }
}
