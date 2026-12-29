<?php
namespace paygw_paymob;

use advanced_testcase;
use curl;

final class utils_test extends advanced_testcase {
    public function test_get_integration_ids_from_string(): void {
        $result = utils::get_integration_ids_from_string(
            '100:Card (Card:EGP),200:Wallet (Wallet:EGP),invalid-entry'
        );

        $this->assertArrayHasKey(100, $result);
        $this->assertArrayHasKey(200, $result);
        $this->assertCount(2, $result);
    }

    public function test_get_integration_ids_from_array_return_data(): void {
        $result = utils::get_integration_ids_from_string(
            '100 : Card (Card : EGP ),200 : Wallet (Wallet : USD )', true);

        $this->assertArrayHasKey(100, $result);
        $this->assertSame('card', strtolower($result[100]->type));
        $this->assertSame('EGP', $result[100]->currency);
        $this->assertSame('Wallet', $result[200]->name);
        $this->assertSame('USD', $result[200]->currency);
    }

    public function test_get_payment_methods_filters_by_currency_and_enabled_ids(): void {
        global $DB;
        $this->resetAfterTest();
        \core\plugininfo\paygw::enable_plugin('paymob', true);
        $account = $this->getDataGenerator()->get_plugin_generator('core_payment')
            ->create_payment_account(['gateways' => 'paymob']);
        $DB->set_field('payment_gateways', 'config', json_encode([
            'integration_ids_hidden' => '100 : Card (Card : EGP ),200 : Wallet (Wallet : EGP ),300 : Aman (Aman : USD )',
            'integration_ids' => json_encode([100, 200, 300]),
        ]), ['accountid' => $account->get('id'), 'gateway' => 'paymob']);
        $course = $this->getDataGenerator()->create_course();
        $itemid = enrol_get_plugin('fee')->add_instance($course, [
            'customint1' => $account->get('id'), 'cost' => 10, 'currency' => 'EGP',
        ]);
        // Newer releases have a config class, the live release passes the stored settings.
        if (class_exists(config::class)) {
            $config = new config('enrol_fee', 'fee', $itemid);
        } else {
            $config = (object)\core_payment\helper::get_gateway_configuration('enrol_fee', 'fee', $itemid, 'paymob');
            $config->integration_ids = json_decode($config->integration_ids);
        }

        $methods = utils::get_payment_methods($config, 'EGP');

        $this->assertSame(['card' => 100, 'wallet' => 200], $methods);
        $this->assertArrayNotHasKey('aman', $methods);
    }

    public function test_integration_ids_to_string(): void {
        $string = utils::integration_ids_to_string([
            [100, 'Card', 'Card', 'EGP'],
            [200, 'Wallet', 'Wallet', 'EGP'],
        ]);

        $this->assertStringContainsString('100:Card:Card:EGP', $string);
        $this->assertStringContainsString('200:Wallet:Wallet:EGP', $string);
    }

    public function test_get_country_code_and_mode_helpers(): void {
        $this->assertSame('egy', utils::get_country_code('egy_pk_test_1234'));
        $this->assertTrue(utils::match_mode('egy_pk_test_1234', 'egy_sk_test_1234'));
        $this->assertSame(0, utils::is_live('egy_pk_test_1234'));
        $this->assertSame('test', utils::get_mode('egy_pk_test_1234'));
    }

    public function test_get_api_url_for_supported_countries(): void {
        $this->assertSame('https://accept.paymob.com', utils::get_api_url('egy_pk_test_1234'));
        $this->assertSame('https://uae.paymob.com', utils::get_api_url('uae_pk_live_12345'));
        $this->assertSame('https://ksa.paymob.com', utils::get_api_url('ksa_pk_test_12345'));
        $this->assertSame('https://oman.paymob.com', utils::get_api_url('omn_pk_test_12345'));
        $this->assertSame('https://paymob.com.pk', utils::get_api_url('pak_pk_live_12345'));
    }

    public function test_get_api_url_throws_on_unknown_country(): void {
        $this->expectException(\moodle_exception::class);
        utils::get_api_url('zzz_pk_test_12345', true);
    }

    public function test_verify_key_and_match_countries(): void {
        $this->assertTrue(utils::verify_key('egy_pk_test_12345678', 'public'));
        $this->assertTrue(utils::verify_key('egy_sk_test_12345678', 'private'));
        $this->assertFalse(utils::verify_key('egy_xx_test_12345678', 'public'));
        $this->assertTrue(utils::match_countries('egy_sk_test_12345678', 'egy_pk_test_12345678'));
        $this->assertFalse(utils::match_countries('egy_sk_test_12345678', 'omn_pk_test_12345678'));
    }

    public function test_get_order_status_various_cases(): void {
        $cases = [
            ['success', ['success' => true]],
            ['voided', ['success' => true, 'is_voided' => true]],
            ['refunded', ['success' => true, 'is_refunded' => true]],
            ['pending', ['success' => false]],
            ['failed', ['success' => true, 'error_occured' => true]],
            ['void', ['success' => true, 'is_void' => true]],
            ['refund', ['success' => true, 'is_refund' => true]],
        ];

        foreach ($cases as [$expected, $payload]) {
            $this->assertSame($expected, utils::get_order_status($payload));
        }
    }

    public function test_extract_order_id(): void {
        $this->assertSame(123, utils::extract_order_id('123'));
        $this->assertSame(456, utils::extract_order_id('456_1234567890'));
        $this->assertNull(utils::extract_order_id(''));
    }

    public function test_get_time_zone(): void {
        $this->assertSame('Asia/Muscat', utils::get_time_zone('omn'));
        $this->assertSame('Asia/Karachi', utils::get_time_zone('pak'));
        $this->assertSame('Africa/Cairo', utils::get_time_zone('egy'));
    }
}
