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

use core_payment\helper;

/**
 * Class config
 *
 * @package    paygw_paymob
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config {
    /**
     * If the integrations used are used with old apis that is used "acceptance/payment_keys",
     * and "acceptance/payments/pay"
     * @var bool
     */
    public readonly bool $legacy;

    /**
     * The api key.
     * @var string
     */
    public readonly string $apikey;
    /**
     * The hmac string.
     * @var string
     */
    public readonly string $hmac;
    /** @var string hmachidden */
    public readonly string $hmachidden;
    /** @var string publickey */
    public readonly string $publickey;
    /** @var string privatekey */
    public readonly string $privatekey;
    /** @var array integrationidshidden */
    public readonly array $integrationidshidden;
    /** @var array integrationids */
    public readonly array $integrationids;
    /** @var int iframeid */
    public readonly int $iframeid;
    /** @var float minimumallowed */
    public readonly float $minimumallowed;
    /**
     * Construct.
     * @param string $component
     * @param string $paymentarea
     * @param int $itemid
     */
    public function __construct(
        /** @var string component */
        public readonly string $component,
        /** @var string paymentarea */
        public readonly string $paymentarea,
        /** @var int itemid */
        public readonly int $itemid
    ) {
        $config = helper::get_gateway_configuration($component, $paymentarea, $itemid, 'paymob');
        $integrationidshidden = explode(',', $config['integration_ids_hidden'] ?? '');
        $integrationidshidden = array_filter(array_map('trim', $integrationidshidden));

        $this->integrationidshidden = $integrationidshidden;
        $this->integrationids = (array)json_decode($config['integration_ids'] ?? '[]', true);

        foreach ($config as $key => $value) {
            $k = str_replace('_', '', $key);
            if (property_exists($this, $k) && !isset($this->$k)) {
                // Optional fields are stored as empty strings, which a typed property refuses.
                $type = (new \ReflectionProperty($this, $k))->getType()->getName();
                settype($value, $type);
                $this->$k = $value;
            }
        }

        // Settings saved by older releases may lack a field: read it as blank.
        foreach ((new \ReflectionClass($this))->getProperties() as $property) {
            if (!$property->isInitialized($this)) {
                $blank = null;
                settype($blank, $property->getType()->getName());
                $this->{$property->getName()} = $blank;
            }
        }
    }

    /**
     * Is a setting present, by its stored or property name.
     * @param string $name
     * @return bool
     */
    public function __isset($name) {
        // Without this, empty() and ?? see every "name_with_underscores" as missing.
        $name = str_replace('_', '', $name);
        return isset($this->$name);
    }

    /**
     * Get.
     * @param mixed $name
     */
    public function __get($name) {
        $name = str_replace('_', '', $name);
        if (isset($this->$name)) {
            return $this->$name;
        }
        return null;
    }
}
