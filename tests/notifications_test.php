<?php
namespace paygw_paymob;

use advanced_testcase;
use core_payment\helper as payment_helper;

final class notifications_test extends advanced_testcase {
    protected int $userid;
    protected int $accountid;
    protected int $instanceid;
    protected \phpunit_message_sink $sink;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        set_config('disabled', 0, 'paygw_paymob');
        \core\plugininfo\paygw::enable_plugin('paymob', true);

        // Message providers are captured by redirectMessages() message sink

        global $DB;

        $this->userid = $this->getDataGenerator()->create_user()->id;
        $this->sink = $this->redirectMessages();

        $account = payment_helper::save_payment_account((object)['name' => 'Paymob notify account', 'idnumber' => 'paymob-notify']);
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

    protected function createOrder(): int {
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

    public function test_notify_success_sends_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'card', 'visa', 500, 600, 'Approved');

        $result = notifications::notify($order, 'success');

        $this->assertIsInt($result);
        $this->assertGreaterThan(0, $result);
        $this->assertCount(1, $this->sink->get_messages());
    }

    public function test_notify_processing_sends_processing_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::PROCESSING);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('processing', $messages[0]->subject);
    }

    public function test_notify_pending_sends_pending_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::PENDING);

        $this->assertIsInt($result);
    }

    public function test_notify_refunded_sends_refund_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'wallet', 'smart', 500, 600, 'Refunded');

        $result = notifications::notify($order, notifications::REFUNDED);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('refund', $messages[0]->subject);
    }

    public function test_notify_voided_sends_void_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::VOIDED);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('void', $messages[0]->subject);
    }

    public function test_notify_declined_sends_decline_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::DECLINED, 'Card declined');

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('decline', $messages[0]->subject);
    }

    public function test_notify_down_payment_sends_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);

        $result = notifications::notify($order, notifications::DOWN_PAYMENT);

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertStringContainsString('down', $messages[0]->subject);
    }

    public function test_notify_skips_guest_user(): void {
        global $DB;
        $orderid = $this->createOrder();
        $guestaccount = \core_user::get_user_by_username('guest');
        $DB->set_field('paygw_paymob_orders', 'userid', $guestaccount->id, ['id' => $orderid]);
        $order = new order($orderid);

        $this->assertFalse(notifications::notify($order, 'success'));
    }

    public function test_send_receipt_url_sends_receipt_message(): void {
        $orderid = $this->createOrder();
        $order = new order($orderid);
        $order->add_order_note_data(100, 'card', 'visa', 500, 600, 'Approved');

        $result = notifications::send_receipt_url($this->userid, 40.0, $order->get_pm_orderid(), 'https://example.com/receipt');

        $this->assertIsInt($result);
        $messages = $this->sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('receipt', $messages[0]->subject);
    }
}
