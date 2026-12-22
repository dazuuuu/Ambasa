<?php
// Standalone transport test. All cURL calls are intercepted before any network I/O.
namespace App\Services;

use RuntimeException;

function curl_init($endpoint) { return new \stdClass(); }
function curl_setopt_array($ch, $options) { $GLOBALS['options'] = $options; return true; }
function curl_exec($ch) { return $GLOBALS['response']; }
function curl_errno($ch) { return $GLOBALS['error']; }
function curl_getinfo($ch, $key) { return $GLOBALS['http']; }
function curl_close($ch) {}

$root = sys_get_temp_dir().'/ambasa-sms-'.bin2hex(random_bytes(6));
define('BASE_PATH', $root.'/public_html');
mkdir(BASE_PATH.'/config',0700,true);
copy(__DIR__.'/../../config/sms.php', BASE_PATH.'/config/sms.php');
require __DIR__.'/../../app/Core/Application.php';
require __DIR__.'/../../app/Services/Sms.php';
putenv('TAIFA_API_KEY=testkey');
putenv('TAIFA_SENDER_NAME=Test');
unset($_ENV['TAIFA_API_KEY'],$_ENV['TAIFA_SENDER_NAME']);
try {
    foreach (['712345678','712 345 678','0712345678'] as $number) {
        if (Sms::localMobile($number) !== '0712345678') throw new RuntimeException('Local mobile prefix mismatch');
    }
    foreach (['','7','0112345678','254712345678','+254712345678'] as $number) {
        if (Sms::localMobile($number) !== $number) throw new RuntimeException('Unexpected mobile prefix');
    }
    foreach ([
        ['[{"status_code":"1000"}]',200,0,true],
        ['{"status_code":1000}',200,0,true],
        ['{"status_code":"1000"}',500,0,false],
        ['{"status_code":"1001","message":"sensitive"}',200,0,false],
        ['invalid',200,0,false],
        [false,0,28,false],
    ] as [$response,$http,$error,$expected]) {
        if (Sms::send('0712 345 678','sensitive') !== $expected) throw new RuntimeException('Unexpected gateway result');
        $body = json_decode($options[CURLOPT_POSTFIELDS],true);
        if ($body['mobile'] !== '254712345678' || $body['sender_name'] !== 'Test'
            || !in_array('h_api_key: testkey',$options[CURLOPT_HTTPHEADER],true)) throw new RuntimeException('Request mismatch');
    }
    $log = file_get_contents(BASE_PATH.'/storage/logs/sms.log');
    if (substr_count($log,'ACCEPTED') !== 2 || substr_count($log,'FAILED') !== 4
        || preg_match('/sensitive|testkey|712345678/', $log)) throw new RuntimeException('Unexpected log contents');
    echo "SMS transport, status and privacy checks passed.\n";
} finally {
    @unlink(BASE_PATH.'/storage/logs/sms.log');
    @rmdir(BASE_PATH.'/storage/logs');
    @rmdir(BASE_PATH.'/storage');
    unlink(BASE_PATH.'/config/sms.php');
    rmdir(BASE_PATH.'/config');
    rmdir(BASE_PATH);
    rmdir($root);
}
