<?php
namespace paygw_paymob;

use advanced_testcase;

class testable_requester extends requester {
    public function __construct() {
        parent::__construct('egy_pk_test_1234', 'egy_pk_test_1234', 'egy_sk_test_1234');
    }

    public function get_api_url_public(): string {
        return $this->get_api_url();
    }

    public function get_integration_ids_public() {
        return $this->get_integration_ids();
    }
}

final class requester_test extends advanced_testcase {
    public function test_get_api_url_is_deterministic(): void {
        $requester = new testable_requester();
        $this->assertSame('https://accept.paymob.com', $requester->get_api_url_public());
    }

    public function test_get_auth_token_caches_token(): void {
        $requester = new testable_requester();
        \curl::mock_response(json_encode(['token' => 'abcdef']));

        $this->assertSame('abcdef', $requester->get_auth_token());
        $this->assertSame('abcdef', $requester->get_auth_token());
    }

    public function test_get_hmac_reads_hmac_secret(): void {
        $requester = new testable_requester();
        //  Queue responses in reverse order (array_pop pops from end)
        \curl::mock_response(json_encode(['hmac_secret' => 'hmackey']));
        \curl::mock_response(json_encode(['token' => 'test_token']));

        $this->assertSame('hmackey', $requester->get_hmac());
    }

    public function test_get_integrations_filters_results(): void {
        $requester = new testable_requester();
        // Queue responses in reverse order (array_pop pops from end)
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
