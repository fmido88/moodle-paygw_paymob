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
 * Test helper class of the Paymob gateway.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace paygw_paymob;

/**
 * Tests: testable payment.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testable_payment extends payment {
    /** @var object fakeresponse */
    public object $fakeresponse;
    /** @var bool requested */
    public bool $requested = false;
    /** @var order testorder */
    public order $testorder;
    /** @var config testconfig */
    public config $testconfig;

    /**
     * Request.
     * @param mixed $action
     * @param mixed $data
     * @param mixed $method
     * @param mixed $authheader
     */
    protected function request($action, $data = [], $method = 'post', $authheader = null) {
        $this->requested = true;
        return $this->fakeresponse;
    }

    /**
     * Call get user phone.
     */
    public function call_get_user_phone() {
        return $this->get_user_phone();
    }

    /**
     * Call get invoice items.
     */
    public function call_get_invoice_items() {
        return $this->get_invoice_items();
    }

    /**
     * Call create intention.
     * @param mixed $data
     */
    public function call_create_intention($data) {
        return $this->create_intention($data);
    }

    /**
     * Call get integration ids array.
     */
    public function call_get_integration_ids_array() {
        $reflection = new \ReflectionMethod($this, 'get_integration_ids_array');
        $reflection->setAccessible(true);
        return $reflection->invoke($this);
    }

    /**
     * Get order.
     */
    public function get_order() {
        return $this->order;
    }

    /**
     * Get config.
     */
    public function get_config() {
        return $this->config;
    }
}
