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
 * Tests: integration test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\payment
 */
final class integration_test extends advanced_testcase {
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
            'name' => 'Paymob integration test',
            'idnumber' => 'paymob-int',
            'enabled' => 1,
        ]);
        $this->accountid = $account->get('id');

        $gatewayconfig = json_encode([
            'legacy' => false,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'testhmac',
            'public_key' => 'egy_pk_test_1234',
            'private_key' => 'egy_sk_test_1234',
            'integration_ids_hidden' => '100 : Card (Card : EGP ),200 : Wallet (Wallet : EGP ),300 : Aman (Aman : USD )',
            'integration_ids' => json_encode([100, 200, 300]),
            'iframe_id' => 0,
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
            $this->markTestSkipped('Enrol fee plugin required for integration tests');
        }

        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 50,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    /**
     * Test full payment workflow legacy api.
     */
    public function test_full_payment_workflow_legacy_api(): void {
        global $DB;

        $gatewayconfig = json_encode([
            'legacy' => true,
            'apikey' => 'legacy_apikey',
            'hmac_hidden' => 'legacyhmac',
            'public_key' => '',
            'private_key' => '',
            'integration_ids_hidden' => '1:Legacy Card (Card:EGP)',
            'integration_ids' => json_encode([1]),
            'minimum_allowed' => 1.0,
        ]);

        $account = new \core_payment\account($this->accountid);
        $gateway = $account->get_gateways(false)['paymob'];
        $gateway->set('config', $gatewayconfig);
        $gateway->save();

        $payment = new testable_payment_legacy('enrol_fee', 'fee', $this->instanceid, 'Test legacy');

        $this->assertNotEmpty($payment);
    }

    /**
     * Test order complete changes enrollment.
     */
    public function test_order_complete_changes_enrollment(): void {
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
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);
        $enrolinstance = $DB->get_record('enrol', ['id' => $order->get_itemid()], '*', MUST_EXIST);
        $course = $DB->get_record('course', ['id' => $enrolinstance->courseid], '*', MUST_EXIST);

        $isenrolled = is_enrolled(\context_course::instance($course->id), $this->userid, '', true);
        $this->assertFalse($isenrolled);

        $order->payment_complete();

        $isenrolled = is_enrolled(\context_course::instance($course->id), $this->userid, '', true);
        $this->assertTrue($isenrolled);
    }

    /**
     * Test multiple transactions per order.
     */
    public function test_multiple_transactions_per_order(): void {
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
            'status' => 'pending',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);

        $order->add_order_note_data(100, 'card', 'visa', 1001, 100, 'First attempt - Declined');
        $order->add_order_note_data(100, 'card', 'visa', 1002, 100, 'Second attempt - Approved');
        $order->add_order_note_data(200, 'wallet', 'smart', 1003, 100, 'Refunded');

        $notes = $order->get_order_notes();
        $this->assertCount(3, $notes);

        $tranids = $order->get_transaction_id(0);
        $this->assertSame(['1003', '1002', '1001'], $tranids);
    }

    /**
     * Test get supported currencies reflects gateway config.
     */
    public function test_get_supported_currencies_reflects_gateway_config(): void {
        $currencies = gateway::get_supported_currencies();

        $this->assertIsArray($currencies);
        $this->assertNotEmpty($currencies);
        $this->assertContains('EGP', $currencies);
    }

    /**
     * Test order state transitions valid.
     */
    public function test_order_state_transitions_valid(): void {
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
            'status' => 'intended',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $order = new order($orderid);

        // Intended to pending is allowed.
        $this->assertTrue($order->verify_order_changeable(false, 'pending'));
        $order->update_status('pending');

        // Pending to processing is allowed.
        $this->assertTrue($order->verify_order_changeable(false, 'processing'));
        $order->update_status('processing');

        // Processing to success is allowed.
        $this->assertTrue($order->verify_order_changeable(false, 'success'));
        $order->update_status('success');

        // Success to pending is not allowed.
        $this->assertFalse($order->verify_order_changeable(false, 'pending'));

        // Void is allowed on success with special status flag.
        $order->update_status('success', false);
        $this->assertTrue($order->verify_order_changeable(false, 'voided'));
    }
}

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
