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

use advanced_testcase;
use core_payment\helper as payment_helper;

/**
 * Tests: gateway test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\gateway
 */
final class gateway_test extends advanced_testcase {
    /**
     * Setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    /**
     * Test validate gateway form missing required fields.
     */
    public function test_validate_gateway_form_missing_required_fields(): void {
        $form = $this->createMock(\core_payment\form\account_gateway::class);
        $data = (object)[
            'enabled' => 1,
            'legacy' => 0,
            'apikey' => '',
            'hmac_hidden' => '',
            'public_key' => '',
            'private_key' => '',
        ];
        $errors = [];

        gateway::validate_gateway_form($form, $data, [], $errors);

        $this->assertArrayHasKey('apikey', $errors);
        $this->assertArrayHasKey('hmac', $errors);
        $this->assertArrayHasKey('public_key', $errors);
        $this->assertArrayHasKey('private_key', $errors);
    }

    /**
     * Test validate gateway form legacy skips public private.
     */
    public function test_validate_gateway_form_legacy_skips_public_private(): void {
        $form = $this->createMock(\core_payment\form\account_gateway::class);
        $data = (object)[
            'enabled' => 0,
            'legacy' => 1,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'hmacsecret',
            'public_key' => '',
            'private_key' => '',
        ];
        $errors = [];

        gateway::validate_gateway_form($form, $data, [], $errors);

        $this->assertEmpty($errors);

        $data = (object)[
            'enabled' => 1,
            'legacy' => 1,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'hmacsecret',
            'integration_ids' => json_encode([333, 444]),
            'integration_ids_hidden' => '333 : Card (Card : EGP ),444 : Wallet (Wallet : EGP )',
            'public_key' => '',
            'private_key' => '',
        ];
        $errors = [];

        gateway::validate_gateway_form($form, $data, [], $errors);

        $this->assertEmpty($errors, var_export($errors, true));
    }

    /**
     * Test validate gateway form invalid public private.
     */
    public function test_validate_gateway_form_invalid_public_private(): void {
        $form = $this->createMock(\core_payment\form\account_gateway::class);
        $data = (object)[
            'enabled' => 1,
            'legacy' => 0,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'hmacsecret',
            'public_key' => 'wrong_public',
            'private_key' => 'wrong_private',
        ];
        $errors = [];

        gateway::validate_gateway_form($form, $data, [], $errors);

        $this->assertArrayHasKey('public_key', $errors);
        $this->assertArrayHasKey('private_key', $errors);
    }

    /**
     * Test get available currencies from config.
     */
    public function test_get_available_currencies_from_config(): void {
        $method = new \ReflectionMethod(gateway::class, 'get_available_currencies');
        $method->setAccessible(true);

        $config = (object)['integration_ids_hidden' => '100 : Card (Card : EGP ),200 : Wallet (Wallet : USD )'];

        $currencies = $method->invoke(null, $config);

        $this->assertSame(['EGP', 'USD'], $currencies);
    }

    /**
     * Test get js params returns data from form values.
     */
    public function test_get_js_params_returns_data_from_form_values(): void {
        $method = new \ReflectionMethod(gateway::class, 'get_js_params');
        $method->setAccessible(true);

        $mform = $this->getMockBuilder(\MoodleQuickForm::class)
            ->disableOriginalConstructor()
            ->getMock();
        $mform->method('exportValues')->willReturn([
            'integration_ids' => '[100]',
            'integration_ids_hidden' => '100:Card (Card:EGP)',
            'hmac_hidden' => 'hmacsecret',
        ]);

        $data = $method->invoke(null, $mform);

        $this->assertSame('[100]', $data->integration_id);
        $this->assertSame('100:Card (Card:EGP)', $data->integration_hidden);
        $this->assertSame('hmacsecret', $data->hmac_hidden);
    }

    /**
     * Test get integration options returns empty without id.
     */
    public function test_get_integration_options_returns_empty_without_id(): void {
        $_GET = [];
        $method = new \ReflectionMethod(gateway::class, 'get_integration_options');
        $method->setAccessible(true);

        $mform = $this->getMockBuilder(\MoodleQuickForm::class)
            ->disableOriginalConstructor()
            ->getMock();
        $mform->method('exportValue')->willReturn('');

        $this->assertSame([], $method->invoke(null, $mform));
    }
}
