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
 * @author Valery Fremaux [valery.fremaux@gmail.com] > 1.8
 * Contributor: Tatsuva Shirai 20090530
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
// phpcs:disable moodle.Commenting.ValidTags.Invalid

/**
 * MS Word extractor
 * @param object $resource
 * @uses $CFG
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 */
function get_text_for_indexing_doc($physicalfilepath) {
    global $CFG;

    $config = get_config('local_search');

    // Adds moodle root switch if none was defined.
    if (!isset($config->usemoodleroot)) {
        set_config('usemoodleroot', 1, 'local_search');
        $config->usemoodleroot = 1;
    }

    $moodleroot = ($config->usemoodleroot) ? "{$CFG->dirroot}/local/search/lib/" : '';
    // Fix to unix path format.
    $moodleroot = str_replace('\\', '/', $moodleroot);

    // Just call antiword over stdout and capture the output.
    if (!empty($config->word_to_text_cmd)) {
        // We need to remove any line command options...
        preg_match("/^\S+/", $config->word_to_text_cmd, $matches);
        if (!file_exists("{$moodleroot}{$matches[0]}")) {
            mtrace('Error with MSWord to text converter command : executable not found at '.$moodleroot.$config->word_to_text_cmd);
        } else {

            $command = trim($config->word_to_text_cmd);
            if ($CFG->ostype == 'WINDOWS') {
                $command = str_replace('/', '\\', $command);
                $physicalfilepath = str_replace('/', '\\', $physicalfilepath);
            }
            if (is_file($physicalfilepath)) {
                $textconvertercmd = "{$moodleroot}{$command} -m UTF-8.txt $physicalfilepath";
                if ($config->word_to_text_env) {
                    putenv($config->word_to_text_env);
                }
                mtrace("Executing : $textconvertercmd");
                $result = shell_exec($textconvertercmd);
                if ($result) {
                    if (!empty($config->limit_index_body)) {
                        $result = shorten_text($result, $config->limit_index_body);
                    }
                    return mb_convert_encoding($result, 'UTF-8', 'auto');
                } else {
                    mtrace('Error with MSWord to text converter command : execution failed. ');
                    return '';
                }
            } else {
                mtrace('Physical file was missing in moodledata. Skipping.');
                return '';
            }
        }
    } else {
        mtrace('Error with MSWord to text converter command : command not set up. Execute once search block configuration.');
        return '';
    }
}
