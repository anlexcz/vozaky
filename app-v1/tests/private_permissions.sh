#!/usr/bin/env bash
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
umask 077
mkdir -p "$tmp/storage/auth" "$tmp/storage/sessions" "$tmp/config" "$tmp/public"
touch "$tmp/config/credentials.php" "$tmp/storage/auth/limiter.json"
audit() { php app-v1/dev/audit-private.php "$tmp/storage" "$tmp/config" "$tmp/public"; }
expect_failure() {
  local rc=0
  audit || rc=$?
  [[ "$rc" == 1 ]]
}
audit
chmod 644 "$tmp/config/credentials.php"
expect_failure
chmod 600 "$tmp/config/credentials.php"
chmod 755 "$tmp/storage/auth"
expect_failure
chmod 700 "$tmp/storage/auth"
ln -s "$tmp/public" "$tmp/storage/auth/link"
expect_failure
rm "$tmp/storage/auth/link"
rmdir "$tmp/storage/sessions"
expect_failure
mkdir "$tmp/storage/sessions"
audit
echo 'Private permissions regression PASS'
