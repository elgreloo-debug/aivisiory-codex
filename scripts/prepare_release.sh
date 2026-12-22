#!/usr/bin/env bash
# Stage a private release only. No credentials, network, DB connection or traffic switch.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
if [[ $# -ne 2 || ! $1 =~ ^[0-9a-f]{40}$ || ! -d $2 ]]; then
  echo 'Usage: bash scripts/prepare_release.sh FULL_HEAD_SHA PRIVATE_RELEASE_DIRECTORY' >&2
  exit 2
fi
sha=$(git rev-parse --verify HEAD)
[[ $1 == "$sha" ]] || { echo 'Unexpected revision' >&2; exit 2; }
parent=$(realpath "$2")
[[ "$parent" != "$(pwd)" && "$parent/" != "$(pwd)/"* && $(stat -c %u "$parent") == "$UID" && $(stat -c %a "$parent") == 700 ]] || exit 3
exec 9>"$parent/.stage.lock"
flock -n 9 || exit 4
target="$parent/$sha"
[[ ! -e $target && ! -L $target ]] || exit 5
stage=$(mktemp -d "$parent/.stage.XXXXXXXX")
trap 'if [[ -d "$stage" ]]; then rm -rf -- "$stage"; fi' EXIT
paths=(public src sql resources content/public config 'scripts/*.php' ':!config/account.example.env')
git ls-tree -r "$sha" -- public src sql resources content/public config scripts > "$stage/tree"
if grep -Eqv '^100(644|755) blob ' "$stage/tree"; then exit 6; fi
unlink "$stage/tree"
git archive --format=tar "$sha" -- "${paths[@]}" | tar -xf - -C "$stage" --no-same-owner
(
 cd "$stage"
 if [[ -n $(find public src sql resources content config scripts \( -name '.env*' -o -iname '*.env' -o -iname '*.pem' -o -iname '*.key' -o -iname '*.p12' -o -iname '*.pfx' -o -iname 'client_secret*' -o -iname 'service*account*.json' -o -type l \) -print -quit) ]]; then exit 7; fi
 test -f public/.htaccess
 test -f public/analysis_workspace.php
 test -f resources/fonts/DejaVuSans.ttf
 php -r 'if (in_array(false,require "scripts/runtime_requirements.php",true)) exit(8);'
 find public src config scripts -type f -name '*.php' -print0 | xargs -0 -n 1 -P 2 php -l >/dev/null
 php scripts/migrate.php --plan > migration-plan.txt
 grep -q '^PLAN ' migration-plan.txt
 printf '%s\n' "$sha" > REVISION
 find . -type f ! -name SHA256SUMS -print0 | LC_ALL=C sort -z | xargs -0 sha256sum > SHA256SUMS
 sha256sum --check --quiet SHA256SUMS
)
mv -T "$stage" "$target"
echo "PREPARED $sha (no database or traffic changes)"
