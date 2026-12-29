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

use moodle_url;
use stdClass;

/**
 * Class payment
 *
 * @package    paygw_paymob
 * @copyright  2024 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class payment extends requester {
    /**
     * The cost in cents
     * @var int
     */
    protected $amountcents;
    /**
     * The billing data
     * @var array
     */
    protected $billing;
    /**
     * The order object
     * @var order
     */
    protected $order;
    /**
     * The gateway configuration
     * @var config
     */
    protected config $config;
    /**
     * Description of the item.
     * @var string
     */
    protected $description;

    /**
     * The user object.
     * @var stdClass
     */
    protected stdClass $user;

    /**
     * Constructor.
     * @param string $component
     * @param string $paymentarea
     * @param string $itemid
     * @param string $description
     */
    public function __construct($component, $paymentarea, $itemid, $description = '') {
        $this->description = $description;

        $this->order = order::created_order($component, $paymentarea, $itemid);
        $this->user = $this->order->get_user();
        // Get all configuration preferences.
        $config = $this->order->get_gateway_config();

        $this->config = $config;
        // The same calculation that checks the paid amount when the payment is confirmed.
        $this->amountcents = $this->order->get_amount_cents();

        $this->set_billing_data();

        parent::__construct($config->apikey, $config->publickey, $config->privatekey);
    }

    /**
     * Try to get the user phone.
     * @return string
     */
    protected function get_user_phone() {
        global $CFG;
        $user =& $this->user;
        $userphone = 'NA';
        if (!empty($user->phone1)) {
            $userphone = $user->phone1;
        } else if (!empty($user->phone2)) {
            $userphone = $user->phone2;
        } else {

            if (!isset($user->profile)) {
                require_once("{$CFG->dirroot}/user/profile/lib.php");
                profile_load_custom_fields($user);
            }

            foreach ($user->profile as $field => $data) {
                if (stripos($field, 'phone') !== false) {
                    $userphone = $data;
                    break;
                }
            }
        }
        return (string)$userphone;
    }
    /**
     * Set the billing data
     */
    protected function set_billing_data() {

        $this->billing = [
            'email'        => $this->user->email,
            'first_name'   => $this->user->firstname,
            'last_name'    => $this->user->lastname,
            'street'       => 'NA',
            'phone_number' => $this->get_user_phone(),
            'city'         => $this->user->city ?? 'NA',
            'country'      => $this->user->country ?? 'NA',
            'state'        => 'NA',
            'postal_code'  => 'NA',
        ];
    }

    /**
     * Get array of items.
     * @return array
     */
    protected function get_invoice_items() {
        $itemname = 'Order # ' . $this->order->get_id();
        $items = [];
        $items[] = [
            'name'     => $itemname,
            'amount'   => (int)((string)$this->amountcents),
            'quantity' => 1,
        ];

        return $items;
    }

    /**
     * Create intention
     * @param array $data
     * @return array
     */
    protected function create_intention($data) {

        $intention = $this->request('/v1/intention/', $data);

        $status = [
            'client_secret' => null,
            'success'       => false,
        ];

        if (isset($intention->detail)) {
            $status['message'] = $intention->detail;
            return $status;
        }

        if (isset($intention->amount)) {
            $status['message'] = $intention->amount[0];
            return $status;
        }

        if (isset($intention->billing_data)) {
            $status['message'] = 'Ops, there is missing billing information!';
            return $status;
        }

        if (isset($intention->integrations)) {
            $status['message'] = $intention->integrations[0];
            return $status;
        }

        if (isset($intention->client_secret)) {
            $status['success']       = true;
            $status['client_secret'] = $intention->client_secret;
            $status['pm_orderid']    = $intention->id;
            $status['amount_cent']   = $intention->intention_detail->amount;

            self::log("Intention payment methods returned: ", $intention->payment_methods);
            $this->order->set_pm_orderid($intention->id, false);
            $this->order->update_status('intended');
        } else {
            $status['message'] = $intention->code ?? json_decode($intention);
        }

        return $status;
    }

    /**
     * Create payment
     * @return array
     */
    public function create_payment() {
        $price = (int)(string)$this->amountcents;

        $data  = [
            'amount'            => $price,
            'currency'          => $this->order->get_currency(),
            'notification_url'  => $this->callbackurl->out(),
            'redirection_url'   => $this->callbackurl->out(),
            'payment_methods'   => $this->get_integration_ids_array(),
            'billing_data'      => $this->billing,
            'items'             => $this->get_Invoice_Items(),
            'extras'            => [
                'local_order_id' => $this->order->get_id(),
                'paymentarea'    => $this->order->get_paymentarea(),
                'component'      => $this->order->get_component(),
                'itemid'         => $this->order->get_itemid(),
                'userid'         => $this->order->get_userid(),
            ],
            'special_reference' => $this->order->get_id() . '_' . time(),
        ];

        static::log("Integrations sent in intention API:", $data['payment_methods']);
        return $this->create_Intention($data);
    }

    /**
     * Get the payment url
     * this return array
     * 'success' => bool
     * 'url'     => \moodle_url
     * 'error'   => string of error message
     * @return array{success:bool, url: ?moodle_url, error: ?string}
     */
    public function get_intention_url() {
        $cost = $this->order->get_raw_cost();
        if ($cost < ($this->config->minimumallowed ?? 0)) {
            return [
                'success' => false,
                'error'   => get_string('low_payment', 'paygw_paymob', $this->config->minimumallowed),
            ];
        }

        if (empty($this->config->legacy)) {
            $urlbase = $this->get_api_url();
            $request = $this->create_payment();
            $success  = $request['success'];
            if (!$success) {
                return [
                    'success' => false,
                    'error'   => $request['message'],
                ];
            }

            $params = [
                'publicKey'    => $this->publickey,
                'clientSecret' => trim($request['client_secret']),
            ];

            $url = new moodle_url($urlbase . '/unifiedcheckout/', $params);
        } else {
            $params = [
                'component'   => $this->order->get_component(),
                'paymentarea' => $this->order->get_paymentarea(),
                'itemid'      => $this->order->get_itemid(),
                'description' => $this->description,
            ];
            $url = new moodle_url('/payment/gateway/paymob/method.php', $params);
        }

        return [
            'url'     => $url->out(false),
            'success' => true,
        ];
    }
    /**
     * Get array of integration id from the configurations
     * @return int[]
     */
    private function get_integration_ids_array() {
        $allitegrations = $this->config->integrationidshidden;

        $matchingids    = [];
        $integrationids = [];

        foreach ($allitegrations as $entry) {
            $parts = explode(':', $entry);
            $id    = trim($parts[0]);
            if (isset($parts[2])) {
                $currency = trim(substr($parts[2], strpos($parts[2], '(') + 1, -2));
                if (in_array($id, $this->config->integrationids) && $currency === $this->order->get_currency()) {
                    $matchingids[] = $id;
                }
            }
        }

        if (!empty($matchingids)) {
            foreach ($matchingids as $id) {
                $id = (int)$id;
                if ($id > 0) {
                    array_push($integrationids, $id);
                }
            }
        }

        if (empty($integrationids) ) {
            foreach ($this->config->integrationids as $id) {
                $id = (int)$id;
                if ($id > 0) {
                    array_push($integrationids, $id);
                }
            }
        }

        return $integrationids;
    }
}
