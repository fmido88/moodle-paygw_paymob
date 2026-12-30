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
use core_payment\helper as payment_helper;

/**
 * Tests: callback test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\callback
 */
final class callback_test extends advanced_testcase {
    /** @var int userid */
    protected int $userid;
    /** @var int accountid */
    protected int $accountid;
    /** @var int instanceid */
    protected int $instanceid;

    /**
     * Setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        set_config('disabled', 0, 'paygw_paymob');
        \core\plugininfo\paygw::enable_plugin('paymob', true);

        global $DB;

        $this->userid = $this->getDataGenerator()->create_user()->id;
        $account = payment_helper::save_payment_account((object)[
            'name' => 'Paymob callback account',
            'idnumber' => 'paymob-cb',
        ]);
        $this->accountid = $account->get('id');

        $gatewayconfig = json_encode([
            'legacy' => false,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'hmackey123456789012345678901234',
            'public_key' => 'egy_pk_test_1234',
            'private_key' => 'egy_sk_test_1234',
            'integration_ids_hidden' => '100:Card (Card:EGP)',
            'integration_ids' => json_encode([100]),
            'minimum_allowed' => 1.0,
        ]);
        payment_helper::save_payment_gateway((object)[
            'accountid' => $this->accountid,
            'gateway' => 'paymob',
            'enabled' => 1,
            'config' => $gatewayconfig,
        ]);

        $course = $this->getDataGenerator()->create_course();
        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $plugin = enrol_get_plugin('fee');
        if (!$plugin) {
            $this->markTestSkipped('Enrol fee plugin required for paymob callback tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 30,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    /**
     * Create order.
     */
    protected function create_order(): int {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            30.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'pm_orderid' => '300_' . time(),
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        return $orderid;
    }

    /**
     * Generate accept hmac.
     * @param mixed $data
     * @param mixed $key
     */
    protected function generate_accept_hmac($data, $key): string {
        $data['order'] = $data['order']['id'];
        $data['is_3d_secure'] = $data['is_3d_secure'] ? 'true' : 'false';
        $data['is_auth'] = $data['is_auth'] ? 'true' : 'false';
        $data['is_capture'] = $data['is_capture'] ? 'true' : 'false';
        $data['is_refunded'] = $data['is_refunded'] ? 'true' : 'false';
        $data['is_standalone_payment'] = $data['is_standalone_payment'] ? 'true' : 'false';
        $data['is_voided'] = $data['is_voided'] ? 'true' : 'false';
        $data['success'] = $data['success'] ? 'true' : 'false';
        $data['error_occured'] = $data['error_occured'] ? 'true' : 'false';
        $data['has_parent_transaction'] = $data['has_parent_transaction'] ? 'true' : 'false';
        $data['pending'] = $data['pending'] ? 'true' : 'false';
        $data['source_data_pan'] = $data['source_data']['pan'];
        $data['source_data_type'] = $data['source_data']['type'];
        $data['source_data_sub_type'] = $data['source_data']['sub_type'];

        $str = $data['amount_cents'] .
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

        return hash_hmac('sha512', $str, $key);
    }

    /**
     * Test accept webhook with mocked success response.
     */
    public function test_accept_webhook_with_mocked_success_response(): void {
        global $_SERVER, $_REQUEST;

        $orderid = $this->create_order();

        $data = [
            'type' => 'TRANSACTION',
            'obj' => [
                'amount_cents' => '3000',
                'created_at' => date('Y-m-d'),
                'currency' => 'EGP',
                'error_occured' => false,
                'has_parent_transaction' => false,
                'id' => '1001',
                'integration_id' => 100,
                'is_3d_secure' => false,
                'is_auth' => false,
                'is_capture' => false,
                'is_refunded' => false,
                'is_standalone_payment' => false,
                'is_voided' => false,
                'order' => ['id' => '300', 'merchant_order_id' => $orderid],
                'owner' => 'test_owner',
                'pending' => false,
                'source_data' => ['pan' => '1234', 'type' => 'card', 'sub_type' => 'visa'],
                'success' => true,
            ],
        ];

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST['hmac'] = $this->generate_accept_hmac($data['obj'], 'hmackey123456789012345678901234');

        $order = new order($orderid);
        $initialstatus = $order->get_status();

        // Simulate webhook processing (would be called from callback.php).
        $cleandata = security::clean_param('', $data);
        $obj = $cleandata['obj'];
        $status = utils::get_order_status($obj);
        $order->verify_order_changeable(true, $status);

        if ($status === 'success') {
            $order->payment_complete();
        } else {
            $order->update_status($status);
        }
        $order->add_note_from_transaction($obj);

        $this->assertSame('success', $order->get_status());
    }

    /**
     * Test accept webhook processing status.
     */
    public function test_accept_webhook_processing_status(): void {
        global $_SERVER, $_REQUEST;

        $orderid = $this->create_order();
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $data = [
            'type' => 'TRANSACTION',
            'obj' => [
                'amount_cents' => '3000',
                'created_at' => date('Y-m-d'),
                'currency' => 'EGP',
                'error_occured' => false,
                'has_parent_transaction' => false,
                'id' => '1002',
                'integration_id' => 100,
                'is_3d_secure' => false,
                'is_auth' => false,
                'is_capture' => false,
                'is_refunded' => false,
                'is_standalone_payment' => false,
                'is_voided' => false,
                'order' => ['id' => '301', 'merchant_order_id' => $orderid],
                'owner' => 'test_owner',
                'pending' => true,
                'source_data' => ['pan' => '5678', 'type' => 'card', 'sub_type' => 'visa'],
                'success' => true,
            ],
        ];

        $_REQUEST['hmac'] = $this->generate_accept_hmac($data['obj'], 'hmackey123456789012345678901234');

        $order = new order($orderid);
        $status = utils::get_order_status($data['obj']);

        $this->assertSame('pending', $status);
        $order->update_status($status);
        $this->assertSame('pending', $order->get_status());
    }

    /**
     * Test flash webhook validates intention id and amount.
     */
    public function test_flash_webhook_validates_intention_id_and_amount(): void {
        global $_SERVER, $_REQUEST;

        $orderid = $this->create_order();

        $intentionid = '999_' . time();
        $cents = 100;
        $amount = 3000;

        $order = new order($orderid);
        $order->set_pm_orderid($intentionid, true);

        $data = [
            'intention' => [
                'id' => $intentionid,
                'intention_detail' => ['amount' => $amount],
                'extras' => ['creation_extras' => ['local_order_id' => $orderid]],
            ],
        ];

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST['hmac'] = hash_hmac('sha512', '30.00' . $intentionid, 'hmackey123456789012345678901234');

        $data['hmac'] = $_REQUEST['hmac'];

        $this->assertTrue(security::verify_hmac(
            'hmackey123456789012345678901234',
            $data,
            ['id' => $intentionid, 'amount' => $amount, 'cents' => $cents]
        ));
    }

    /**
     * Test callback order status transitions.
     */
    public function test_callback_order_status_transitions(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $this->assertTrue($order->verify_order_changeable(false, 'processing'));

        $order->update_status('processing');
        $this->assertTrue($order->verify_order_changeable(false, 'success'));

        $order->update_status('success');
        $this->assertFalse($order->verify_order_changeable(false, 'processing'));

        $order->update_status('void', false);
        $this->assertTrue($order->verify_order_changeable(false, 'voided'));
    }
}
