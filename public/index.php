<?php

date_default_timezone_set('UTC');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_once __DIR__.'/../src/policy.php';
set_exception_handler(static function(Throwable $e) {
    error_log('Relay request error: '.get_class($e));
    cp_json(500, ['error'=>'internal']);
});
if ($method === 'GET' && $path === '/healthz') cp_json(200, ['ok'=>true]);
if ($method === 'GET' && $path === '/readyz') {
    if ((cp_config()['verifier_bin'] ?? '') === 'local-jvm') {
        $probe = @stream_socket_client('tcp://127.0.0.1:9173', $errno, $errstr, 1);
        if (!$probe) cp_json(503, ['ok'=>false]);
        fclose($probe);
    }
    cp_db()->query('SELECT 1 FROM cs_blobs LIMIT 1');
    cp_json(200, ['ok'=>true]);
}
if ($method === 'GET' && $path === '/metrics') cs_stats();
$routes = [
    'POST /v1/blob/start' => 'blob.php',
    'POST /v1/blob/put' => 'blob.php',
    'POST /v1/blob/get' => 'blob.php',
    'POST /v1/challenge'       => 'challenge.php',
    'POST /v1/register-device' => 'register_device.php',
    'POST /v1/send'            => 'send.php',
    'POST /v1/inbox'           => 'inbox.php',
    'POST /v1/ack'             => 'ack.php',
    'POST /v1/report'          => 'report.php',
    'POST /v1/pair/offer'      => 'pair_offer.php',
    'POST /v1/pair/accept'     => 'pair_accept.php',
    'POST /v1/pair/status'     => 'pair_status.php',
    'POST /v1/sealed/register-device'    => 'sealed_register_device.php',
    'POST /v1/sealed/register-mailboxes' => 'sealed_register_mailboxes.php',
    'POST /v1/sealed/send'               => 'sealed_send.php',
    'POST /v1/sealed/inbox'              => 'sealed_inbox.php',
    'POST /v1/sealed/ack'                => 'sealed_ack.php',
];

$key = $method . ' ' . $path;
if (!isset($routes[$key])) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'not_found']);
    exit;
}

cs_limit();
require __DIR__ . '/../src/handlers/' . $routes[$key];
