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
 * VideoLesson license behavior.
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_videolesson;

/**
 * VideoLesson-specific license settings and provisioning.
 *
 * @package    mod_videolesson
 * @author     BitKea Technologies LLP
 * @copyright  2022-2026 BitKea Technologies LLP
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class videolesson_license extends license {
    /** @var string|false $type The type of license. */
    public $type;

    /**
     * Constructor. Initializes the license key and hosting type from configuration.
     */
    public function __construct() {
        parent::__construct();
        $this->type = get_config($this->get_component(), 'hosting_type');
    }

    /**
     * Installed plugin version sent when creating a free license.
     *
     * @return string
     */
    protected function get_plugin_version(): string {
        return util::get_plugin_version();
    }

    /**
     * User-facing fallback when the license server does not return a message.
     *
     * @param string $key Language string identifier.
     * @param string $fallback Plain message used when the string is not overridden.
     * @return string
     */
    protected function license_message(string $key, string $fallback): string {
        if (get_string_manager()->string_exists($key, $this->get_component())) {
            return get_string($key, $this->get_component());
        }
        return $fallback;
    }

    /**
     * Persist hosting fields after the license key and details are saved.
     *
     * @param array $data License data that was saved.
     * @return void
     */
    protected function after_save(array $data): void {
        $component = $this->get_component();
        $previoushostingtype = get_config($component, 'hosting_type');
        set_config('hosting_type', $data['type'], $component);
        set_config('apiurl', $data['apiurl'] ?? '', $component);
        set_config('cloudfrontdomainhosted', $data['cloudfrontdomain'] ?? '', $component);
        set_config('bucket_key', $data['bucket_key'] ?? '', $component);
        if (($data['type'] ?? '') === 'hosted') {
            logs::prefill_errorlog_email_for_hosted($previoushostingtype);
        }
    }

    /**
     * Clear hosting configuration after the license key is removed.
     *
     * @return void
     */
    protected function after_deactivate(): void {
        $component = $this->get_component();
        unset_config('hosting_type', $component);
        unset_config('api_url', $component);
        unset_config('cloudfrontdomainhosted', $component);
    }

    /**
     * Retrieves the current license type from configuration.
     *
     * @return bool True if the license type is hosted, false otherwise.
     */
    public function is_hosted(): bool {
        return $this->type == 'hosted';
    }

    /**
     * Retrieves the provision license key from the configuration.
     *
     * @return string The provision license key.
     */
    public function get_provision_licensekey() {
        return get_config($this->get_component(), 'provision_license_key');
    }

    /**
     * Sets the provision license key in the configuration.
     *
     * @param string $licensekey The provision license key to set.
     * @return bool True if set successfully, false otherwise.
     */
    public function set_provision_licensekey($licensekey) {
        return set_config('provision_license_key', $licensekey, $this->get_component());
    }

    /**
     * Provisions a stack for the given license key, key id, secret key, and region.
     *
     * @param string $licensekey The license key to provision.
     * @param string $keyid The key id to provision.
     * @param string $secretkey The secret key to provision.
     * @param string $region The region to provision.
     * @return array The result of the provision.
     */
    public function provision($licensekey, $keyid, $secretkey, $region) {
        $postdata = [
            'licensekey' => $licensekey,
            'keyid' => $keyid,
            'secretkey' => $secretkey,
            'region' => $region,
        ];

        $result = $this->execute_curl_request(
            self::APISITEURL . '/wp-json/videolesson/v1/provision',
            'POST',
            $postdata
        );

        if (!$result['success']) {
            throw new \Exception('cURL Error: ' . $result['error']);
        }

        $data = json_decode($result['response'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \Exception('Failed to decode JSON response');
        }

        return $data;
    }
}
