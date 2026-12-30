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
 * Physical txt of the local_search plugin.
 *
 * Physical txt of the local_search plugin.
 *
 * Global Search Engine for Moodle
 *
 * @package local_search
 * @subpackage document_wrappers
 * @author Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * this is a format handler for getting text out of a proprietary binary format
 * so it can be indexed by Lucene search engine
 * @copyright 2026 Valery Fremaux
 */

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

/**
 * @return some raw text for indexation
 * @param string $physicalfilepath
 */
function get_text_for_indexing_txt($physicalfilepath) {

    $config = get_config('local_search');

    // Just try to get text empirically from ppt binary flow.
    $text = implode('', file($physicalfilepath));

    if (!empty($config->limit_index_body)) {
        $text = shorten_text($text, $config->limit_index_body);
    }
    return $text;
}
