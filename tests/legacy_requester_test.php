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

use advanced_testcase;

/**
 * Tests: legacy requester test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\legacy_requester
 */
final class legacy_requester_test extends advanced_testcase {
    /**
     * Teardown.
     */
    protected function tearDown(): void {
        parent::tearDown();
        $curlclass = new \ReflectionClass('\curl');
        $property = $curlclass->getProperty('mockresponses');
        $property->setAccessible(true);
        $property->setValue(null, []);
        global $USER;
        $USER->profile = [];
    }

    /**
     * Test legacy request token success.
     */
    public function test_legacy_request_token_success(): void {
        \curl::mock_response(json_encode(['token' => 'token_abc']));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');
        $token = $requester->request_token('test123');

        $this->assertSame('token_abc', $token);
    }

    /**
     * Test legacy request token failure.
     */
    public function test_legacy_request_token_failure(): void {
        \curl::mock_response(json_encode(['message' => 'Invalid API key']));
        \curl::mock_response(json_encode(['message' => 'Invalid API key']));

        $requester = new legacy_requester('test123');
        $result = $requester->request_token('test123');

        // The refusal is reported as a debugging message.
        $this->resetDebugging();
        $this->assertFalse($result);
    }

    /**
     * Test legacy request order success.
     */
    public function test_legacy_request_order_success(): void {
        \curl::mock_response(json_encode(['id' => 123]));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $orderid = $requester->request_order(50.00, 'EGP', [
            'name' => 'Item',
            'amount_cents' => 5000,
            'description' => 'Description',
            'quantity' => 1,
        ]);

        $this->assertSame(123, $orderid);
    }

    /**
     * Test legacy request payment key success.
     */
    public function test_legacy_request_payment_key_success(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user(['country' => 'EG']));
        // Set at login in a real request.
        global $USER;
        $USER->profile = [];

        \curl::mock_response(json_encode(['token' => 'payment_token_xyz']));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $reflection = new \ReflectionClass($requester);
        $orderid = $reflection->getProperty('orderid');
        $orderid->setAccessible(true);
        $orderid->setValue($requester, 456);

        $result = $requester->request_payment_key('Test Item', 30.00, 'EGP', 100);

        $this->assertIsObject($result);
        $this->assertSame('payment_token_xyz', $result->paytoken);
    }

    /**
     * Test legacy request kiosk id success.
     */
    public function test_legacy_request_kiosk_id_success(): void {
        \curl::mock_response(json_encode([
            'pending' => true,
            'data' => ['bill_reference' => 'kiosk_ref_123'],
            'order' => ['id' => 789],
            'source_data' => ['type' => 'KIOSK'],
        ]));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $reflection = new \ReflectionClass($requester);
        $paydata = $reflection->getProperty('paydata');
        $paydata->setAccessible(true);
        $paydata->setValue($requester, (object)[
            'orderid' => 789,
            'paytoken' => 'kiosk_token',
        ]);

        $result = $requester->request_kiosk_id('Kiosk Item', 20.00, 'EGP', 200);

        $this->assertIsObject($result);
        $this->assertSame('kiosk_ref_123', $result->reference);
        $this->assertSame(789, $result->orderid);
    }

    /**
     * Test legacy host path constrained.
     */
    public function test_legacy_host_path_constrained(): void {
        $reflection = new \ReflectionClass(legacy_requester::class);
        $hostconst = $reflection->getConstant('HOST');

        $this->assertSame('https://accept.paymobsolutions.com/api/', $hostconst);
    }
}
