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
 * Physical swf of the local_search plugin.
 *
 * Physical swf of the local_search plugin.
 *
 * Global Search Engine for Moodle
 *
 * @package local_search
 * @subpackage document_wrappers
 * @author Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Date 2008/03/31
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License
 *
 * Note : The Adobe SWF Converters library is not GPL, although it can be of free use in some
 * situations. This file is provided for convenience, but should use having a glance at
 * {@link http://www.adobe.com/licensing/developer/}
 *
 * this is a format handler for getting text out of a proprietary binary format
 * so it can be indexed by Lucene search engine
 * @copyright 2026 Valery Fremaux
 */

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

/**
 * Get the text to index from a physical file.
 * @param string $physicalfilepath
 * @return some raw text for indexation
 */
function get_text_for_indexing_swf($physicalfilepath) {
    global $CFG;

    $config = get_config('local_search');

    // Adds moodle root switch if none was defined.
    if (!isset($config->usemoodleroot)) {
        set_config('usemoodleroot', 1, 'local_search');
        $config->usemoodleroot = 1;
    }

    $moodleroot = ($config->usemoodleroot) ? "{$CFG->dirroot}/local/search/" : '';

    // Just call pdftotext over stdout and capture the output.
    if (!empty($config->swf_to_text_cmd)) {
        $command = trim($config->swf_to_text_cmd);
        if (!file_exists("{$moodleroot}{$command}")) {
            mtrace('Error with swf to text converter command : executable not found as '.$moodleroot.$command);
        } else {
            $file = escapeshellarg($physicalfilepath);
            $textconvertercmd = "{$moodleroot}{$command} -t $file";
            $result = shell_exec($textconvertercmd);

            // Result is in html. We must strip it off.
            $result = preg_replace("/<[^>]*>/", '', $result);
            $result = preg_replace("/<!--[^>]*-->/", '', $result);
            $result = html_entity_decode($result, ENT_COMPAT, 'UTF-8');
            $result = mb_convert_encoding($result, 'UTF-8', 'auto');

            if ($result) {
                if (!empty($config->limit_index_body)) {
                    $result = shorten_text($result, $config->limit_index_body);
                }
                return $result;
            } else {
                $message = 'Error with swf to text converter command : execution failed for '.$textconvertercmd;
                $message .= '. Check for execution permission on swf converter executable.';
                mtrace($message);
                return '';
            }
        }
    } else {
        mtrace('Error with swf to text converter : command not set up. Execute once search block configuration.');
        return '';
    }
}
