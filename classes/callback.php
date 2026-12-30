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

/**
 * Class callback
 *
 * @package    paygw_paymob
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class callback {
    /**
     * Handle all callbacks from paymob.
     * This function will make sure of security checks first and all cleanups then it will process the
     * order and redirection.
     * @return void
     */
    public function process() {
        if (security::filter_var('REQUEST_METHOD', 'SERVER') === 'POST') {
            $this->call_webhook_action();
        } else if (security::filter_var('REQUEST_METHOD', 'SERVER') === 'GET') {
            $this->call_return_action();
        } else {
            die("invalid request " . (security::filter_var('REQUEST_METHOD', 'SERVER')));
        }
    }

    /**
     * Callback for webhook actions (POST)
     */
    protected function call_webhook_action() {
        $postdata = file_get_contents('php://input');
        $jsondata = json_decode($postdata, true);

        if (isset($jsondata['type']) && security::filter_var('hmac', 'REQUEST') && 'TRANSACTION' === $jsondata['type'] ) {
            $this->accept_webhook($jsondata);
        } else {
            $this->flash_webhook($jsondata);
        }
    }

    /**
     * Callback for webhook actions of type accept
     * @param array $jsondata
     */
    protected function accept_webhook($jsondata) {
        $cleaned = security::clean_param('', $jsondata);

        $obj  = $cleaned['obj'];
        $type = $cleaned['type'];
        if (!empty($obj['order'])) {
            $pmorderid = $obj['order']['id'];
        } else if (!empty($obj['order_id'])) {
            $pmorderid = $obj['order_id'];
        }

        if (!empty($obj['order']['merchant_order_id'])) {
            if (strpos($obj['order']['merchant_order_id'], '_') !== false) {
                $orderid = (int)substr($obj['order']['merchant_order_id'], 0, -11);
            } else {
                $orderid = (int)$obj['order']['merchant_order_id'];
            }

            $order = new order($orderid);
        } else if (isset($pmorderid)) {
            $order = order::instance_form_pm_orderid($pmorderid);
        } else {
            die("can not find order id");
        }

        $config = $order->get_gateway_config();

        $hmackey = $config->hmachidden;
        if (security::verify_hmac($hmackey, $jsondata, null, security::filter_var('hmac', 'REQUEST'))) {

            $status = utils::get_order_status($obj);

            // A repeated report, such as a second declined attempt: answer normally so Paymob does not count it as an error.
            if (!$order->verify_order_changeable(false, $status)) {
                die("Order not updated: $orderid");
            }

            $refused = $order->apply_signed_transaction($jsondata['obj'], $status);
            if ($refused !== null) {
                debugging("Paymob transaction refused for order $orderid: $refused");
                die("Order not updated: $orderid");
            }

            requester::log('order status: '. $status);

            die("Order updated: $orderid");
        } else {
            die("can not verify order: $orderid");
        }
    }

    /**
     * Callback for webhook action of type flash.
     * @param array $jsondata
     */
    protected function flash_webhook($jsondata) {
        $cleaned = security::clean_param('', $jsondata);
        $orderid = $cleaned['intention']['extras']['creation_extras']['local_order_id'];

        $order = new order($orderid);

        $orderintensionid = $order->get_intention_id();
        $orderamount      = $order->get_amount_cents();

        if ($orderintensionid != $cleaned['intention']['id']) {
            $error = "intention ID is not matched for order: $orderid, ";
            $error .= "our intention id: $orderintensionid, ";
            $error .= "their intention id: " . $cleaned['intention']['id'];
            requester::log($error);
            die("intention ID is not matched for order: $orderid");
        }

        if ($orderamount != $cleaned['intention']['intention_detail']['amount']) {
            $error = "amount is not matched for order: $orderid, ";
            $error .= "our amount: $orderamount, ";
            $error .= "their amount: " . $cleaned['intention']['intention_detail'];
            requester::log($error);
            die("intension amount are not matched for order : $orderid");
        }

        $config = $order->get_gateway_config();
        $country = utils::get_country_code($config->publickey);
        $cents = 100;
        if ('omn' == $country) {
            $cents = 1000;
        }

        if (!security::verify_hmac($config->hmachidden, $jsondata,
                    [
                        'id'     => $orderintensionid,
                        'amount' => $orderamount,
                        'cents'  => $cents,
                    ]
                )
        ) {
            requester::log("can not verify order: $orderid");
            die("can not verify order: $orderid");
        }

        if (!empty($cleaned['transaction'])) {
            $trans = $cleaned['transaction'];

            $status = utils::get_order_status($trans);
            requester::log($cleaned);
            // A repeated report, such as a second declined attempt: answer normally so Paymob does not count it as an error.
            if (!$order->verify_order_changeable(false, $status)) {
                die("Order not updated: $orderid");
            }

            if ($status === 'success') {
                $order->payment_complete();
            } else {
                $order->update_status_if_unpaid($status);
            }
            $order->add_note_from_transaction($trans);

            die("Order updated: $orderid");
        }
        requester::log('Invalid response.');
        die("Invalid response");
    }

    /**
     * Redirection action.
     */
    protected function call_return_action() {
        global $USER;

        $orderid = utils::extract_order_id(security::filter_var('merchant_order_id'));
        $paymoborder = security::filter_var('order');
        if (!empty($orderid)) {
            $order = new order($orderid);
        } else {
            $order = order::instance_form_pm_orderid($paymoborder);
        }

        $config = $order->get_gateway_config();

        if (!security::verify_hmac($config->hmachidden, $_GET)) {
            redirect(new \moodle_url('/'), get_string('verification_failed', 'paygw_paymob'), null, 'error');
            exit();
        }

        // Only the buyer returns here: merchant_order_id is not signed, so never touch another user's order.
        if ($order->get_userid() != $USER->id) {
            redirect(new \moodle_url('/'), get_string('verification_failed', 'paygw_paymob'), null, 'error');
        }

        $integrationid = security::filter_var('integration_id');
        $type          = security::filter_var('source_data_type');
        $subtype       = security::filter_var('source_data_sub_type' );
        $id            = security::filter_var('id');
        $gatewaymsg    = security::filter_var('data_message') ?? '';
        $url = $order->get_redirect_url();

        $obj = security::clean_param('', $_GET);
        $status = utils::get_order_status($obj);
        $changeable = $order->verify_order_changeable(false, $status);

        if ($status === 'success') {
            if (!$changeable) {
                redirect($url, get_string('payment_processing', 'paygw_paymob'), null, 'success');
                exit();
            }

            if ($order->get_status() !== 'success') {
                $order->update_status_if_unpaid('processing');
            }

            $msg = get_string('paymentresponse', 'paygw_paymob', $order->get_status());
            $notifytype = \core\notification::SUCCESS;

        } else if ($status !== 'failed') {

            $order->update_status_if_unpaid($status);
            $msg = get_string('paymentcancelled', 'paygw_paymob', $gatewaymsg);
            $notifytype = \core\notification::INFO;

        } else {

            $order->update_status_if_unpaid('failed');
            $msg = get_string('paymentcancelled', 'paygw_paymob', $gatewaymsg);
            $notifytype = \core\notification::ERROR;
        }

        $order->add_order_note_data($integrationid, $type, $subtype, $id, $paymoborder, $gatewaymsg);
        redirect($url, $msg, null, $notifytype);
        exit();
    }
}
