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
 * Test file for the Paymob gateway.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace paygw_paymob;

defined('MOODLE_INTERNAL') || die();

use advanced_testcase;
use core_payment\helper as payment_helper;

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

/**
 * Tests: payment test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\payment
 */
final class payment_test extends advanced_testcase {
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
        self::setUser(\core_user::get_user($this->userid));
        $account = payment_helper::save_payment_account((object)[
            'name' => 'Paymob payment account',
            'idnumber' => 'paymob-payment',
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
            $this->markTestSkipped('Enrol fee plugin required for paymob payment tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 20,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    /**
     * Create payment instance.
     */
    protected function create_payment_instance(): testable_payment {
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

    /**
     * Test get user phone prefers phone2 when phone1 missing.
     */
    public function test_get_user_phone_prefers_phone2_when_phone1_missing(): void {
        global $DB;

        $user = \core_user::get_user($this->userid);
        $user->phone2 = '01234567890';
        $DB->update_record('user', $user);

        $author = $this->create_payment_instance();
        $this->assertSame('01234567890', $author->call_get_user_phone());
    }

    /**
     * Test get invoice items includes amount and order id.
     */
    public function test_get_invoice_items_includes_amount_and_order_id(): void {
        $payment = $this->create_payment_instance();
        $items = $payment->call_get_invoice_items();

        $this->assertCount(1, $items);
        $this->assertSame('Order # ' . $payment->get_order()->get_id(), $items[0]['name']);
        $this->assertSame(2000, $items[0]['amount']);
        $this->assertSame(1, $items[0]['quantity']);
    }

    /**
     * Test get integration ids array uses config and currency.
     */
    public function test_get_integration_ids_array_uses_config_and_currency(): void {
        $payment = $this->create_payment_instance();
        $ids = $payment->call_get_integration_ids_array();

        $this->assertSame([100, 200], $ids);
    }

    /**
     * Test create intention handles api error fields.
     */
    public function test_create_intention_handles_api_error_fields(): void {
        $payment = $this->create_payment_instance();
        $payment->fakeresponse = (object)['detail' => 'Missing value'];

        $status = $payment->call_create_intention([]);
        $this->assertFalse($status['success']);
        $this->assertSame('Missing value', $status['message']);
    }

    /**
     * Test create intention success updates order.
     */
    public function test_create_intention_success_updates_order(): void {
        $payment = $this->create_payment_instance();
        $payment->fakeresponse = (object)[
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

    /**
     * Test payment starts with every optional setting blank.
     */
    public function test_payment_starts_with_every_optional_setting_blank(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $stored = json_decode($DB->get_field('payment_gateways', 'config', $where), true);
        unset($stored['legacy']);
        $stored['iframe_id'] = '';
        $stored['minimum_allowed'] = '';
        $DB->set_field('payment_gateways', 'config', json_encode($stored), $where);

        $payment = $this->create_payment_instance();
        $payment->fakeresponse = (object)[
            'client_secret' => 'secret',
            'id' => 1234,
            'intention_detail' => (object)['amount' => 2000],
            'payment_methods' => ['card'],
        ];
        $result = $payment->get_intention_url();

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('unifiedcheckout', $result['url']);
    }

    /**
     * Test get intention url fails if amount below minimum.
     */
    public function test_get_intention_url_fails_if_amount_below_minimum(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $stored = json_decode($DB->get_field('payment_gateways', 'config', $where), true);
        $stored['minimum_allowed'] = 100.0;
        $DB->set_field('payment_gateways', 'config', json_encode($stored), $where);
        $payment = $this->create_payment_instance();

        $result = $payment->get_intention_url();
        $this->assertFalse($result['success']);
        $expectederror = get_string('low_payment', 'paygw_paymob', 100);
        $this->assertSame($expectederror, $result['error']);
    }
}
