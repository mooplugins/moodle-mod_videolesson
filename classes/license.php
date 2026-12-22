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
 * Reusable license client.
 *
 * Copy this file into another plugin, change the namespace, and return that
 * plugin component from {@see license::get_component()}. Plugin-specific
 * behavior belongs in a subclass.
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_videolesson;

defined('MOODLE_INTERNAL') || die();
require_once("$CFG->libdir/filelib.php");

/**
 * Reusable license client.
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license {
    /** @var string $api_site_url The API site URL. */
    const APISITEURL = 'https://mooplugins.com/';
    /** @var string $result_error The result error. */
    const RESULT_ERROR = 'error';
    /** @var string $result_success The result success. */
    const RESULT_SUCCESS = 'success';

    /** @var string|false $key The license key. */
    private $key;

    /**
     * Constructor. Initializes the license key from configuration.
     */
    public function __construct() {
        $this->key = get_config($this->get_component(), 'license_key');
    }

    /**
     * Plugin component that owns this license configuration.
     *
     * Change this when copying the class into another plugin.
     *
     * @return string
     */
    protected function get_component(): string {
        return 'mod_videolesson';
    }

    /**
     * Installed plugin version sent when creating a free license.
     *
     * @return string
     */
    protected function get_plugin_version(): string {
        return '';
    }

    /**
     * User-facing fallback when the license server does not return a message.
     *
     * @param string $key Language string identifier.
     * @param string $fallback Plain message used when the string is not overridden.
     * @return string
     */
    protected function license_message(string $key, string $fallback): string {
        return $fallback;
    }

    /**
     * Persist plugin-specific fields after the license key and details are saved.
     *
     * @param array $data License data that was saved.
     * @return void
     */
    protected function after_save(array $data): void {
    }

    /**
     * Clear plugin-specific configuration after the license key is removed.
     *
     * @return void
     */
    protected function after_deactivate(): void {
    }

    /**
     * Activates the current license.
     *
     * @param string $licensekey The license key to activate.
     * @return array
     */
    public function activate(string $licensekey): array {
        $ready = $this->ensure_license_key($licensekey);
        if (($ready['result'] ?? '') !== self::RESULT_SUCCESS && empty($ready['success'])) {
            return $ready;
        }
        $response = $this->call_license_api('activate', $ready['license_key']);
        if ($response['result'] == self::RESULT_SUCCESS) {
            $this->save($response);
        }

        return $response;
    }

    /**
     * Deactivates the current license by clearing the key and related configurations.
     *
     * @return array
     */
    public function deactivate(): array {
        $ready = $this->ensure_license_key((string) $this->key);
        if (($ready['result'] ?? '') !== self::RESULT_SUCCESS && empty($ready['success'])) {
            return $ready;
        }
        $response = $this->call_license_api('deactivate', $ready['license_key']);

        if ($response['result'] == self::RESULT_SUCCESS) {
            $this->key = '';
            $component = $this->get_component();
            unset_config('license_key', $component);
            unset_config('license_details', $component);
            $this->after_deactivate();
        }

        return $response;
    }

    /**
     * Checks if a license key exists.
     *
     * @return bool True if a license key exists, false otherwise.
     */
    public function has_license(): bool {
        return !empty($this->key);
    }

    /**
     * Checks if a license key exists.
     *
     * @return bool True if a license key exists, false otherwise.
     */
    public function has_valid_license(): bool {
        return !empty($this->key) && $this->is_valid();
    }

    /**
     * Checks if a license is expired.
     *
     * @return bool True if a license key exists, false otherwise.
     */
    public function has_expired_license(): bool {
        return $this->has_license() && !$this->is_valid();
    }

    /**
     * Validates the license key.
     * This is just local validation, license will be validated on the api during any request
     * @return bool True if the license is valid, false otherwise.
     */
    public function is_valid(): bool {

        $details = get_config($this->get_component(), 'license_details');
        $details = json_decode($details);
        $currentdate = time();

        if (isset($details->date_expiry) && strtotime($details->date_expiry) > $currentdate) {
            return true;
        }

        return false;
    }

    /**
     * Retrieves the current license key from configuration.
     *
     * @return string|null The license key, or null if not set.
     */
    public function get_key(): ?string {
        return $this->key;
    }

    /**
     * Retrieves the license details.
     *
     * @return array|bool The license details or false if no license exists.
     */
    public function get_license_details() {
        if (!$this->has_license()) {
            return false;
        }

        $details = get_config($this->get_component(), 'license_details');

        if (empty($details)) {
            return false;
        }

        $details = json_decode($details, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            debugging('Failed to decode license details: ' . json_last_error_msg(), DEBUG_DEVELOPER);
            return false;
        }

        $currentdate = time();
        if (strtotime($details['date_expiry']) < $currentdate) {
            $details['expired'] = true;
        } else {
            $details['expired'] = false;
        }

        if ($details['status'] != 'active') {
            $details['notactive'] = true;
        }

        return $details;
    }

    /**
     * Validates the given license key by contacting the license server.
     *
     * @param string $licensekey The license key to validate.
     * @return array The response from the license server.
     */
    public function validate(string $licensekey): array {
        $ready = $this->ensure_license_key($licensekey);
        if (($ready['result'] ?? '') !== self::RESULT_SUCCESS && empty($ready['success'])) {
            return $ready;
        }
        return $this->call_license_api('check', $ready['license_key']);
    }

    /**
     * Saves the license key and details to the Moodle configuration.
     *
     * @param array $data The license data to save.
     * @return bool True if saved successfully, false otherwise.
     */
    public function save(array $data): bool {
        if ($data['result'] === 'success') {
            $this->key = $data['license_key'];
            $component = $this->get_component();
            set_config('license_details', json_encode($data), $component);
            set_config('license_key', $data['license_key'], $component);
            $this->after_save($data);
            return true;
        }

        return false;
    }

    /**
     * Retrieves the license details from the api and saves it.
     * Basically updating the data.
     * @return void
     */
    public function license_check() {
        $licensekey = get_config($this->get_component(), 'license_key');
        if (!$licensekey) {
            return;
        }

        if ($licensedata = $this->validate($licensekey)) {
            $this->save($licensedata);
        }
    }

    /**
     * A current key is already on the license API. An older key is imported once, and the new key is saved.
     *
     * @param string $licensekey
     * @return array
     */
    private function ensure_license_key(string $licensekey): array {
        if ($licensekey === '') {
            return ['result' => self::RESULT_ERROR, 'message' => 'invalid license'];
        }
        if ($this->is_current_key($licensekey)) {
            return ['result' => self::RESULT_SUCCESS, 'license_key' => $licensekey];
        }
        $imported = $this->import_legacy($licensekey);
        if (
            !empty($imported['success'])
            && !empty($imported['license_key'])
            && ($imported['result'] ?? '') === self::RESULT_SUCCESS
        ) {
            $this->save($imported);
            $this->key = $imported['license_key'];
            return $imported;
        }
        if (!isset($imported['result'])) {
            $imported['result'] = self::RESULT_ERROR;
        }
        return $imported;
    }

    /**
     * Whether the key is already in the current license format.
     *
     * @param string $licensekey
     * @return bool
     */
    private function is_current_key(string $licensekey): bool {
        return (bool) preg_match('/^MPL-[A-Za-z0-9]+-[a-f0-9]{32}-[a-f0-9]{48}$/', $licensekey);
    }

    /**
     * Import a legacy license key and return the current key.
     *
     * @param string $licensekey Old key saved on this site.
     * @return array
     */
    private function import_legacy(string $licensekey): array {
        global $CFG;
        $result = $this->execute_curl_request(
            self::APISITEURL . '/wp-json/mplm/v1/licenses/import',
            'POST',
            [
                'license_key' => $licensekey,
                'domain' => $CFG->wwwroot,
                'plugin' => $this->get_component(),
            ]
        );
        return $this->decode_api_response($result, 'Could not import the license.');
    }

    /**
     * Call the license server.
     *
     * @param string $action activate, deactivate, or check.
     * @param string $licensekey Current license key.
     * @return array
     */
    private function call_license_api(string $action, string $licensekey): array {
        global $CFG;
        if (!preg_match('/^MPL-[A-Za-z0-9]+-([a-f0-9]{32})-[a-f0-9]{48}$/', $licensekey, $match)) {
            return ['result' => self::RESULT_ERROR, 'message' => 'invalid license'];
        }
        $site = rtrim(strtolower($CFG->wwwroot), '/');
        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $component = $this->get_component();
        $canonical = implode('|', [$match[1], $component, $site, (string) $timestamp, $nonce, $action]);
        $payload = [
            'license_id' => $match[1],
            'product' => $component,
            'site_url' => $site,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => hash_hmac('sha256', $canonical, $licensekey),
        ];
        $result = $this->execute_curl_request(
            self::APISITEURL . '/wp-json/mplm/v1/licenses/' . $action,
            'POST',
            json_encode($payload),
            ['Content-Type: application/json']
        );
        return $this->decode_api_response($result, 'Could not reach the license server.');
    }

    /**
     * Decode a license API response.
     *
     * @param array $result
     * @param string $fallback
     * @return array
     */
    private function decode_api_response(array $result, string $fallback): array {
        if (!$result['success']) {
            return ['result' => self::RESULT_ERROR, 'message' => $result['error'] ?: $fallback];
        }
        $data = json_decode($result['response'], true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return ['result' => self::RESULT_ERROR, 'message' => $fallback];
        }
        return $data;
    }

    /**
     * Executes a cURL request with common settings.
     *
     * @param string $url The URL to request
     * @param string $method HTTP method ('GET' or 'POST')
     * @param array|string $postdata Optional POST data. A string is sent as the raw body.
     * @param array $headers Optional HTTP headers
     * @param int $timeout Connection timeout in seconds (default 30)
     * @return array ['success' => bool, 'response' => string|false, 'error' => string|null]
     */
    protected function execute_curl_request(
        string $url,
        string $method = 'GET',
        array|string $postdata = [],
        array $headers = [],
        int $timeout = 30
    ): array {
        $curl = new \curl();
        $curl->setopt([
            'connecttimeout' => $timeout,
            'timeout' => $timeout,
        ]);

        // SSL verification settings.
        $disablessl = get_config($this->get_component(), 'disable_ssl_verification');
        $disablessl = true;
        if ($disablessl) {
            debugging('SSL verification disabled via config - NOT RECOMMENDED FOR PRODUCTION', DEBUG_DEVELOPER);
            $curl->setopt([
                'ssl_verifypeer' => false,
                'ssl_verifyhost' => 0,
            ]);
        } else {
            $curl->setopt([
                'ssl_verifypeer' => true,
                'ssl_verifyhost' => 2,
            ]);
        }

        if (!empty($headers)) {
            foreach ($headers as $header) {
                $curl->setHeader($header);
            }
        }

        if ($method === 'POST') {
            $response = $curl->post($url, $postdata);
        } else {
            $response = $curl->get($url);
        }

        $success = ($curl->get_errno() === 0);
        $error = $success ? null : ($curl->error ?: 'cURL error');

        return [
            'success' => $success,
            'response' => $response,
            'error' => $error,
        ];
    }

    /**
     * Generates a free license key and registers the user to mooplugins.com
     * Gets admin details and plugin version automatically
     *
     * @return array Response array with result, message, and license_key
     */
    public function generate_free_license(): array {
        global $CFG, $USER;

        // Get admin details.
        $adminemail = $USER->email;
        $adminname = fullname($USER);

        $pluginversion = $this->get_plugin_version();

        // Step 1: Request token.
        $tokenresult = $this->request_token();
        if ($tokenresult['result'] !== self::RESULT_SUCCESS || empty($tokenresult['token'])) {
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'tokenerror',
                'message' => $tokenresult['message'] ?? $this->license_message(
                    'setup:step1:error:token',
                    'Failed to generate token'
                ),
            ];
        }

        $token = $tokenresult['token'];

        // Step 2: Create license using the token.
        $postdata = [
            'email' => $adminemail,
            'name' => $adminname,
            'plugin' => $this->get_component(),
            'version' => $pluginversion,
            'domain' => $CFG->wwwroot,
        ];

        $headers = ['X-Token: ' . $token];

        $result = $this->execute_curl_request(
            self::APISITEURL . '/wp-json/mplm/v1/licenses/free',
            'POST',
            $postdata,
            $headers
        );

        if (!$result['success']) {
            debugging('cURL error creating license: ' . $result['error'], DEBUG_DEVELOPER);
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'curlerror',
                'message' => $this->license_message(
                    'setup:step1:error:network',
                    'Error occurred while fetching data. Please try again later.'
                ),
            ];
        }

        $data = json_decode($result['response'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            debugging('Invalid JSON response: ' . json_last_error_msg(), DEBUG_DEVELOPER);
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'jsonerror',
                'message' => $this->license_message(
                    'setup:step1:error:invalidresponse',
                    'Error occurred while processing data. Please try again later.'
                ),
            ];
        }

        // Check if the API returned success.
        if (isset($data['success']) && $data['success'] === true && !empty($data['license_key'])) {
            $licensekey = $data['license_key'];
            $type = 'hosted'; // Free tier uses 'hosted' type.
            $dateexpiry = $data['date_expiry'] ?? '';

            // Save as hosting license (license_key), not registration license.
            $licensedata = [
                'result' => 'success',
                'license_key' => $licensekey,
                'status' => 'active',
                'type' => $type,
                'date_expiry' => $dateexpiry,
                'apiurl' => $data['apiurl'] ?? '',
                'cloudfrontdomain' => $data['cloudfrontdomain'] ?? '',
                'bucket_key' => $data['bucket_key'] ?? '',
            ];

            // Save as hosting license.
            $this->save($licensedata);

            return [
                'result' => self::RESULT_SUCCESS,
                'license_key' => $licensekey,
                'date_expiry' => $dateexpiry,
                'message' => $data['message'] ?? $this->license_message(
                    'setup:step2:hosted:activation:success',
                    'License activated.'
                ),
            ];
        } else {
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'apierror',
                'message' => $data['message'] ?? $this->license_message(
                    'setup:step2:hosted:activation:error',
                    'Could not activate the license.'
                ),
            ];
        }
    }

    /**
     * Requests a token from the API for license creation
     *
     * @return array Response array with result, token, and message
     */
    private function request_token(): array {
        global $CFG;
        $postdata = [
            'domain' => $CFG->wwwroot,
        ];

        $result = $this->execute_curl_request(
            self::APISITEURL . '/wp-json/mplm/v1/licenses/free/token',
            'POST',
            $postdata
        );

        if (!$result['success']) {
            debugging('cURL error requesting token: ' . $result['error'], DEBUG_DEVELOPER);
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'curlerror',
                'message' => $this->license_message(
                    'setup:step1:error:network',
                    'Error occurred while fetching data. Please try again later.'
                ),
            ];
        }

        $data = json_decode($result['response'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            debugging('Invalid JSON response: ' . json_last_error_msg(), DEBUG_DEVELOPER);
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'jsonerror',
                'message' => $this->license_message(
                    'setup:step1:error:invalidresponse',
                    'Error occurred while processing data. Please try again later.'
                ),
            ];
        }

        // Check if the API returned success.
        if (isset($data['success']) && $data['success'] === true && !empty($data['token'])) {
            return [
                'result' => self::RESULT_SUCCESS,
                'token' => $data['token'],
                'expires' => $data['expires'] ?? 0,
                'expires_in' => $data['expires_in'] ?? 600,
                'message' => $data['message'] ?? 'Token generated successfully',
            ];
        } else {
            return [
                'result' => self::RESULT_ERROR,
                'error_code' => 'tokenerror',
                'message' => $data['message'] ?? 'Failed to generate token',
            ];
        }
    }
}
