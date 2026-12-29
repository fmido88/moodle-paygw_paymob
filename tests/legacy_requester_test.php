<?php
namespace paygw_paymob;

use advanced_testcase;

final class legacy_requester_test extends advanced_testcase {
    protected function tearDown(): void {
        parent::tearDown();
        $curlclass = new \ReflectionClass('\curl');
        $property = $curlclass->getProperty('mockresponses');
        $property->setAccessible(true);
        $property->setValue(null, []);
        global $USER;
        $USER->profile = [];
    }

    public function test_legacy_request_token_success(): void {
        \curl::mock_response(json_encode(['token' => 'token_abc']));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');
        $token = $requester->request_token('test123');

        $this->assertSame('token_abc', $token);
    }

    public function test_legacy_request_token_failure(): void {
        \curl::mock_response(json_encode(['message' => 'Invalid API key']));
        \curl::mock_response(json_encode(['message' => 'Invalid API key']));

        $requester = new legacy_requester('test123');
        $result = $requester->request_token('test123');

        $this->assertFalse($result);
    }

    public function test_legacy_request_order_success(): void {
        \curl::mock_response(json_encode(['id' => 123]));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $orderid = $requester->request_order(50.00, 'EGP', [
            'name' => 'Item',
            'amount_cents' => 5000,
            'description' => 'Description',
            'quantity' => 1,
        ]);

        $this->assertSame(123, $orderid);
    }

    public function test_legacy_request_payment_key_success(): void {
        global $USER;
        $USER = new \stdClass();
        $USER->id = 999;
        $USER->email = 'test@example.com';
        $USER->firstname = 'Test';
        $USER->lastname = 'User';
        $USER->country = 'EG';
        $USER->profile = [];

        \curl::mock_response(json_encode(['token' => 'payment_token_xyz']));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $reflection = new \ReflectionClass($requester);
        $orderid = $reflection->getProperty('orderid');
        $orderid->setAccessible(true);
        $orderid->setValue($requester, 456);

        $result = $requester->request_payment_key('Test Item', 30.00, 'EGP', 100);

        $this->assertIsObject($result);
        $this->assertSame('payment_token_xyz', $result->paytoken);
    }

    public function test_legacy_request_kiosk_id_success(): void {
        \curl::mock_response(json_encode([
            'pending' => true,
            'data' => ['bill_reference' => 'kiosk_ref_123'],
            'order' => ['id' => 789],
            'source_data' => ['type' => 'KIOSK'],
        ]));
        \curl::mock_response(json_encode(['token' => 'token_abc']));

        $requester = new legacy_requester('test123');

        $reflection = new \ReflectionClass($requester);
        $paydata = $reflection->getProperty('paydata');
        $paydata->setAccessible(true);
        $paydata->setValue($requester, (object)[
            'orderid' => 789,
            'paytoken' => 'kiosk_token',
        ]);

        $result = $requester->request_kiosk_id('Kiosk Item', 20.00, 'EGP', 200);

        $this->assertIsObject($result);
        $this->assertSame('kiosk_ref_123', $result->reference);
        $this->assertSame(789, $result->orderid);
    }

    public function test_legacy_host_path_constrained(): void {
        $reflection = new \ReflectionClass(legacy_requester::class);
        $hostconst = $reflection->getConstant('HOST');

        $this->assertSame('https://accept.paymobsolutions.com/api/', $hostconst);
    }
}
