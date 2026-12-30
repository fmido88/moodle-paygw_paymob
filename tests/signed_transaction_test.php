<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace paygw_paymob;

/**
 * A confirmed transaction delivers only the order that it paid for.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\order
 */
final class signed_transaction_test extends \advanced_testcase {
    /** @var int the enrolment instance that costs 100 EGP */
    private int $itemid;

    /**
     * Setup.
     */
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        require_once($CFG->libdir . '/enrollib.php');

        $this->resetAfterTest();
        \core\plugininfo\paygw::enable_plugin('paymob', true);
        $this->redirectMessages();
        $this->setUser($this->getDataGenerator()->create_user());

        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')
            ->create_payment_account(['gateways' => 'paymob']);
        // The test gateway has no keys; the price check reads the country from them.
        $DB->set_field('payment_gateways', 'config', json_encode([
            'legacy' => 0,
            'public_key' => 'egy_pk_test_1234',
            'integration_ids_hidden' => '100:Card (Card:EGP)',
            'integration_ids' => json_encode([100]),
        ]), ['accountid' => $account->get('id'), 'gateway' => 'paymob']);

        $course = $this->getDataGenerator()->create_course();
        $this->itemid = enrol_get_plugin('fee')->add_instance($course, [
            'customint1' => $account->get('id'),
            'cost'       => 100,
            'currency'   => 'EGP',
            'roleid'     => $DB->get_field('role', 'id', ['shortname' => 'student']),
        ]);
    }

    /**
     * Create an unpaid order of the current user.
     * @return order
     */
    private function create_order(): order {
        global $DB, $USER;

        return new order($DB->insert_record('paygw_paymob_orders', (object)[
            'itemid'       => $this->itemid,
            'component'    => 'enrol_fee',
            'paymentarea'  => 'fee',
            'userid'       => $USER->id,
            'status'       => 'intended',
            'timecreated'  => time(),
            'timemodified' => time(),
        ]));
    }

    /**
     * Data of a successful transaction.
     * @param array $change values to change
     * @return array
     */
    private function transaction(array $change = []): array {
        return $change + [
            'id' => 555,
            'order' => ['id' => 300],
            'amount_cents' => 10000,
            'currency' => 'EGP',
            'created_at' => '2026-12-29T10:00:00.000000',
            'integration_id' => 100,
            'source_data' => ['type' => 'card', 'sub_type' => 'visa'],
        ];
    }

    /**
     * Test full payment is delivered.
     */
    public function test_full_payment_is_delivered(): void {
        $order = $this->create_order();
        $this->assertNull($order->apply_signed_transaction($this->transaction(), 'success'));
        $this->assertSame('success', $order->get_status());
    }

    /**
     * Test underpayment is not delivered.
     */
    public function test_underpayment_is_not_delivered(): void {
        global $DB;
        $order = $this->create_order();
        $this->assertNotNull($order->apply_signed_transaction($this->transaction(['amount_cents' => 100]), 'success'));
        $this->assertNotNull($order->apply_signed_transaction($this->transaction(['currency' => 'USD']), 'success'));
        $this->assertSame(0, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * Test one payment cannot pay two orders.
     */
    public function test_one_payment_cannot_pay_two_orders(): void {
        global $DB;
        $paid = $this->create_order();
        $other = $this->create_order();
        $this->assertNull($paid->apply_signed_transaction($this->transaction(), 'success'));

        foreach (['success', 'refunded', 'failed'] as $status) {
            $this->assertNotNull($other->apply_signed_transaction($this->transaction(), $status));
        }
        // Another transaction id of the same paymob order is refused too.
        $this->assertNotNull($other->apply_signed_transaction($this->transaction(['id' => 556]), 'success'));
        $this->assertSame('intended', $other->get_status());
        $this->assertSame(1, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * Test refund of the same order.
     */
    public function test_refund_of_the_same_order(): void {
        $order = $this->create_order();
        $order->apply_signed_transaction($this->transaction(), 'success');
        $this->assertNull($order->apply_signed_transaction($this->transaction(['id' => 600]), 'refunded'));
        $this->assertSame('refunded', $order->get_status());
    }

    /**
     * A mobile wallet can report "pending" or a declined attempt first, and confirm the payment later.
     */
    public function test_paid_after_pending_and_failed_is_delivered(): void {
        global $DB;
        foreach (['pending', 'failed'] as $i => $first) {
            $order = $this->create_order();
            $id = ['order' => ['id' => 300 + $i]];
            $this->assertNull($order->apply_signed_transaction($this->transaction($id + ['id' => 700 + $i]), $first));
            // The same report again changes nothing.
            $this->assertFalse($order->verify_order_changeable(false, $first));
            $this->assertTrue($order->verify_order_changeable(false, 'success'));
            $this->assertNull($order->apply_signed_transaction($this->transaction($id + ['id' => 800 + $i]), 'success'));
            $this->assertSame('success', $order->get_status());
            // A late report does not take a paid order back.
            $this->assertFalse($order->verify_order_changeable(false, $first));
        }
        $this->assertSame(2, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * Digits moved between two signed values keep the same hmac, and must still be refused.
     */
    public function test_moved_digits_are_refused(): void {
        global $DB;
        $order = $this->create_order();
        $signed = $this->transaction(['amount_cents' => 100, 'owner' => 9, 'pending' => false, 'success' => true]);
        $flags = [
            'error_occured', 'has_parent_transaction', 'is_3d_secure', 'is_auth', 'is_capture',
            'is_refunded', 'is_standalone_payment', 'is_voided',
        ];
        foreach ($flags as $flag) {
            $signed[$flag] = false;
        }
        $signed['source_data']['pan'] = '1234';

        $moved = [
            // Amount and time: 100 + 2026-... read as 1002026 + -...
            ['amount_cents' => '1002026', 'created_at' => substr($signed['created_at'], 4)],
            // Transaction id and integration id: 555 + 100 read as 5551 + 00.
            ['id' => '5551', 'integration_id' => '00'],
        ];
        $key = 'secretkey';
        $hmac = $this->sign($signed, $key);
        foreach ($moved as $change) {
            $forged = array_replace($signed, $change);
            $this->assertTrue(security::verify_hmac($key, ['obj' => $forged], null, $hmac));
            $this->assertNotNull($order->apply_signed_transaction($forged, 'success'));
        }
        $this->assertSame(0, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * The hmac of a transaction, as Paymob calculates it.
     * @param array $obj
     * @param string $key
     * @return string
     */
    private function sign(array $obj, string $key): string {
        $text = '';
        $names = [
            'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id',
            'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order', 'owner', 'pending',
        ];
        foreach ($names as $name) {
            $value = $name === 'order' ? $obj['order']['id'] : $obj[$name];
            $text .= is_bool($value) ? utils::bool_to_string($value) : $value;
        }
        $text .= $obj['source_data']['pan'] . $obj['source_data']['sub_type'] . $obj['source_data']['type'];
        return hash_hmac('sha512', $text . utils::bool_to_string($obj['success']), $key);
    }

    /**
     * Test hmac with empty key is refused.
     */
    public function test_hmac_with_empty_key_is_refused(): void {
        $this->assertFalse(security::verify_hmac('', ['obj' => []], null, hash_hmac('sha512', '', '')));
    }
}
