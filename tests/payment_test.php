<?php
namespace paygw_paymob;

use advanced_testcase;
use core_payment\helper as payment_helper;

class testable_payment extends payment {
    public object $fake_response;
    public bool $requested = false;
    public order $test_order;
    public config $test_config;

    protected function request($action, $data = [], $method = 'post', $authheader = null) {
        $this->requested = true;
        return $this->fake_response;
    }

    public function call_get_user_phone() {
        return $this->get_user_phone();
    }

    public function call_get_invoice_items() {
        return $this->get_invoice_items();
    }

    public function call_create_intention($data) {
        return $this->create_intention($data);
    }

    public function call_get_integration_ids_array() {
        $reflection = new \ReflectionMethod($this, 'get_integration_ids_array');
        $reflection->setAccessible(true);
        return $reflection->invoke($this);
    }

    public function get_order() {
        return $this->order;
    }

    public function get_config() {
        return $this->config;
    }
}

final class payment_test extends advanced_testcase {
    protected int $userid;
    protected int $accountid;
    protected int $instanceid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        set_config('disabled', 0, 'paygw_paymob');
        \core\plugininfo\paygw::enable_plugin('paymob', true);

        global $DB;

        $this->userid = $this->getDataGenerator()->create_user()->id;
        self::setUser(\core_user::get_user($this->userid));
        $account = payment_helper::save_payment_account((object)['name' => 'Paymob payment account', 'idnumber' => 'paymob-payment']);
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
            $this->markTestSkipped('Enrol fee plugin required for paymob payment tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 20,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    protected function createPaymentInstance(): testable_payment {
        global $DB;

        $paymentid = payment_helper::save_payment(
            $this->accountid,
            'enrol_fee',
            'fee',
            $this->instanceid,
            $this->userid,
            20.0,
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

        return new testable_payment('enrol_fee', 'fee', $this->instanceid, 'Test product');
    }

    public function test_get_user_phone_prefers_phone2_when_phone1_missing(): void {
        global $DB;

        $user = \core_user::get_user($this->userid);
        $user->phone2 = '01234567890';
        $DB->update_record('user', $user);

        $author = $this->createPaymentInstance();
        $this->assertSame('01234567890', $author->call_get_user_phone());
    }

    public function test_get_invoice_items_includes_amount_and_order_id(): void {
        $payment = $this->createPaymentInstance();
        $items = $payment->call_get_invoice_items();

        $this->assertCount(1, $items);
        $this->assertSame('Order # ' . $payment->get_order()->get_id(), $items[0]['name']);
        $this->assertSame(2000, $items[0]['amount']);
        $this->assertSame(1, $items[0]['quantity']);
    }

    public function test_get_integration_ids_array_uses_config_and_currency(): void {
        $payment = $this->createPaymentInstance();
        $ids = $payment->call_get_integration_ids_array();

        $this->assertSame([100, 200], $ids);
    }

    public function test_create_intention_handles_api_error_fields(): void {
        $payment = $this->createPaymentInstance();
        $payment->fake_response = (object)['detail' => 'Missing value'];

        $status = $payment->call_create_intention([]);
        $this->assertFalse($status['success']);
        $this->assertSame('Missing value', $status['message']);
    }

    public function test_create_intention_success_updates_order(): void {
        $payment = $this->createPaymentInstance();
        $payment->fake_response = (object)[
            'client_secret' => 'secret',
            'id' => 1234,
            'intention_detail' => (object)['amount' => 2000],
            'payment_methods' => ['card'],
        ];

        $status = $payment->create_payment();

        $this->assertTrue($status['success']);
        $this->assertSame('secret', $status['client_secret']);
        $this->assertSame(1234, $status['pm_orderid']);
        $this->assertSame(2000, $status['amount_cent']);
    }

    public function test_payment_starts_with_every_optional_setting_blank(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $stored = json_decode($DB->get_field('payment_gateways', 'config', $where), true);
        unset($stored['legacy']);
        $stored['iframe_id'] = '';
        $stored['minimum_allowed'] = '';
        $DB->set_field('payment_gateways', 'config', json_encode($stored), $where);

        $payment = $this->createPaymentInstance();
        $payment->fake_response = (object)[
            'client_secret' => 'secret',
            'id' => 1234,
            'intention_detail' => (object)['amount' => 2000],
            'payment_methods' => ['card'],
        ];
        $result = $payment->get_intention_url();

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('unifiedcheckout', $result['url']);
    }

    public function test_get_intention_url_fails_if_amount_below_minimum(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $stored = json_decode($DB->get_field('payment_gateways', 'config', $where), true);
        $stored['minimum_allowed'] = 100.0;
        $DB->set_field('payment_gateways', 'config', json_encode($stored), $where);
        $payment = $this->createPaymentInstance();

        $result = $payment->get_intention_url();
        $this->assertFalse($result['success']);
        $expectederror = get_string('low_payment', 'paygw_paymob', 100);
        $this->assertSame($expectederror, $result['error']);
    }
}
