<?php
namespace paygw_paymob;

use advanced_testcase;

final class config_test extends advanced_testcase {
    protected int $accountid;
    protected int $instanceid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        \core\plugininfo\paygw::enable_plugin('paymob', true);

        global $DB;

        $account = \core_payment\helper::save_payment_account((object)['name' => 'Config test', 'idnumber' => 'config-test', 'enabled' => 1]);
        $this->accountid = $account->get('id');

        $gatewayconfig = json_encode([
            'legacy' => false,
            'apikey' => 'egy_pk_test_1234',
            'hmac_hidden' => 'testhmac',
            'hmac' => 'testhmac',
            'public_key' => 'egy_pk_test_1234',
            'private_key' => 'egy_sk_test_1234',
            'integration_ids_hidden' => '100:Card (Card:EGP)',
            'integration_ids' => json_encode([100]),
            'iframe_id' => 123,
            'minimum_allowed' => 5.0,
        ]);
        \core_payment\helper::save_payment_gateway((object)[
            'accountid' => $this->accountid,
            'gateway' => 'paymob',
            'enabled' => 1,
            'config' => $gatewayconfig,
        ]);

        $course = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('fee');
        if (!$plugin) {
            $this->markTestSkipped('Enrol fee plugin required for config tests');
        }

        $studentroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $this->instanceid = $plugin->add_instance($course, [
            'cost' => 25,
            'currency' => 'EGP',
            'roleid' => $studentroleid,
            'customint1' => $this->accountid,
        ]);
    }

    public function test_config_loads_from_gateway(): void {
        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertFalse($config->legacy);
        $this->assertSame('egy_pk_test_1234', $config->apikey);
        $this->assertSame('testhmac', $config->hmac_hidden);
        $this->assertSame('egy_pk_test_1234', $config->public_key);
        $this->assertSame('egy_sk_test_1234', $config->private_key);
        $this->assertSame(123, $config->iframe_id);
        $this->assertSame(5.0, $config->minimum_allowed);
    }

    public function test_config_magic_getter_with_underscore_replacement(): void {
        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertSame('testhmac', $config->hmac_hidden);
        $this->assertSame('testhmac', $config->hmachidden);
        $this->assertSame('egy_pk_test_1234', $config->apikey);
        $this->assertSame('egy_pk_test_1234', $config->api_key);
    }

    public function test_config_readonly_properties(): void {
        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->expectException(\Throwable::class);
        $config->legacy = true;
    }

    public function test_config_integration_ids_arrays(): void {
        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertIsArray($config->integration_ids_hidden);
        $this->assertIsArray($config->integration_ids);
        $this->assertCount(1, $config->integration_ids_hidden);
        $this->assertSame([100], $config->integration_ids);
    }

    public function test_empty_and_coalesce_see_underscore_names(): void {
        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertFalse(empty($config->iframe_id));
        $this->assertSame(5.0, $config->minimum_allowed ?? 0);
        $this->assertTrue(isset($config->integration_ids_hidden));
    }

    public function test_blank_optional_fields_do_not_break_payments(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $stored = json_decode($DB->get_field('payment_gateways', 'config', $where), true);
        $stored['iframe_id'] = '';
        $stored['minimum_allowed'] = '';
        unset($stored['integration_ids']);
        $DB->set_field('payment_gateways', 'config', json_encode($stored), $where);

        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertTrue(empty($config->iframe_id));
        $this->assertSame(0.0, $config->minimum_allowed);
        $this->assertSame([], $config->integration_ids);
    }

    public function test_missing_fields_read_as_blank(): void {
        global $DB;
        $where = ['accountid' => $this->accountid, 'gateway' => 'paymob'];
        $DB->set_field('payment_gateways', 'config', '{}', $where);

        $config = new config('enrol_fee', 'fee', $this->instanceid);

        $this->assertFalse($config->legacy);
        $this->assertSame('', $config->public_key);
        $this->assertSame('', $config->private_key);
        $this->assertSame('', $config->hmac_hidden);
        $this->assertSame(0, $config->iframe_id);
        $this->assertSame(0.0, $config->minimum_allowed);
        $this->assertSame([], $config->integration_ids_hidden);
    }
}
