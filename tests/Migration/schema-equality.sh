#!/usr/bin/env bash
# file generated with AI assistance: Claude Code - 2026-12-01 21:09:40 UTC
#
# Proves that two checkouts of the bundle produce the same PostgreSQL
# schema after every one of the bundle's migrations: runs
# schema-steps.php once per checkout, each in its own process, with its
# own vendor, its own kernel cache and its own empty database, and
# compares the dumps step by step. Fails with the diff of the first
# version whose schema differs and the migration output of both sides.
#
# Usage:
#   SCHEMA_OLD_DATABASE_URL=postgresql://.../neuron_schema_old?... \
#   SCHEMA_NEW_DATABASE_URL=postgresql://.../neuron_schema_new?... \
#     tests/Migration/schema-equality.sh <old-checkout> <new-checkout> \
#     [<out-dir>]
#
# Both databases must exist and be empty. Both checkouts need
# `composer install`. Versions that exist only in the new checkout (newer
# than the old one) are listed and not compared; the old versions must be
# the first versions of the new checkout.

set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ $# -lt 2 || $# -gt 3 ]]; then
    echo "usage: $0 <old-checkout> <new-checkout> [<out-dir>]" >&2
    exit 2
fi
old_checkout="$1"
new_checkout="$2"
out_dir="${3:-$(mktemp -d)}"

: "${SCHEMA_OLD_DATABASE_URL:?SCHEMA_OLD_DATABASE_URL is not set}"
: "${SCHEMA_NEW_DATABASE_URL:?SCHEMA_NEW_DATABASE_URL is not set}"
if [[ "$SCHEMA_OLD_DATABASE_URL" == "$SCHEMA_NEW_DATABASE_URL" ]]; then
    echo "schema-equality: both sides need their own database" >&2
    exit 2
fi

# Runs schema-steps.php for one side. TMPDIR keeps the kernel cache of
# the side apart: both test kernels cache under sys_get_temp_dir().
run_side() {
    local side="$1" checkout="$2" database_url="$3"
    local side_dir="$out_dir/$side"

    rm -rf "$side_dir"
    mkdir -p "$side_dir/tmp"
    echo "schema-equality: migrating the $side side ($checkout)"
    if ! DATABASE_URL="$database_url" TMPDIR="$side_dir/tmp" \
        php "$script_dir/schema-steps.php" "$checkout" "$side_dir"; then
        echo "schema-equality: the $side side failed; output of the" \
            "last migration step:" >&2
        local last_log
        last_log="$(find "$side_dir/log" -name '*.log' 2> /dev/null \
            | sort | tail -n 1 || true)"
        if [[ -n "$last_log" ]]; then
            echo "--- $last_log" >&2
            cat "$last_log" >&2
        fi
        exit 1
    fi
}

run_side old "$old_checkout" "$SCHEMA_OLD_DATABASE_URL"
run_side new "$new_checkout" "$SCHEMA_NEW_DATABASE_URL"

mapfile -t old_versions < "$out_dir/old/versions.txt"
mapfile -t new_versions < "$out_dir/new/versions.txt"

if [[ ${#old_versions[@]} -eq 0 ]]; then
    echo "schema-equality: the old side has no versions" >&2
    exit 1
fi
if [[ ${#new_versions[@]} -lt ${#old_versions[@]} ]]; then
    echo "schema-equality: the new side has fewer versions" \
        "(${#new_versions[@]}) than the old side (${#old_versions[@]})" >&2
    diff -u "$out_dir/old/versions.txt" "$out_dir/new/versions.txt" >&2 \
        || true
    exit 1
fi

for i in "${!old_versions[@]}"; do
    if [[ "${old_versions[$i]}" != "${new_versions[$i]}" ]]; then
        echo "schema-equality: version $((i + 1)) differs:" \
            "old ${old_versions[$i]}, new ${new_versions[$i]}" >&2
        exit 1
    fi

    name="$(printf '%02d-%s' $((i + 1)) "${old_versions[$i]##*\\}")"
    old_dump="$out_dir/old/$name.txt"
    new_dump="$out_dir/new/$name.txt"
    for dump in "$old_dump" "$new_dump"; do
        if [[ ! -f "$dump" ]]; then
            echo "schema-equality: missing dump $dump" >&2
            exit 1
        fi
    done

    if ! diff -u --label "old/$name" --label "new/$name" \
        "$old_dump" "$new_dump" > "$out_dir/first.diff"; then
        {
            echo "::error::Schema differs after ${old_versions[$i]}" \
                "(step $((i + 1)) of ${#old_versions[@]})"
            echo "schema-equality: the schema differs after" \
                "${old_versions[$i]} (step $((i + 1)) of" \
                "${#old_versions[@]}); the steps before are identical."
            echo
            echo "=== diff (- old side, + new side)"
            cat "$out_dir/first.diff"
            echo
            echo "=== migration output, old side"
            cat "$out_dir/old/log/$name.log"
            echo
            echo "=== migration output, new side"
            cat "$out_dir/new/log/$name.log"
        } >&2
        exit 1
    fi
done
rm -f "$out_dir/first.diff"

for ((i = ${#old_versions[@]}; i < ${#new_versions[@]}; i++)); do
    echo "schema-equality: not compared (new side only):" \
        "${new_versions[$i]}"
done

echo "schema-equality: identical schema after each of the" \
    "${#old_versions[@]} versions (dumps in $out_dir)"
