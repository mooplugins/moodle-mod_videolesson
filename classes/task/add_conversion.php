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
 * Adhoc task to send files to aws for transcoding
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_videolesson\task;

defined('MOODLE_INTERNAL') || die();

require_once("$CFG->libdir/filelib.php");
require_once("$CFG->libdir/resourcelib.php");
require_once("$CFG->dirroot/mod/videolesson/lib.php");
require_once("$CFG->dirroot/mod/videolesson/classes/conversion.php");
require_once("$CFG->dirroot/mod/videolesson/classes/ffprobe.php");

/**
 * Add conversion task
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_conversion extends \core\task\adhoc_task {
    /**
     * Execute the task.
     */
    public function execute() {
        global $DB, $CFG;

        $conversion = new \mod_videolesson\conversion();

        $data = $this->get_custom_data();
        $fs = get_file_storage();

        $pathhash = $data->pathhash;
        $file = $fs->get_file_by_hash($pathhash);

        if (!$file) {
            mtrace('No file! exiting...');
            return;
        }

        $contenthash = $file->get_contenthash();

        $access = new \mod_videolesson\access();
        if ($access->restrict()) {
            $code = $access->is_hosted() ? $conversion::ERROR_LICENSE_INVALID : $conversion::ERROR_CONFIG_MISSING;
            $this->markfailed($conversion, $file, $code);
            mtrace('mod_videolesson: ' . $code);
            return;
        }
        mtrace('Add file to aws for conversion...');

        // Check.
        $prefix = $contenthash;

        mtrace('Checking bucket for object...');
        $awsoutput = new \mod_videolesson\aws_handler('output');
        $canupload = $awsoutput->canupload();
        if (!$canupload['can_upload']) {
            $code = $canupload['code'] ?? $conversion::ERROR_UNKNOWN;
            $this->markfailed($conversion, $file, $code);
            mtrace('mod_videolesson: ' . $code);
            return;
        }

        $result = $awsoutput->list_objects($prefix, '', '', true);

        if (!empty($result['Contents'])) {
            $uploaded = true;
            mtrace('Object found! no need to upload...');
        } else {
            $uploaded = false;
            mtrace('Object not found! need to upload...');
        }

        $conversionrecord = $DB->get_record('videolesson_conv', ['contenthash' => $file->get_contenthash()]);

        if (!$conversionrecord) {
            // Exit.
            mtrace('Conversion record not found! exiting...');
            return;
        }

        if (!$uploaded) {
            // Create conversion record.
            mtrace('Create conversion record.');
            $settings = $conversion->get_conversion_settings($conversionrecord); // Get convession settings.

            mtrace('Uploading file...');

            // Upload!
            mtrace('metadata:' . $file->get_contenthash());
            $awsinput = new \mod_videolesson\aws_handler('input');

            $put = $awsinput->put_object($contenthash, $file, ['Metadata' => $settings], true);

            if ($put['success']) {
                mtrace('File uploaded!');
                $uploaded = true;
            } else {
                $this->markfailed($conversion, $file, $conversion::ERROR_PUT_FAILED);
                $detail = $put['error_message'] ?? '';
                mtrace('mod_videolesson: ' . $conversion::ERROR_PUT_FAILED . ($detail !== '' ? ' ' . $detail : ''));
            }
        }

        if ($uploaded) {
            $conversionrecord->uploaded = $conversion::CONVERSION_FINISHED;
            $conversionrecord->status = $conversion::CONVERSION_IN_PROGRESS;
            $conversionrecord->transcoder_status = $conversion::CONVERSION_IN_PROGRESS;
            $conversion::clear_message($conversionrecord, $conversion::MESSAGE_UPLOAD);
            $DB->update_record('videolesson_conv', $conversionrecord);
            $file->delete();
        }
    }

    /**
     * Mark the conversion as failed and store an error code.
     *
     * @param \mod_videolesson\conversion $classconversion The conversion class
     * @param \stored_file $file The file object
     * @param string $code Error code for the upload failure
     * @return void
     */
    private function markfailed($classconversion, $file, string $code) {
        global $DB;
        $conversionrecord = $DB->get_record('videolesson_conv', ['contenthash' => $file->get_contenthash()]);
        if (!$conversionrecord) {
            return;
        }

        $conversionrecord->uploaded = $classconversion::CONVERSION_UPLOAD_ERROR;
        $classconversion::set_message($conversionrecord, $classconversion::MESSAGE_UPLOAD, $code);
        $DB->update_record('videolesson_conv', $conversionrecord);
    }
}
