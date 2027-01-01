#!/usr/bin/env bash
# A clean release rehearsal. Never switches the live site or writes to a remote DB.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
[[ ${AIVISIORY_ENV:-} == test && ${AIVISIORY_DISPOSABLE_DB:-} == YES ]] || exit 77
[[ ${AIVISIORY_DSN:-} =~ ^mysql:host=127\.0\.0\.1\;port=[0-9]+\;dbname=aivisiory_integration_test\;charset=utf8mb4$ ]] || exit 77
[[ $# == 2 && $1 =~ ^[a-f0-9]{40}$ && -d $2 ]] || exit 64
parent=$(realpath "$2")
[[ $(stat -c %u "$parent") == "$UID" && $(stat -c %a "$parent") == 700 ]] || exit 77
exec 8>"$parent/.rehearse.lock"
flock -n 8 || exit 75
bash scripts/prepare_release.sh "$1" "$parent"
cd "$parent/$1"
[[ $(cat REVISION) == "$1" ]]
sha256sum -c --quiet SHA256SUMS
# A run against an already migrated database cannot prove a fresh install.
php scripts/migrate.php --apply | tee "$parent/$1.first"
awk '/^APPLIED / {print $2}' "$parent/$1.first" | diff - <(awk '/^PLAN / {print $2}' migration-plan.txt)
if grep -Eq '^(PENDING|SKIP) ' "$parent/$1.first"; then exit 1; fi
php scripts/migrate.php --status > "$parent/$1.status"
php scripts/migrate.php --apply > "$parent/$1.replay"
for check in status replay;do
    file="$parent/$1.$check"
    # Every entry must be accounted for, including in the second run.
    grep '^SKIP ' "$file" | sed 's/^SKIP //' | diff - <(awk '/^PLAN / {print $2}' migration-plan.txt)
    if grep -Eq '^(PENDING|APPLY|APPLIED) ' "$file";then exit 1;fi
done
sha256sum -c --quiet SHA256SUMS
echo "PASS staged release $1 and repeatable MySQL migrations on disposable loopback DB"
