<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/respond.php';

function cs_accept(string $mode, string $hash, string $invite): bool {
    return $mode === 'open' || ($mode === 'invite' && $invite !== '' &&
        hash_equals($hash, hash('sha256', $invite)));
}
function cs_registration(array $in): void {
    $cfg = cp_config();
    if (!cs_accept($cfg['registration'] ?? 'open', $cfg['invite_hash'] ?? '', (string)($in['invite'] ?? ''))) {
        cp_json(403, ['error'=>'registration_closed']);
    }
}
function cs_expiry(int $now, int $requested): int {
    return $requested > $now ? min($requested, $now + 3600) : $now + 3600;
}
function cs_limit(): void {
    $db = cp_db();
    $window = intdiv(time(), 60);
    $key = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'local') . ':' . $window);
    $db->prepare('INSERT INTO cs_buckets VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits=hits+1')
       ->execute([$key, $window]);
    $get = $db->prepare('SELECT hits FROM cs_buckets WHERE bucket=?');
    $get->execute([$key]);
    if ((int)$get->fetchColumn() > (cp_config()['requests_minute'] ?? 900)) {
        header('Retry-After: 60');
        cp_json(429, ['error'=>'rate_limit']);
    }
}
function cs_stats(): void {
    $token = cp_config()['metrics_token'] ?? '';
    if (strlen($token) < 24 || !hash_equals('Bearer '.$token, $_SERVER['HTTP_AUTHORIZATION'] ?? '')) {
        cp_json(404, ['error'=>'not_found']);
    }
    header('Content-Type: text/plain; version=0.0.4');
    $gauges = [
        'pending_messages'=>'SELECT (SELECT COUNT(*) FROM messages)+(SELECT COUNT(*) FROM sealed_messages)',
        'queue_bytes'=>'SELECT (SELECT COALESCE(SUM(size_bytes),0) FROM messages)+(SELECT COALESCE(SUM(size_bytes),0) FROM sealed_messages)',
        'reserved_bytes'=>'SELECT COALESCE(SUM(bytes_reserved),0) FROM cs_blobs',
        'overdue_blobs'=>'SELECT COUNT(*) FROM cs_blobs WHERE expires_at <= UTC_TIMESTAMP()',
        'registered_devices'=>'SELECT COUNT(*) FROM devices',
    ];
    foreach ($gauges as $name=>$sql) {
        $value = (int)cp_db()->query($sql)->fetchColumn();
        echo "# TYPE carriershoebill_$name gauge\ncarriershoebill_$name $value\n";
    }
    exit;
}
// Named locks live for the request (nonpersistent PDO). Do not use a client-supplied lock name.
function cs_lock(string $name): void {
    $q = cp_db()->prepare('SELECT GET_LOCK(?, 3)');
    $q->execute([$name]);
    if ((int)$q->fetchColumn() !== 1) cp_json(503, ['error'=>'busy']);
}
function cs_queue(int $size): void {
    cs_lock('cs_queue');
    $used = (int)cp_db()->query('SELECT (SELECT COALESCE(SUM(size_bytes),0) FROM messages)+(SELECT COALESCE(SUM(size_bytes),0) FROM sealed_messages)')->fetchColumn();
    if ($used + $size > (cp_config()['queue_quota'] ?? 4294967296)) cp_json(507, ['error'=>'queue_full']);
}
