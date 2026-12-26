#!/bin/bash
set -euo pipefail
suffix=$RANDOM-$$
net=cs-test-$suffix
db=cs-db-$suffix
api=cs-server-$suffix
token=$(openssl rand -hex 32)
export TEST_INVITE=$(openssl rand -hex 32)
invite_hash=$(printf '%s' "$TEST_INVITE" | sha256sum | cut -d' ' -f1)
lib=$(mktemp -d)
trap 'rm -rf "$lib"; docker logs "$api" || true; docker rm -fv "$api" "$db" || true; docker network rm "$net" || true' EXIT
docker network create "$net"
docker run -d --name "$db" --network "$net" --network-alias db -e MYSQL_DATABASE=shoebill -e MYSQL_USER=shoebill \
    -e MYSQL_PASSWORD="$token" -e MYSQL_RANDOM_ROOT_PASSWORD=yes mysql:8.4
for i in {1..60}; do
    if docker exec "$db" mysql -h127.0.0.1 -ushoebill -p"$token" shoebill -e 'SELECT 1' 2>/dev/null; then break; fi
    sleep 2
done
docker run -d --name "$api" --network "$net" -p 127.0.0.1:19080:8080 --cap-drop ALL \
    -e DB_PASSWORD="$token" -e METRICS_TOKEN="$token" -e REGISTRATION=invite -e INVITE_SHA256="$invite_hash" cs-relay:test
base=http://127.0.0.1:19080
curl -fsS --retry 20 --retry-delay 2 --retry-all-errors "$base/readyz"
curl -fsS "$base/healthz"
curl -fsS -H "Authorization: Bearer $token" "$base/metrics" | grep carriershoebill_reserved_bytes
test "$(curl -s -o /dev/null -w '%{http_code}' "$base/metrics")" = 404
fpr=$(openssl rand -hex 32)
curl -fsS -d "{\"fpr\":\"$fpr\"}" "$base/v1/challenge" | grep nonce
test "$(curl -s -o /dev/null -w '%{http_code}' -d "{\"fpr\":\"$fpr\",\"nonce\":\"x\",\"sig\":\"x\",\"pubkey\":\"x\",\"device_id\":\"${fpr:0:32}\"}" "$base/v1/register-device")" = 403
docker cp "$api:/opt/cs-verify/lib/." "$lib"
java -cp "$lib/*" tests/Smoke.java
docker exec "$api" shoebill reap
