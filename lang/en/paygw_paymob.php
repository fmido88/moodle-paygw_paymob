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

/**
 * Plugin strings are defined here.
 *
 * @package     paygw_paymob
 * @category    string
 * @copyright   2023 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();


$string['IntegrationIDcard'] = 'cards integration ID';
$string['IntegrationIDcard_help'] = 'cards integration ID';
$string['IntegrationIDkiosk'] = 'aman or masary integration ID';
$string['IntegrationIDkiosk_help'] = 'aman or masary integration ID';
$string['IntegrationIDwallet'] = 'mobile wallets integration ID';
$string['IntegrationIDwallet_help'] = 'mobile wallets integration ID';


$string['abouttopay'] = 'You are about to pay for ';
$string['admin_help'] = 'Please, ensure using the secret and public keys that are exists in Paymob <a href="https://accept.paymob.com/portal2/en/settings">merchant account. </a><br/>For testing purposes, you can use secret and public test keys that exist in the same account';
$string['aman_key'] = 'Reference key for aman or masary';
$string['amount'] = 'Amount';
$string['amountcents'] = 'Amount (in cents)';
$string['apikey'] = 'API Key';
$string['apikey_help'] = 'API Key';
$string['atleast_one_integration'] = 'You must at least select one integration';


$string['callback'] = 'Callback URL';
$string['callback_help'] = 'Copy this and put it in callback URLs at your paymob account';
$string['card_deleted'] = 'The selected card has been successfully deleted.';
$string['choosemethod'] = 'Choose Your proper method';
$string['component'] = 'component';
$string['currency'] = 'Currency';


$string['deletecard'] = 'delete card';
$string['discount'] = 'percentage discount';
$string['discount_help'] = 'the percentage discount applied upon payment';
$string['discountcondition'] = 'apply discount when cost >';
$string['discountcondition_help'] = 'condition for applying discounts only when the cost is greater than the amount applied here';


$string['error'] = 'something went wrong.';


$string['gatewaydescription'] = 'Paymob is an authorized payment gateway provider for processing online transactions.';
$string['gatewayname'] = 'Paymob';


$string['hmac'] = 'hmac (filled automatic)';
$string['hmac_help'] = 'the hmac secret key, it will be filled automatically after pressing the validation button';
$string['hmac_secret'] = 'HMAC secret';
$string['hmac_secret_help'] = 'HMAC secret';


$string['iframe_id'] = 'Iframe ID';
$string['iframe_id_help'] = 'Iframe ID for card payments only in legacy (old) accounts, not required in integrations after 15 june 2024';
$string['inquiry'] = 'Inquiry';
$string['inquirydata'] = 'Inquiry Data';
$string['integration_id'] = 'Integration ID';
$string['integration_ids'] = 'Integrations ids';
$string['invalid_discount'] = 'Invalid discount value';
$string['invalid_key'] = 'Invalid key';
$string['invalidmethod'] = 'Invalid Method or Data, please try again';
$string['itemid'] = 'Item id';


$string['kiosk_bill_reference'] = 'Your Aman (or Masary) bill reference is';
$string['kiosk_process_help'] = 'To pay, Please go to the nearest Aman or Masary outlet, ask for "Madfouaat Accept" and provide your reference number.';


$string['legacy'] = 'Legacy account';
$string['legacy_help'] = 'Legacy mean integration ids created before june 2024 if you had older version of plugin you should select it or contact paymob to upgrade your integrations';
$string['legacy_warning'] = 'DON\'T select the legacy option until you completely sure that your integration are old ones or you had an old version of this plugin and was working correctly.';
$string['localorderid'] = 'Local order id';
$string['low_payment'] = 'Sorry the payment is not allowed due to the low payment value, the minimum value allowed to use this method is {$a}';


$string['message_declined'] = 'Hello {$a->fullname}, You transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you suppose to pay {$a->cost} {$a->currency} for it, using {$a->method} is declined. Reason: {$a->reason}';
$string['message_downpayment'] = 'Hello {$a->fullname}, You transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you paid {$a->cost} {$a->currency} for it, using {$a->method} is accepted as a down payment.';
$string['message_payment_receipt'] = 'Hello {$a->fullname}; This is the receipt url regarding your last transaction of {$a->cost} {$a->currency} for item of cost {$a->fee} {$a->currency}

Reciept: {$a->url}';
$string['message_pending'] = 'Hello {$a->fullname}, Your transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you should pay {$a->cost} {$a->currency} for it is, using {$a->method} still pending and required action';
$string['message_refunded'] = 'Hello {$a->fullname}, Your transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you paid {$a->cost} {$a->currency} for it, using {$a->method} is refunded and the same amount should return to your account in 48 hour. Contact your bank or the service provider for more details';
$string['message_success_completed'] = 'Hello {$a->fullname}, Your transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you paid {$a->cost} {$a->currency} for it, using {$a->method} is successfully completed. If the item it not delivered please contact the admnistrator.';
$string['message_success_processing'] = 'Hello {$a->fullname}, Your transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you paid {$a->cost} {$a->currency} for it, using {$a->method} is successful and now it is under transaction';
$string['message_voided'] = 'Hello {$a->fullname}, Your transaction of payment id: ({$a->orderid}) with original cost of {$a->fee} {$a->currency} at which you suppose to pay {$a->cost} {$a->currency} for it, using {$a->method} is canceled and this amount should return to the same payment method in 48 hr, contact your bank for more information.';
$string['messageprovider:payment_receipt'] = 'Paymob payment receipt';
$string['messageprovider:payment_transaction'] = 'Paymob payment transaction status';
$string['messagesubject'] = 'Payment notification ({$a})';
$string['messagesubject_receipt'] = 'The receipt of your last transaction';
$string['method_card'] = 'Online Payment Card';
$string['method_kiosk'] = 'Aman or Masary';
$string['method_wallet'] = 'Mobile Wallet';
$string['minimum_allowed'] = 'Minimum allowed value';
$string['minimum_allowed_help'] = 'Users cannot use this gateway until the value is greater than the selected value';


$string['no_payment_integration'] = 'No valid payment integrations for this payment gateway, please contact the administrator.';
$string['no_same_type_integrations'] = 'Cannot select more than one integration of the same kind (ex. don\'t select to integrations of type card)';
$string['not_same_country'] = 'Not the same country';
$string['not_same_mode'] = 'The keys are not in the same mode, both must be test or live';
$string['notify_declined'] = 'The transaction declined';
$string['notify_downpayment'] = 'We received the down payment';
$string['notify_error'] = 'Error occurred in the transaction.';
$string['notify_pendig'] = 'The payment is pending and may need action';
$string['notify_processing'] = 'Your payment is processing';
$string['notify_refunded'] = 'The amount of {$a} is refunded successfully';
$string['notify_success'] = 'Your payment is successful';
$string['notify_voided'] = 'The transaction of id: {$a} is voided successfully';


$string['order_unchangeable'] = 'can not change status of order: {$a}';
$string['orders_report'] = 'Paymob orders report';


$string['paidamountcents'] = 'Paid Amount (in cents)';
$string['payment_attention'] = 'Attention required about you last payment {$a}';
$string['payment_attention_receipt'] = 'This is the receipt url regarding your last transaction {$a->url}';
$string['payment_notification'] = 'You have a transaction notification';
$string['payment_processing'] = 'Payment in process or pending';
$string['payment_receipt_url'] = 'Click here for the receipt';
$string['paymentarea'] = 'Payment area';
$string['paymentcancelled'] = 'The payment is declined or cancelled. </br> reason: {$a}';
$string['paymentid'] = 'Payment id (payment table)';
$string['paymentmethod'] = 'Payment Method';
$string['paymentmethods'] = 'Payment Methods';
$string['paymentresponse'] = 'Your payment is in state of {$a}';
$string['paymentsuccessful'] = 'Payment successful';
$string['paymob:ordersview'] = 'View paymob orders';
$string['paymob:void_refund'] = 'Void or refund paymob transactions';
$string['pluginname'] = 'Paymob payment';
$string['pluginname_desc'] = 'Using Accept payment (by paymob) to receive transactions from moodle website';
$string['pm_orderid'] = 'Paymob order id';
$string['privacy:metadata:paygw_paymob'] = 'In order to perform a successful transaction, Paymob will receive various metadata about the user.';
$string['privacy:metadata:paygw_paymob:city'] = 'User\'s city will be sent to Paymob upon any transactions.';
$string['privacy:metadata:paygw_paymob:country'] = 'User\'s country will be sent to Paymob upon any transactions.';
$string['privacy:metadata:paygw_paymob:email'] = 'User\'s email will be sent to Paymob upon any transactions, and it should be a valid email.';
$string['privacy:metadata:paygw_paymob:firstname'] = 'User\'s first name will be sent to Paymob upon any transactions.';
$string['privacy:metadata:paygw_paymob:lastname'] = 'User\'s last name will be sent to Paymob upon any transactions.';
$string['privacy:metadata:paygw_paymob:phone'] = 'User\'s phone number will be sent to Paymob upon any transactions, this should be a valid number or it will return an error.';
$string['privacy:metadata:paygw_paymob_orders'] = 'Orders details by paymob payment gateway';
$string['privacy:metadata:paygw_paymob_orders:pm_orderid'] = 'The paymob order id';
$string['privacy:metadata:paygw_paymob_orders:userid'] = 'The user id';
$string['private_key'] = 'Private (secret) key';
$string['public_key'] = 'Public key';


$string['receiptno'] = 'Receipt No';
$string['redirect'] = 'Redirecting...';
$string['refund'] = 'Refund';
$string['refundedamountcents'] = 'Refunded Amount (in cents)';
$string['refunding_failed'] = 'Refunding process failed';
$string['refunding_status'] = 'Refunding status';
$string['refunding_successfully'] = 'Transaction refunded successfully';
$string['response_message'] = 'Response message';


$string['savedcardsnotify'] = 'Welcome {$a}, looks like you have saved cards please select which to use or you may use a new one.';
$string['somethingwrong'] = 'Something went wrong. Please try again later and if the problem still persist, contact support.';
$string['status'] = 'Status';
$string['success_continue'] = 'After making sure of successful payment.. Click here.';


$string['timemodified'] = 'Time modified';
$string['timeupdated'] = 'Time Updated';
$string['transaction_inquiry'] = 'Transaction inquiry';
$string['transactionid'] = 'Transaction ID';


$string['unsupportedcountry'] = 'Unsupported country in the key';
$string['usenewcard'] = 'Use another card';


$string['verification_failed'] = 'Failed to verify data, I seem you are trying to access wrong data';
$string['void'] = 'Void';
$string['voided_failed'] = 'Voiding process failed';
$string['voided_successfully'] = 'Transaction voided successfully';
$string['voiding_status'] = 'Voiding status';


$string['refused_message'] = 'A Paymob confirmation for order {$a->orderid} (transaction {$a->transid}) was refused and nothing was delivered. Reason: {$a->reason}. Check the transaction in the Paymob dashboard: if the buyer paid, deliver the item or refund the payment.';
$string['refused_subject'] = 'Paymob payment refused for order {$a->orderid}';
$string['wallet_phone_number'] = 'Wallet Phone Number';
