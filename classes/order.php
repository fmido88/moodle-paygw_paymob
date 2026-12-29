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

use core\lock\lock_config;
use core_payment\local\entities\payable;
use core_payment\helper;

/**
 * Class order
 *
 * @package    paygw_paymob
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class order {
    /**
     * The order id
     * @var int
     */
    protected $id;
    /**
     * @var int
     */
    protected $itemid;
    /**
     * @var string
     */
    protected $component;
    /**
     * @var string
     */
    protected $paymentarea;
    /**
     * @var float
     */
    protected $rawcost;
    /**
     * @var float
     */
    protected $cost;
    /**
     * @var string
     */
    protected $currency;
    /**
     * The order status
     * @var string
     */
    protected $status;
    /**
     * @var int
     */
    public $timecreated;
    /**
     * @var int
     */
    protected $timemodified;
    /**
     * The payment id in the payments table.
     * @var int
     */
    protected $paymentid;
    /**
     * @var string
     */
    protected $paymoborderid;
    /**
     * @var payable
     */
    protected $payable;
    /**
     * @var \moodle_url
     */
    protected $successurl;
    /**
     * @var int
     */
    protected $userid;
    /**
     * The database table name
     */
    protected const TABLENAME = 'paygw_paymob_orders';

    /**
     * Create a class to manage an order locally
     * @param int $orderid
     */
    public function __construct($orderid) {
        global $DB;
        $this->id = $orderid;
        $record = $DB->get_record(self::TABLENAME, ['id' => $orderid], '*', MUST_EXIST);

        foreach ($record as $key => $value) {
            if ($key == 'pm_orderid') {
                $key = 'paymoborderid';
            } else if ($key == 'payment_id') {
                $key = 'paymentid';
            }

            if (property_exists($this, $key) && !empty($value)) {
                $this->$key = $value;
            }
        }

        try {
            $this->payable = helper::get_payable($this->component, $this->paymentarea, $this->itemid);

            $this->rawcost = $this->payable->get_amount();
            $this->currency = $this->payable->get_currency();

        } catch (\dml_missing_record_exception $e) {
            if (!empty($this->paymentid)) {
                $paymentrecord = $DB->get_record('payments', ['id' => $this->paymentid], '*', MUST_EXIST);
                $this->rawcost = $paymentrecord->amount;
                $this->currency = $paymentrecord->currency;
            } else {
                throw $e;
            }
        }

        $surcharge = helper::get_gateway_surcharge('paymob');
        $this->cost = helper::get_rounded_cost($this->rawcost, $this->currency, $surcharge);
    }

    /**
     * Set the paymob order id (intention id)
     * @param string $orderid
     * @param bool $updaterecord
     */
    public function set_pm_orderid($orderid, $updaterecord = true) {
        $this->paymoborderid = $orderid;
        if ($updaterecord) {
            $this->update_record();
        }
    }

    /**
     * Set the payment id
     * @param int $id
     * @param bool $updaterecord
     */
    public function set_paymentid($id, $updaterecord = true) {
        $this->paymentid = $id;
        if ($updaterecord) {
            $this->update_record();
        }
    }

    /**
     * Update the order status
     * @param string $status
     * @param bool $updaterecord
     */
    public function update_status($status, $updaterecord = true) {
        $this->status = $status;
        if ($updaterecord) {
            $this->update_record();
        }
    }

    /**
     * Get the local (merchant) order id
     * which is the same as the table
     * @return int
     */
    public function get_id() {
        return $this->id;
    }
    /**
     * Get paymob orderid.
     * @return int|null
     */
    public function get_pm_orderid() {
        if (empty($this->paymoborderid)) {
            return null;
        } else if (is_number($this->paymoborderid)) {
            return (int)$this->paymoborderid;
        }
        $notes = $this->get_order_notes();
        if (empty($notes)) {
            return null;
        }
        return reset($notes)->paymobid;
    }
    /**
     * Return the intention id.
     * @return string|null
     */
    public function get_intention_id() {
        if (empty($this->paymoborderid)) {
            return null;
        }
        if (!is_number($this->paymoborderid)) {
            $parts = explode('_', $this->paymoborderid);
            if (count($parts) >= 3) {
                return $this->paymoborderid;
            }
        }
        return null;
    }

    /**
     * Get the transaction id
     * There may be many transactions for one order
     * @param int $return -1 the parent transaction, 1 last one, 0 array of all
     * @return int|array[int]|null
     */
    public function get_transaction_id($return = -1) {
        $notes = $this->get_order_notes();
        if (empty($notes)) {
            return null;
        }
        if ($return < 0) {
            return array_pop($notes)->transid;
        } else if ($return > 0) {
            return reset($notes)->transid;
        }
        $ids = [];
        foreach ($notes as $note) {
            $ids[] = $note->transid;
        }
        return $ids;
    }
    /**
     * Return the id of the user.
     * @return int
     */
    public function get_userid() {
        return $this->userid;
    }
    /**
     * Get the user object
     * @return \stdClass
     */
    public function get_user() {
        return \core_user::get_user($this->userid);
    }
    /**
     * Get the currency of this transaction
     * @return string
     */
    public function get_currency() {
        return $this->currency;
    }

    /**
     * Get the cost after adding the surcharge
     * @return float
     */
    public function get_cost() {
        return $this->cost;
    }

    /**
     * Get the raw cost without surcharge.
     * @return float
     */
    public function get_raw_cost() {
        return $this->rawcost;
    }
    /**
     * Get the amount in cents
     * @return float
     */
    public function get_amount_cents() {
        $islegacy = !empty($this->get_gateway_config()->legacy);
        if ($islegacy) {
            $country = 'egy';
        } else {
            $country = utils::get_country_code($this->get_gateway_config()->public_key);
        }

        if ($country == 'omn') {
            $cents = 1000;
        } else {
            $cents = 100;
        }

        return (int)round($this->cost * $cents);
    }
    /**
     * Get the component
     * @return string
     */
    public function get_component() {
        return $this->component;
    }

    /**
     * Get the payment account id for this item
     * @return int
     */
    public function get_account_id() {
        global $DB;
        if (isset($this->payable)) {
            return $this->payable->get_account_id();
        }

        if (!empty($this->paymentid)) {
            return (int)$DB->get_field('payments', 'accountid', ['id' => $this->paymentid]);
        }

        return 0;
    }

    /**
     * Get paymentarea
     * @return string
     */
    public function get_paymentarea() {
        return $this->paymentarea;
    }

    /**
     * Return the itemid
     * @return int
     */
    public function get_itemid() {
        return $this->itemid;
    }

    /**
     * Return the order status.
     */
    public function get_status() {
        return $this->status;
    }

    /**
     * Get the payment configurations
     * @return \stdClass
     */
    public function get_gateway_config() {
        $config = (object)helper::get_gateway_configuration($this->component,
                                                            $this->paymentarea,
                                                            $this->itemid,
                                                            'paymob');
        $config->integration_ids = json_decode($config->integration_ids);

        return $config;
    }

    /**
     * Get redirect url
     * @return \moodle_url
     */
    public function get_redirect_url() {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        if (!empty($this->successurl)) {
            return $this->successurl;
        }
        // Find redirection.
        $url = new \moodle_url('/');
        // Method only exists in 3.11+.
        if (method_exists('\core_payment\helper', 'get_success_url')) {
            $url = helper::get_success_url($this->component, $this->paymentarea, $this->itemid);
        } else if (($this->component == 'enrol_fee' && $this->paymentarea == 'fee')
                || ($this->component == 'enrol_wallet' && $this->paymentarea == 'enrol')) {
            $enrol = explode('_', $this->component, 2)[1];
            $courseid = $DB->get_field('enrol', 'courseid', ['enrol' => $enrol, 'id' => $this->itemid]);
            if (!empty($courseid)) {
                $url = course_get_url($courseid);
            }
        }
        $this->successurl = $url;
        return $this->successurl;
    }
    /**
     * Verify than we can change the order status
     * @param bool $throw throw error on fail
     * @param string $status callback status
     * @return bool
     */
    public function verify_order_changeable($throw = true, $status = '') {

        // Success only change when void or refund the transaction.
        if (!empty($status)) {
            if ($this->status != $status && in_array($status, ['void', 'voided', 'refund', 'refunded'])) {
                return true;
            }
        }

        // Don't change success, voided or refunded.
        $changeable = ['pending', 'failed', 'on-hold', 'intended', 'processing'];
        if (!in_array($this->status, $changeable) || $this->status == $status) {
            if ($throw) {
                if ($status === 'success') {
                    die("Cannot change order status from $this->status .' to '. $status");
                }
                throw new \moodle_exception('order_unchangeable', 'paygw_paymob', '', $this->status .' to '. $status);
            }
            return false;
        }
        return true;
    }

    /**
     * Run a callback while no other request can change this order.
     * The status and the payment id are loaded again first: another request may have changed them.
     * @param callable $callback
     */
    private function run_locked(callable $callback) {
        global $DB;

        $lock = lock_config::get_lock_factory('paygw_paymob')->get_lock('order_' . $this->id, 30);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }

        try {
            $record = $DB->get_record(self::TABLENAME, ['id' => $this->id], 'id, status, payment_id', MUST_EXIST);
            $this->status = $record->status;
            $this->paymentid = $record->payment_id;
            $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Is the order paid and delivered? It stays so after a refund: it must not be delivered again.
     * @return bool
     */
    public function is_paid() {
        $statuses = ['success', 'void', 'voided', 'refund', 'refunded'];
        return in_array($this->status, $statuses) && !empty($this->paymentid);
    }

    /**
     * Update the status, but never change a paid order back to an unpaid one: the return page and the webhook come at
     * nearly the same time, and an order that looks unpaid again would be delivered twice.
     * @param string $status
     */
    public function update_status_if_unpaid($status) {
        $this->run_locked(function () use ($status) {
            if (!$this->is_paid() || in_array($status, ['void', 'voided', 'refund', 'refunded'])) {
                $this->update_status($status);
            }
        });
    }

    /**
     * Apply a transaction from a webhook whose hmac was verified.
     * The hmac does not sign merchant_order_id, so nothing proves that the transaction belongs to this order:
     * a transaction of another order is refused, and so is a payment smaller than the price of this order.
     * The signed values are joined without separators, so their form is checked too.
     * @param array $raw the transaction data as received, before any cleaning
     * @param string $status the status of the transaction
     * @return ?string why the transaction was refused, or null if it was applied
     */
    public function apply_signed_transaction(array $raw, string $status): ?string {
        if (!security::is_unambiguous($raw, $this->get_integration_ids_configured())) {
            $this->alert_admins($raw, 'unexpected form of the signed values');
            return 'unexpected form of the signed values';
        }
        $obj = security::clean_param('', $raw);

        $pmorderid = (string)($obj['order']['id'] ?? $obj['order_id'] ?? '');
        $transid = (string)($obj['id'] ?? '');
        if ($pmorderid === '' || $transid === '') {
            return 'missing transaction data';
        }

        // Two requests must not use the same payment for two orders at once.
        $lock = lock_config::get_lock_factory('paygw_paymob')->get_lock('transaction_' . $transid, 30);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }

        try {
            if ($this->is_used_elsewhere($transid, $pmorderid, $status === 'success')) {
                return 'this transaction belongs to another order';
            }

            if ($status === 'success') {
                $paid = (int)($obj['amount_cents'] ?? 0);
                $currency = (string)($obj['currency'] ?? '');
                if ($paid < $this->get_amount_cents() || strcasecmp($currency, $this->currency) !== 0) {
                    // Keep it in the orders report: the price may have changed after the buyer started to pay.
                    $obj['data_message'] = "Not delivered: paid $paid cents $currency, expected "
                        . $this->get_amount_cents() . " cents {$this->currency}";
                    $this->add_note_from_transaction($obj);
                    $this->alert_admins($raw, $obj['data_message']);
                    return 'the amount or currency does not match the order';
                }
                $this->payment_complete();
            } else {
                $this->update_status_if_unpaid($status);
                notifications::notify($this, $status);
            }

            $this->add_note_from_transaction($obj);
        } finally {
            $lock->release();
        }

        return null;
    }

    /**
     * All integration ids that the gateway account knows.
     * @return string[]
     */
    private function get_integration_ids_configured(): array {
        $ids = [];
        foreach (explode(',', $this->get_gateway_config()->integration_ids_hidden ?? '') as $entry) {
            $ids[] = trim(explode(':', $entry)[0]);
        }
        return $ids;
    }

    /**
     * Tell the admins that a confirmation was refused: the buyer may have paid and received nothing.
     * @param array $raw the transaction data as received
     * @param string $reason
     */
    private function alert_admins(array $raw, string $reason): void {
        $a = (object)[
            'orderid' => $this->id,
            'transid' => clean_param((string)($raw['id'] ?? ''), PARAM_ALPHANUMEXT),
            'reason'  => clean_param($reason, PARAM_TEXT),
        ];
        foreach (get_admins() as $admin) {
            $message = new \core\message\message();
            $message->component         = 'moodle';
            $message->name              = 'errors';
            $message->userfrom          = \core_user::get_noreply_user();
            $message->userto            = $admin;
            $message->subject           = get_string('refused_subject', 'paygw_paymob', $a);
            $message->fullmessage       = get_string('refused_message', 'paygw_paymob', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml   = '';
            $message->smallmessage      = $message->subject;
            $message->notification      = 1;
            message_send($message);
        }
    }

    /**
     * Is this transaction, or its paymob order, already recorded on another order?
     * @param string $transid
     * @param string $pmorderid
     * @param bool $paidonly only look at paid orders
     * @return bool
     */
    private function is_used_elsewhere(string $transid, string $pmorderid, bool $paidonly): bool {
        global $DB;

        $paid = $paidonly ? ' AND o.payment_id IS NOT NULL' : '';
        $sql = "SELECT n.id
                  FROM {paygw_paymob_order_notes} n
                  JOIN {paygw_paymob_orders} o ON o.id = n.orderid
                 WHERE n.orderid <> :orderid AND (n.transid = :transid OR n.paymobid = :pmorderid) $paid";
        $params = ['orderid' => $this->id, 'transid' => $transid, 'pmorderid' => $pmorderid];
        if ($DB->record_exists_sql($sql, $params)) {
            return true;
        }

        $sql = "SELECT o.id FROM {paygw_paymob_orders} o WHERE o.id <> :orderid AND o.pm_orderid = :pmorderid $paid";
        return $DB->record_exists_sql($sql, ['orderid' => $this->id, 'pmorderid' => $pmorderid]);
    }

    /**
     * Save the payment and process the order
     * This will automatically update the record.
     * An order is delivered once, even if the confirmation of the payment is received many times.
     */
    public function payment_complete() {
        $this->run_locked(function () {
            if ($this->is_paid()) {
                requester::log('order already delivered');
                return;
            }
            $this->save_and_deliver();
        });
    }

    /**
     * Save the payment and deliver the order. Must be called from payment_complete() only, which holds the lock.
     */
    private function save_and_deliver() {
        $paymentid = helper::save_payment($this->get_account_id(),
                                $this->component,
                                $this->paymentarea,
                                $this->itemid,
                                $this->userid,
                                $this->cost,
                                $this->currency,
                                'paymob');

        $this->update_status('success', false);
        $this->set_paymentid($paymentid);

        helper::deliver_order($this->component,
                              $this->paymentarea,
                              $this->itemid,
                              $paymentid,
                              $this->userid);

        requester::log('order delivered');
        // Notify user.
        notifications::notify($this, 'success');

        requester::log('order notified');
    }

    /**
     * Add notes for the current order for logging purpose
     * @param int $integrationid the payment integration id used
     * @param string $type The type of integration (card, wallet, ..)
     * @param string $subtype The subtype (mastercard, visa, ...)
     * @param int $transid The transaction id
     * @param int $paymobid Paymob order id
     * @param string $extra The data message received (Approved, Declined, ...)
     * @return int
     */
    public function add_order_note_data($integrationid, $type, $subtype, $transid, $paymobid, $extra = '') {
        global $DB, $OUTPUT;

        $data = [
            'orderid'       => $this->id,
            'integrationid' => $integrationid,
            'type'          => $type,
            'subtype'       => $subtype,
            'transid'       => $transid,
            'paymobid'      => $paymobid,
            'extra'         => $extra,
            'timecreated'   => time(),
        ];
        return $DB->insert_record('paygw_paymob_order_notes', $data);
    }

    /**
     * Same as add_order_note_data but only pass the array of transaction
     * data
     * @param array $obj
     * @return int
     */
    public function add_note_from_transaction($obj) {
        $obj = (array)$obj;
        $obj['source_data'] = (array)$obj['source_data'];
        $obj['order'] = (array)$obj['order'];

        $integrationid = $obj['integration_id'];
        $type          = $obj['source_data']['type'];
        $subtype       = $obj['source_data']['sub_type'];
        $transid       = $obj['id'];
        $paymobid      = $obj['order']['id'];
        $extra         = $obj['data_message'] ?? $obj['message'] ?? '';
        return $this->add_order_note_data($integrationid, $type, $subtype, $transid, $paymobid, $extra);
    }
    /**
     * Get all notes for this order
     * @return array[\stdClass]
     */
    public function get_order_notes() {
        global $DB;
        return $DB->get_records('paygw_paymob_order_notes', ['orderid' => $this->id], 'id DESC');
    }

    /**
     * Get all orders notes and append to each note a property 'html'
     * which is the formatted note
     * @return array[\stdClass]
     */
    public function get_order_notes_html() {
        global $OUTPUT;
        $notes = $this->get_order_notes();
        $url = utils::get_api_url($this->get_gateway_config()->public_key ?? '');
        foreach ($notes as $note) {
            $tempdata = [
                'integrationid'   => $note->integrationid,
                'type'            => $note->type,
                'subtype'         => $note->subtype,
                'transaction'     => $note->transid,
                'paymobid'        => $note->paymobid,
                'responsemessage' => $note->extra ?? '',
                'url'             => $url,
            ];
            $note->html = $OUTPUT->render_from_template('paygw_paymob/order_note', $tempdata);
        }
        return $notes;
    }
    /**
     * Update the data base record.
     */
    protected function update_record() {
        global $DB;

        $this->timemodified = time();
        $record = [
            'id'           => $this->id,
            'payment_id'   => $this->paymentid ?? null,
            'pm_orderid'   => $this->paymoborderid ?? null,
            'status'       => $this->status,
            'timemodified' => time(),
        ];
        $DB->update_record(self::TABLENAME, (object)$record);
    }
    /**
     * Create a new order.
     * @param string $component
     * @param string $paymentarea
     * @param string $itemid
     */
    public static function created_order($component, $paymentarea, $itemid) {
        global $USER, $DB;
        // Try to get an order with the same data in the last 15 min.
        $data = [
            'itemid'       => $itemid,
            'component'    => $component,
            'paymentarea'  => $paymentarea,
            'userid'       => $USER->id,
            'status'       => 'new',
            'timetocheck'  => time() - 15 * MINSECS,
        ];
        $select = "itemid = :itemid AND component = :component AND paymentarea = :paymentarea";
        $select .= " AND userid = :userid AND status = :status AND timecreated >= :timetocheck";
        $records = $DB->get_records_select(self::TABLENAME, $select, $data, 'timecreated DESC', 'id', 0, 1);
        if (!empty($records)) {
            return new order(reset($records)->id);
        }

        // Create a new one.
        unset($data['timetocheck']);
        $data['timecreated'] = $data['timemodified'] = time();
        $orderid = $DB->insert_record(self::TABLENAME, (object)$data);
        return new order($orderid);
    }

    /**
     * Make instance of order management class by passing the paymob
     * order id.
     * @param int $pmorderid
     * @return order
     */
    public static function instance_form_pm_orderid($pmorderid) {
        global $DB;

        if ($record = $DB->get_record(self::TABLENAME, ['pm_orderid' => $pmorderid], 'id')) {
            return new order($record->id);
        } else {
            $notes = $DB->get_records('paygw_paymob_order_notes', ['paymobid' => $pmorderid], 'id DESC', 'id, orderid', 0, 1);
            if (!empty($notes)) {
                return new order(reset($notes)->orderid);
            }
        }
        throw new \dml_missing_record_exception(self::TABLENAME,
                                               'SELECT * FROM {'.self::TABLENAME.'} WHERE pm_orderid = :pmorderid',
                                               ['pmorderid' => $pmorderid]);
    }
    /**
     * Get all orders
     * @param int $from
     * @param int $to
     * @return array[order]
     */
    public static function get_orders($from = 0, $to = 0) {
        global $DB;
        $select = "1=1";
        $params = [];
        if ($from > 0) {
            $select .= " AND timecreated >= :fromtime";
            $params['fromtime'] = $from;
        }
        if ($to > 0) {
            $select .= " AND timecreated <= :totime";
            $params['totime'] = $to;
        }
        $records = $DB->get_records_select(self::TABLENAME, $select, $params, '', 'id');
        $orders = [];
        foreach ($records as $record) {
            $orders[$record->id] = new order($record->id);
        }
        return $orders;
    }
}
