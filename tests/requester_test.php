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

/**
 * Tests: testable requester.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class testable_requester extends requester {
    /**
     * Construct.
     */
    public function __construct() {
        parent::__construct('egy_pk_test_1234', 'egy_pk_test_1234', 'egy_sk_test_1234');
    }

    /**
     * Get api url public.
     */
    public function get_api_url_public(): string {
        return $this->get_api_url();
    }

    /**
     * Get integration ids public.
     */
    public function get_integration_ids_public() {
        return $this->get_integration_ids();
    }
}

/**
 * Tests: requester test.
 *
 * @package    paygw_paymob
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \paygw_paymob\requester
 */
final class requester_test extends advanced_testcase {
    /**
     * Test get api url is deterministic.
     */
    public function test_get_api_url_is_deterministic(): void {
        $requester = new testable_requester();
        $this->assertSame('https://accept.paymob.com', $requester->get_api_url_public());
    }

    /**
     * Test get auth token caches token.
     */
    public function test_get_auth_token_caches_token(): void {
        $requester = new testable_requester();
        \curl::mock_response(json_encode(['token' => 'abcdef']));

        $this->assertSame('abcdef', $requester->get_auth_token());
        $this->assertSame('abcdef', $requester->get_auth_token());
    }

    /**
     * Test get hmac reads hmac secret.
     */
    public function test_get_hmac_reads_hmac_secret(): void {
        $requester = new testable_requester();
        // Queue responses in reverse order (array_pop pops from end).
        \curl::mock_response(json_encode(['hmac_secret' => 'hmackey']));
        \curl::mock_response(json_encode(['token' => 'test_token']));

        $this->assertSame('hmackey', $requester->get_hmac());
    }

    /**
     * Test get integrations filters results.
     */
    public function test_get_integrations_filters_results(): void {
        $requester = new testable_requester();
        // Queue responses in reverse order (array_pop pops from end).
        \curl::mock_response(json_encode(['results' => [
            (object)[
                'id' => 100,
                'gateway_type' => 'VPC',
                'integration_type' => 'online_new',
                'is_standalone' => false,
                'is_live' => false,
                'integration_name' => 'Card One',
                'currency' => 'EGP',
            ],
            (object)[
                'id' => 200,
                'gateway_type' => 'CAGG',
                'integration_type' => 'online_new',
                'is_standalone' => false,
                'is_live' => false,
                'integration_name' => 'Aman Two',
                'currency' => 'EGP',
            ],
        ]]));
        \curl::mock_response(json_encode(['token' => 'test_token']));

        $integrations = $requester->get_integration_ids_public();
        $this->assertIsArray($integrations);
        if (is_array($integrations)) {
            $this->assertArrayHasKey(200, $integrations);
            $this->assertSame('Aman', $integrations[200]['type']);
        }
    }
}
