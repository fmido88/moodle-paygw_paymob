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
 * Tests: security test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\security
 */
final class security_test extends advanced_testcase {
    /**
     * Teardown.
     */
    protected function tearDown(): void {
        parent::tearDown();
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        $_SERVER = [];
    }

    /**
     * Test filter var uses superglobals and cleaning.
     */
    public function test_filter_var_uses_superglobals_and_cleaning(): void {
        $_GET['example'] = '<b>test</b>';
        $this->assertSame('test', security::filter_var('example', 'GET'));

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_HOST'] = 'example.com';
        $this->assertSame('example.com', security::filter_var('HTTP_HOST', 'SERVER'));
    }

    /**
     * Test clean param recursively processes arrays and booleans.
     */
    public function test_clean_param_recursively_processes_arrays_and_booleans(): void {
        $value = [
            'id' => '100',
            'success' => '1',
            'nested' => [
                'is_voided' => '0',
                'name' => '<b>test</b>',
            ],
        ];

        $cleaned = security::clean_param('root', $value);
        $this->assertSame(100, $cleaned['id']);
        $this->assertSame(1, $cleaned['success']);
        $this->assertSame(0, $cleaned['nested']['is_voided']);
        $this->assertSame('test', $cleaned['nested']['name']);
    }

    /**
     * Test verify hmac accept success.
     */
    public function test_verify_hmac_accept_success(): void {
        $key = 'secretkey123456789';
        $data = [
            'type' => 'TRANSACTION',
            'obj' => [
                'amount_cents' => '100',
                'created_at' => '2025-01-01',
                'currency' => 'EGP',
                'error_occured' => false,
                'has_parent_transaction' => false,
                'id' => '555',
                'integration_id' => '12',
                'is_3d_secure' => false,
                'is_auth' => false,
                'is_capture' => false,
                'is_refunded' => false,
                'is_standalone_payment' => false,
                'is_voided' => false,
                'order' => ['id' => '77'],
                'owner' => '33',
                'pending' => false,
                'source_data' => ['pan' => '1234', 'type' => 'card', 'sub_type' => 'visa'],
                'success' => true,
            ],
        ];

        $string = '' .
            $data['obj']['amount_cents'] .
            $data['obj']['created_at'] .
            $data['obj']['currency'] .
            'false' .
            'false' .
            $data['obj']['id'] .
            $data['obj']['integration_id'] .
            'false' .
            'false' .
            'false' .
            'false' .
            'false' .
            'false' .
            $data['obj']['order']['id'] .
            $data['obj']['owner'] .
            'false' .
            $data['obj']['source_data']['pan'] .
            $data['obj']['source_data']['sub_type'] .
            $data['obj']['source_data']['type'] .
            'true';

        $data['hmac'] = hash_hmac('sha512', $string, $key);
        $this->assertTrue(security::verify_hmac($key, $data, null, $data['hmac']));
    }

    /**
     * Test verify hmac flash success.
     */
    public function test_verify_hmac_flash_success(): void {
        $key = 'flashsecretkey12345';
        $intention = ['amount' => 10000, 'cents' => 100, 'id' => '987'];
        $data = ['hmac' => hash_hmac('sha512', '100.00' . $intention['id'], $key)];

        $this->assertTrue(security::verify_hmac($key, $data, $intention));
    }

    /**
     * Test verify legacy hmac get transaction success.
     */
    public function test_verify_legacy_hmac_get_transaction_success(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $key = 'legacysecret123';
        $data = [
            'amount_cents' => '200',
            'created_at' => '2025-01-01',
            'currency' => 'EGP',
            'error_occured' => 'false',
            'has_parent_transaction' => 'false',
            'id' => '101',
            'integration_id' => '5',
            'is_3d_secure' => 'false',
            'is_auth' => 'false',
            'is_capture' => 'false',
            'is_refunded' => 'false',
            'is_standalone_payment' => 'false',
            'is_voided' => 'false',
            'order' => '88',
            'owner' => '11',
            'pending' => 'false',
            'source_data_pan' => '9999',
            'source_data_sub_type' => 'visa',
            'source_data_type' => 'card',
            'success' => 'true',
        ];

        $string = '' .
            $data['amount_cents'] .
            $data['created_at'] .
            $data['currency'] .
            $data['error_occured'] .
            $data['has_parent_transaction'] .
            $data['id'] .
            $data['integration_id'] .
            $data['is_3d_secure'] .
            $data['is_auth'] .
            $data['is_capture'] .
            $data['is_refunded'] .
            $data['is_standalone_payment'] .
            $data['is_voided'] .
            $data['order'] .
            $data['owner'] .
            $data['pending'] .
            $data['source_data_pan'] .
            $data['source_data_sub_type'] .
            $data['source_data_type'] .
            $data['success'];

        $_GET['hmac'] = 'wrong';
        $this->assertFalse(security::verify_legacy_hmac($key, $data, 'TRANSACTION'));
        $_GET['hmac'] = hash_hmac('sha512', $string, $key);
        $this->assertTrue(security::verify_legacy_hmac($key, $data, 'TRANSACTION'));
    }

    /**
     * Test verify legacy hmac post token success.
     */
    public function test_verify_legacy_hmac_post_token_success(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $key = 'legacytokenkey123';
        $data = [
            'type' => 'TOKEN',
            'obj' => [
                'card_subtype' => 'visa',
                'created_at' => '2025-01-01',
                'email' => 'test@example.com',
                'id' => '222',
                'masked_pan' => '**** **** **** 1234',
                'merchant_id' => '77',
                'order_id' => '88',
                'token' => 'tok_123',
            ],
        ];

        $string = '' .
            $data['obj']['card_subtype'] .
            $data['obj']['created_at'] .
            $data['obj']['email'] .
            $data['obj']['id'] .
            $data['obj']['masked_pan'] .
            $data['obj']['merchant_id'] .
            $data['obj']['order_id'] .
            $data['obj']['token'];

        $_POST['hmac'] = 'wrong';
        $this->assertFalse(security::verify_legacy_hmac($key, $data, 'TOKEN'));
        $_POST['hmac'] = hash_hmac('sha512', $string, $key);
        $this->assertTrue(security::verify_legacy_hmac($key, $data, 'TOKEN'));
    }
}
