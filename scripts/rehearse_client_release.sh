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
# Exercise only the shipped application. Keep fixtures outside the release and
# forbid PHP from falling back to src/config in the checkout.
probe=$(mktemp -d "$parent/.probe.XXXXXXXX")
trap 'rm -rf -- "$probe"' EXIT
tests=(service_outcomes.php service_cases32.php service_launch_pairs.php service_oracles32.php
       service_render_matrix.php integration/client_store_evidence.php integration/service_matrix32.php)
git archive "$1" tests/fixtures tests/support/{ServiceCases32,LargeDatasetFixture,Eight33,Shop33}.php \
    "${tests[@]/#/tests/}" | tar -xf - -C "$probe" --no-same-owner
for dir in src config resources scripts public; do ln -s "$parent/$1/$dir" "$probe/$dir"; done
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
(
    cd "$probe"
    for test in "${tests[@]}"; do
        php -d open_basedir="$probe:$parent/$1" -d allow_url_fopen=0 -d memory_limit=128M \
            -d error_reporting=-1 -d display_errors=stderr "tests/$test" 2>>"$probe/diagnostics" || {
                cat "$probe/diagnostics" >&2
                exit 1
            }
    done
    if [[ -s diagnostics ]]; then cat diagnostics >&2; exit 1; fi
)
sha256sum -c --quiet SHA256SUMS
echo "PASS staged release $1 and repeatable MySQL migrations on disposable loopback DB"
