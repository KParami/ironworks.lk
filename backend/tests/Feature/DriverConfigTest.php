<?php

namespace Tests\Feature;

use Tests\TestCase;

/** IW-108: "null" in .env means "off" for drivers, not "configured with PHP null". */
class DriverConfigTest extends TestCase
{
    public function test_null_word_and_empty_values_normalise_to_the_null_driver(): void
    {
        foreach (['null', '(null)', '', 'NULL'] as $value) {
            putenv("IRONWORKS_SMS_DRIVER={$value}");
            putenv("IRONWORKS_PUSH_DRIVER={$value}");
            putenv("IRONWORKS_FILE_SCANNER={$value}");
            $_ENV['IRONWORKS_SMS_DRIVER'] = $_ENV['IRONWORKS_PUSH_DRIVER'] = $_ENV['IRONWORKS_FILE_SCANNER'] = $_SERVER['IRONWORKS_SMS_DRIVER'] = $_SERVER['IRONWORKS_PUSH_DRIVER'] = $_SERVER['IRONWORKS_FILE_SCANNER'] = $value;
            $cfg = require base_path('config/ironworks.php');
            $this->assertSame('null', $cfg['sms']['driver'], "sms '{$value}'");
            $this->assertSame('null', $cfg['push']['driver'], "push '{$value}'");
            $this->assertSame('null', $cfg['files']['scanner'], "scanner '{$value}'");
        }
    }

    public function test_tests_ignore_a_developer_env_driver_choice(): void
    {
        $this->assertSame('null', config('ironworks.sms.driver'));
        $this->assertSame('null', config('ironworks.push.driver'));
        $this->assertSame('null', config('ironworks.files.scanner'));
    }

    protected function tearDown(): void
    {
        foreach (['IRONWORKS_SMS_DRIVER', 'IRONWORKS_PUSH_DRIVER', 'IRONWORKS_FILE_SCANNER'] as $k) {
            putenv("{$k}=null");
            $_ENV[$k] = $_SERVER[$k] = 'null';
        }
        parent::tearDown();
    }
}
