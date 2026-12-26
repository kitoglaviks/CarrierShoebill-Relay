<?php
require_once __DIR__.'/../auth.php';
require_once __DIR__.'/../policy.php';

const CHUNK = 2097152;
$input = cp_input();
$db = cp_db();
$cfg = cp_config();
$dir = $cfg['blob_dir'] ?? '/data';
if ($path === '/v1/blob/start') {
    $owner = cp_authenticate($input);
    $size = (int)($input['size'] ?? 0);
    if ($size < 1 || $size > 1073741824) cp_json(413, ['error'=>'bad_size']);
    cs_lock('cs_reserve');
    $total = (int)$db->query('SELECT COALESCE(SUM(bytes_reserved),0) FROM cs_blobs')->fetchColumn();
    $query = $db->prepare('SELECT COALESCE(SUM(bytes_reserved),0),COUNT(*) FROM cs_blobs WHERE owner_fpr=?');
    $query->execute([$owner]);
    [$mine, $count] = $query->fetch(PDO::FETCH_NUM);
    if ($count >= 64 || $mine + $size > ($cfg['owner_quota'] ?? 3221225472)) cp_json(429, ['error'=>'quota']);
    if ($total + $size > ($cfg['blob_quota'] ?? 64424509440) || disk_free_space($dir) < $size + 67108864) {
        cp_json(507, ['error'=>'full']);
    }
    $id = bin2hex(random_bytes(32));
    $write = bin2hex(random_bytes(32));
    $db->prepare('INSERT INTO cs_blobs VALUES (?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR))')
       ->execute([$id, $owner, hash('sha256',$write), $size]);
    if (!mkdir("$dir/$id", 0700)) cp_json(507, ['error'=>'storage']);
    cp_json(200, ['id'=>$id, 'write'=>$write]);
}
$id = $input['id'] ?? '';
$i = $input['index'] ?? null;
if (!is_string($id) || !preg_match('/^[0-9a-f]{64}$/D',$id) || !is_int($i) || $i < 0 || $i >= 512) {
    cp_json(400, ['error'=>'bad_part']);
}
$q = $db->prepare('SELECT * FROM cs_blobs WHERE id=? AND expires_at>UTC_TIMESTAMP()');
$q->execute([$id]);
$row = $q->fetch();
if (!$row || $i * CHUNK >= $row['bytes_reserved']) cp_json(404, ['error'=>'expired']);
$file = "$dir/$id/$i";
if ($path === '/v1/blob/get') {
    $data = @file_get_contents($file);
    if ($data === false) cp_json(404, ['error'=>'missing']);
    cp_json(200, ['data'=>base64_encode($data)]);
}
if (!hash_equals($row['write_hash'], hash('sha256',(string)($input['write'] ?? '')))) cp_json(403, ['error'=>'denied']);
$data = base64_decode((string)($input['data'] ?? ''), true);
if ($data === false || strlen($data) !== min(CHUNK,$row['bytes_reserved'] - $i * CHUNK) + 16) {
    cp_json(400, ['error'=>'bad_length']);
}
cs_lock('cs_'.substr($id,0,50));
if (!is_file($file)) {
    if (file_put_contents($file.'.tmp', $data) !== strlen($data) || !rename($file.'.tmp',$file)) {
        @unlink($file.'.tmp');
        cp_json(507, ['error'=>'storage']);
    }
} elseif (!hash_equals(file_get_contents($file),$data)) {
    cp_json(409, ['error'=>'immutable']);
}
cp_json(200, ['ok'=>true]);
