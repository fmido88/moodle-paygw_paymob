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

namespace paygw_paymob;

use moodle_exception;
use stdClass;

/**
 * Class utils
 *
 * @package    paygw_paymob
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class utils {
    /**
     * Parse array of integration ids from stored string
     * @param string $integrationids
     * @param bool $returndata if true the function return array or arrays of detailed data
     *                         for each integration id
     *                         else it return array of strings to be uses as options for integrations
     * @return array
     */
    public static function get_integration_ids_from_string(string $integrationids, bool $returndata = false): array {
        return self::get_integration_ids_from_array(explode(',', $integrationids), $returndata);
    }
    /**
     * Parse array of integration ids from stored string
     * @param array $integrationids
     * @param bool $returndata if true the function return array or arrays of detailed data
     *                         for each integration id
     *                         else it return array of strings to be uses as options for integrations
     * @return array
     */
    public static function get_integration_ids_from_array(array $integrationids, bool $returndata = false): array {
        $output = [];
        foreach ($integrationids as $entry) {
            $parts = explode(':', $entry);
            // Parts in order " id : name (type : currency )".
            $id = (int)trim($parts[0]);
            if (isset($parts[2]) && $id > 0) {
                if ($returndata) {
                    $tyname = explode('(', $parts[1]);
                    $type = array_pop($tyname);

                    $name = implode('(', $tyname);
                    $name = trim(reset($tyname) ?? 'null');

                    if (empty($name) || strtolower($name) === 'null') {
                        $name = '';
                    }

                    $output[$id] = (object)[
                        'id'       => $id,
                        'type'     => trim($type),
                        'name'     => $name,
                        'currency' => trim(substr($parts[2], strpos($parts[2], '(') + 1, -2)),
                    ];
                } else {
                    $output[$id] = $entry;
                }
            }
        }
        return $output;
    }

    /**
     * Get the enabled payment methods
     * @param config $config the payment gateway configuration
     * @param string $currency
     * @return array[int] keyed by method type
     */
    public static function get_payment_methods(config $config, string $currency): array {
        $all = $config->integrationidshidden;
        $integrations = self::get_integration_ids_from_array($all, true);

        $ids = $config->integrationids;

        $out = [];
        $types = ['card', 'wallet', 'aman', 'kiosk'];
        foreach ($integrations as $key => $object) {
            if (
                !\in_array($key, $ids)
                || $object->currency !== $currency
            ) {
                unset($integrations[$key]);
                continue;
            }

            $type = strtolower($object->type);
            if (\in_array($type, $types)) {
                $out[$type] = $object->id;
            }
        }

        return $out;
    }
    /**
     * Implode the integration ids to string to be saved in the
     * configuration.
     * @param ?array $integrationids
     * @return string
     */
    public static function integration_ids_to_string(?array $integrationids): string {
        $all = [];
        foreach ($integrationids ?? [] as $entry) {
            $all[] = implode(':', $entry);
        }

        return implode(',', $all);
    }

    /**
     * Get the country code from the key
     * @param string $code
     * @return string
     */
    public static function get_country_code(string $code): string {
        if (empty($code)) {
            return '';
        }

        return (string)substr($code, 0, 3);
    }

    /**
     * Return true or false strings from a boolean value
     * @param bool $value
     * @return string
     */
    public static function bool_to_string($value): string {
        $value = clean_param($value, PARAM_BOOL);
        return $value ? 'true' : 'false';
    }

    /**
     * Get the api url from private or public key
     * @param string $key
     * @param bool $throw throw exception if cannot get the url
     *
     * @throws moodle_exception
     * @return string the base url for the api calls.
     */
    public static function get_api_url(string $key, bool $throw = false): string {
        if (empty($key)) {
            $countrycode = 'egy';
        } else {
            $countrycode = self::get_country_code($key);
        }

        $domain = 'paymob.com';
        switch ($countrycode) {
            case 'are':
            case 'uae':
                $apiurl = "https://uae.{$domain}";
                break;
            case 'eg':
            case 'egy':
                $apiurl = "https://accept.{$domain}";
                break;
            case 'pak':
                $apiurl = "https://{$domain}.pk";
                break;
            case 'ksa':
            case 'sau':
                $apiurl = "https://ksa.{$domain}";
                break;
            case 'omn':
                $apiurl = "https://oman.{$domain}";
                break;
            default:
                if (!$throw) {
                    return false;
                }
                throw new moodle_exception('unsupportedcountry', 'paygw_paymob');
        }
        return $apiurl;
    }

    /**
     * Match modes (live or test)
     * making sure that the two keys belongs to the same mode.
     * @param string $publickey
     * @param string $privatekey
     * @return bool
     */
    public static function match_mode(string $publickey, string $privatekey): bool {
        $pubkeymode = self::get_mode($publickey);
        $seckeymode = self::get_mode($privatekey);

        if ($seckeymode !== $pubkeymode) {
            return false;
        }
        return true;
    }

    /**
     * Check if the mode is live or not.
     * @param string $key
     * @return int 0 if not live, 1 for staging and -1 for undefined.
     */
    public static function is_live(string $key): int {
        $mode = self::get_mode($key);
        if (empty($mode)) {
            return -1;
        }
        return (int)($mode === 'live');
    }

    /**
     * Get the mode from the key
     * @param string $code
     * @return string live or test
     */
    public static function get_mode(string $code): string {
        return substr($code, 7, 4);
    }

    /**
     * Check if the keys provided are corresponding
     * to the given type.
     * @param string $key private or public key
     * @param string $type 'private' or 'public'
     * @return bool
     */
    public static function verify_key(string $key, string $type): bool {
        if (\strlen($key) < 20) {
            return false;
        }

        $parts = explode('_', $key);

        if (
            \count($parts) !== 4
            || \strlen($parts[0]) !== 3
            || \strlen($parts[1]) !== 2
            || \strlen($parts[2]) !== 4
        ) {
            return false;
        }

        if (!in_array($parts[2], ['live', 'test'])) {
            return false;
        }

        $key = (string)$parts[1];
        $type = strtolower($type);
        if (strstr($type, 'pub') && $key == 'pk') {
            return true;
        }

        if (strstr($type, 'sec') || strstr($type, 'private')) {
            if ($key == 'sk') {
                return true;
            }
        }

        return false;
    }
    /**
     * Check if the countries where matched in both of
     * public and private key
     * @param string $privatekey
     * @param string $publickey
     * @return bool
     */
    public static function match_countries(string $privatekey, string $publickey): bool {
        $pubkey = self::get_country_code($publickey);
        $seckey = self::get_country_code($privatekey);
        return $pubkey === $seckey;
    }

    /**
     * Get the the order status from the transaction object.
     * @param array|stdClass $obj
     * @return string
     */
    public static function get_order_status(array|stdClass $obj): string {
        $obj = (array)$obj;
        $success  = $obj['success'] ?? false;
        $voided   = $obj['is_voided'] ?? false;
        $refunded = $obj['is_refunded'] ?? false;
        $pending  = $obj['pending'] ?? false;
        $void     = $obj['is_void'] ?? false;
        $refund   = $obj['is_refund'] ?? false;
        $error    = $obj['error_occured'] ?? false;
        $auth     = $obj['is_auth'] ?? false;
        $capture  = $obj['is_capture'] ?? false;

        if ($success && !$error) {
            if (!$voided && !$refunded && !$pending && !$void && !$refund) {
                return 'success';
            }
            if ($voided && !$refunded && !$pending && !$void && !$refund) {
                return 'voided';
            }
            if (!$voided && $refunded && !$pending && !$void && !$refund) {
                return 'refunded';
            }
            if (!$voided && !$refunded && $pending && !$void && !$refund) {
                return 'pending';
            }
            if (!$voided && !$refunded && !$pending && $void && !$refund) {
                return 'void';
            }
            if (!$voided && !$refunded && !$pending && !$void && $refund) {
                return 'refund';
            }
        }

        if (!$success && !$error) {
            return 'pending';
        }

        return 'failed';
    }

    /**
     * Get the order id from the response.
     * @param ?string $merchantintentionid
     * @return ?int
     */
    public static function extract_order_id(?string $merchantintentionid): ?int {
        if (empty($merchantintentionid)) {
            return null;
        }

        if (is_number($merchantintentionid)) {
            return (int)$merchantintentionid;
        }
        // Sent as special reference {orderid}_{timestamp}.
        return (int)substr($merchantintentionid, 0, -11);
    }
    /**
     * Get the time zone from the county code.
     * @param string $country
     * @return string
     */
    public static function get_time_zone(string $country): string {
        global $CFG;
        $default = !empty($CFG->timezone) ? $CFG->timezone : 'Africa/Cairo';
        return match ($country) {
            'omn' => 'Asia/Muscat',
            'ksa', 'sau' => 'Asia/Riyadh',
            'pak' => 'Asia/Karachi',
            'are', 'uae' => 'Asia/Dubai',
            'egy' => 'Africa/Cairo',
            default => $default,
        };
    }
}
