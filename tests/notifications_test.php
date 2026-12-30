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
 * Tests: notifications test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\notifications
 */
final class notifications_test extends advanced_testcase {
    /** @var int userid */
    protected int $userid;
    /** @var int accountid */
    protected int $accountid;
    /** @var int instanceid */
    protected int $instanceid;
    /** @var \phpunit_message_sink sink */
    protected \phpunit_message_sink $sink;

    /**
     * Setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        set_config('disabled', 0, 'paygw_paymob');
        \core\plugininfo\paygw::enable_plugin('paymob', true);

        // Message providers are captured by redirectMessages() message sink.

        global $DB;

        $this->userid = $this->getDataGenerator()->create_user()->id;
        $this->sink = $this->redirectMessages();

        $account = payment_helper::save_payment_account((object)[
            'name' => 'Paymob notify account',
            'idnumber' => 'paymob-notify',
        ]);
        $this->accountid = $account->get('id');

        $gatewayconfig = json_encode([
            'legacy' => false,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'testhmac',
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
            $this->markTestSkipped('Enrol fee plugin required for notification tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 40,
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
            40.0,
            'EGP',
            'paymob'
        );

        $orderid = $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid' => $this->instanceid,
            'component' => 'enrol_fee',
            'paymentarea' => 'fee',
            'userid' => $this->userid,
            'payment_id' => $paymentid,
            'pm_orderid' => '400_' . time(),
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        return $orderid;
    }

    /**
     * Test notify success sends message.
     */
    public function test_notify_success_sends_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'card', 'visa', 500, 600, 'Approved');

        $result = notifications::notify($order, 'success');

        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
        $this->assertCount(1, $this->sink->get_messages());
    }

    /**
     * Test notify processing sends processing message.
     */
    public function test_notify_processing_sends_processing_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::PROCESSING);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('processing', $messages[0]->subject);
    }

    /**
     * Test notify pending sends pending message.
     */
    public function test_notify_pending_sends_pending_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::PENDING);

        $this->assertIsInt($result);
    }

    /**
     * Test notify refunded sends refund message.
     */
    public function test_notify_refunded_sends_refund_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'wallet', 'smart', 500, 600, 'Refunded');

        $result = notifications::notify($order, notifications::REFUNDED);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('refund', $messages[0]->subject);
    }

    /**
     * Test notify voided sends void message.
     */
    public function test_notify_voided_sends_void_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::VOIDED);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('void', $messages[0]->subject);
    }

    /**
     * Test notify declined sends decline message.
     */
    public function test_notify_declined_sends_decline_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::DECLINED, 'Card declined');

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('decline', $messages[0]->subject);
    }

    /**
     * Test notify down payment sends message.
     */
    public function test_notify_down_payment_sends_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::DOWN_PAYMENT);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('down', $messages[0]->subject);
    }

    /**
     * Test notify skips guest user.
     */
    public function test_notify_skips_guest_user(): void {
        global $DB;
        $orderid = $this->create_order();
        $guestaccount = \core_user::get_user_by_username('guest');
        $DB->set_field('paygw_paymob_orders', 'userid', $guestaccount->id, ['id' => $orderid]);
        $order = new order($orderid);

        $this->assertFalse(notifications::notify($order, 'success'));
    }

    /**
     * Test send receipt url sends receipt message.
     */
    public function test_send_receipt_url_sends_receipt_message(): void {
        $orderid = $this->create_order();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'card', 'visa', 500, 600, 'Approved');

        $result = notifications::send_receipt_url($this->userid, 40.0, $order->get_pm_orderid(), 'https://example.com/receipt');

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('receipt', $messages[0]->subject);
    }
}
