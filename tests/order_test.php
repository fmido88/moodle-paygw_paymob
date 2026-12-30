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
 * Tests: order test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\order
 */
final class order_test extends advanced_testcase {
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
            'name' => 'Paymob test account',
            'idnumber' => 'paymob-test',
        ]);
        $this->accountid = $account->get('id');

        $gatewayconfig = json_encode([
            'legacy' => false,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'testhmac',
            'public_key' => 'egy_pk_test_1234',
            'private_key' => 'egy_sk_test_1234',
            'integration_ids_hidden' => '100:Card (Card:EGP),200:Wallet (Wallet:EGP)',
            'integration_ids' => json_encode([100, 200]),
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
            $this->markTestSkipped('Enrol fee plugin required for paymob order tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 50,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    /**
     * Test order getters and amount cents.
     */
    public function test_order_getters_and_amount_cents(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            50.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'new',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);

        $this->assertSame($orderid, (int)$order->get_id());
        $this->assertSame($this->userid, (int)$order->get_userid());
        $this->assertSame('EGP', $order->get_currency());
        $this->assertSame(50.0, $order->get_raw_cost());
        $this->assertGreaterThanOrEqual(50.0, $order->get_cost());
        $this->assertSame(5000, $order->get_amount_cents());
        $this->assertSame('enrol_fee', $order->get_component());
        $this->assertSame('fee', $order->get_paymentarea());
        $this->assertSame($this->instanceid, (int)$order->get_itemid());
    }

    /**
     * Test setters update db and intention id.
     */
    public function test_setters_update_db_and_intention_id(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            25.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'new',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);
        $order->set_pm_orderid('200_1234567890', true);
        $this->assertSame('200_1234567890', $DB->get_field('paygw_paymob_orders', 'pm_orderid', ['id' => $orderid]));
        $this->assertNull($order->get_pm_orderid());
        $this->assertNull($order->get_intention_id());
        $order->set_pm_orderid('pi_test_1234567890', true);
        $this->assertSame('pi_test_1234567890', $order->get_intention_id());

        $order->update_status('processing', true);
        $this->assertSame('processing', $DB->get_field('paygw_paymob_orders', 'status', ['id' => $orderid]));

        $order->set_paymentid(9999, true);
        $this->assertSame('9999', $DB->get_field('paygw_paymob_orders', 'payment_id', ['id' => $orderid]));
    }

    /**
     * Test add note data and get transaction ids.
     */
    public function test_add_note_data_and_get_transaction_ids(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            35.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);
        $order->add_order_note_data(100, 'card', 'visa', 500, 600, 'Approved');
        $order->add_order_note_data(200, 'wallet', 'smart', 501, 600, 'Pending');

        $this->assertSame('501', $order->get_transaction_id(1));
        $this->assertSame('500', $order->get_transaction_id(-1));
        $this->assertSame(['501', '500'], $order->get_transaction_id(0));

        $notes = $order->get_order_notes();
        $this->assertCount(2, $notes);
        $this->assertSame('wallet', reset($notes)->type);
    }

    /**
     * Test get order notes html returns formatted html.
     */
    public function test_get_order_notes_html_returns_formatted_html(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            15.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);
        $order->add_order_note_data(100, 'wallet', 'smart', 500, 600, 'Approved');

        $notes = $order->get_order_notes_html();
        $this->assertNotEmpty($notes);
        $this->assertStringContainsString('Approved', reset($notes)->html);
    }

    /**
     * Test instance form pm orderid falls back to note.
     */
    public function test_instance_form_pm_orderid_falls_back_to_note(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            11.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $DB->insert_record('paygw_paymob_order_notes', (object)[
            'orderid' => $orderid,
            'integrationid' => 100,
            'type' => 'card',
            'subtype' => 'visa',
            'transid' => '555',
            'paymobid' => '777',
            'extra' => 'Approved',
            'timecreated' => time(),
        ]);

        $order = order::instance_form_pm_orderid('777');
        $this->assertSame($orderid, (int)$order->get_id());
    }

    /**
     * Test get orders filters by time.
     */
    public function test_get_orders_filters_by_time(): void {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            12.0,
            'EGP',
            'paymob'
        );

        $now = time();
        $first = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'pending',
            'timecreated' => $now - 1000,
            'timemodified' => $now - 1000,
        ]);
        $second = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'status' => 'pending',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $orders = order::get_orders($now - 500, $now + 1);
        $this->assertArrayHasKey($second, $orders);
        $this->assertArrayNotHasKey($first, $orders);
    }
}
