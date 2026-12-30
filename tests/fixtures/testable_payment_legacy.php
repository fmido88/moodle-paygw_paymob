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
 * Tests: testable payment legacy.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testable_payment_legacy extends payment {
    /** @var object fakeresponse */
    public object $fakeresponse;
    /** @var bool requested */
    public bool $requested = false;

    /**
     * Request.
     * @param mixed $action
     * @param mixed $data
     * @param mixed $method
     * @param mixed $authheader
     */
    protected function request($action, $data = [], $method = 'post', $authheader = null) {
        $this->requested = true;
        return $this->fakeresponse ?? (object)[];
    }
}
