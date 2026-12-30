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

use core_payment\helper;

/**
 * A payment is delivered once, however many times its confirmation is received.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\order
 */
final class repeated_confirmation_test extends \advanced_testcase {
    /**
     * Create an unpaid order of a new user for a course that costs 100.
     * @return int the order id
     */
    private function create_order(): int {
        global $CFG, $DB;
        require_once($CFG->libdir . '/enrollib.php');

        $this->resetAfterTest();
        // Before Moodle 5.0 a disabled gateway cannot send its messages.
        \core\plugininfo\paygw::enable_plugin('paymob', true);
        $this->redirectMessages();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')
            ->create_payment_account(['gateways' => 'paymob']);
        $course = $this->getDataGenerator()->create_course();
        $itemid = enrol_get_plugin('fee')->add_instance($course, [
            'customint1' => $account->get('id'),
            'cost'       => 100,
            'currency'   => 'EGP',
            'roleid'     => $DB->get_field('role', 'id', ['shortname' => 'student']),
        ]);

        return $DB->insert_record('paygw_paymob_orders', (object)[
            'itemid'       => $itemid,
            'component'    => 'enrol_fee',
            'paymentarea'  => 'fee',
            'userid'       => $user->id,
            'status'       => 'pending',
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Two requests load the unpaid order, then both confirm the payment.
     */
    public function test_delivered_once(): void {
        global $DB;
        $orderid = $this->create_order();

        $first = new order($orderid);
        $second = new order($orderid);
        $first->payment_complete();
        $second->payment_complete();

        $this->assertSame('success', $second->get_status());
        $this->assertEquals(1, $DB->count_records('payments', ['gateway' => 'paymob']));
        $this->assertEquals('success', $DB->get_field('paygw_paymob_orders', 'status', ['id' => $orderid]));

        // The confirmation is received again later.
        (new order($orderid))->payment_complete();
        $this->assertEquals(1, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * The return page loaded the order before the webhook paid it: it does not make the order look unpaid again.
     */
    public function test_return_page_keeps_paid_order(): void {
        global $DB;
        $orderid = $this->create_order();

        $returnpage = new order($orderid);
        (new order($orderid))->payment_complete();
        $paymentid = $DB->get_field('paygw_paymob_orders', 'payment_id', ['id' => $orderid]);

        foreach (['processing', 'failed'] as $status) {
            $returnpage->update_status_if_unpaid($status);
            $record = $DB->get_record('paygw_paymob_orders', ['id' => $orderid]);
            $this->assertEquals('success', $record->status);
            $this->assertEquals($paymentid, $record->payment_id);
        }

        // A refund is still recorded, and the order is not delivered again after it.
        $returnpage->update_status_if_unpaid('refunded');
        $this->assertEquals('refunded', $DB->get_field('paygw_paymob_orders', 'status', ['id' => $orderid]));
        (new order($orderid))->payment_complete();
        $this->assertEquals(1, $DB->count_records('payments', ['gateway' => 'paymob']));
    }

    /**
     * The status of an unpaid order changes as usual.
     */
    public function test_unpaid_order_status(): void {
        $order = new order($this->create_order());
        $order->update_status_if_unpaid('processing');
        $this->assertSame('processing', $order->get_status());
        $order->update_status_if_unpaid('failed');
        $this->assertSame('failed', $order->get_status());
    }
}
