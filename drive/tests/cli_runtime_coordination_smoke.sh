#!/usr/bin/env bash
# Non-mutating contract checks for the planner. No systemd/AWS calls.
set -euo pipefail
root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
planner="$root/bin/plan_cli_runtime_coordination.sh"
bash -n "$planner"
expect_failure() {
  local output
  if output=$(bash "$planner" "$@" 2>&1); then
    echo "Unexpected successful plan" >&2; exit 1
  fi
  [[ "$output" == ERROR:* ]]
  [[ "$output" != *"[Service]"* ]]
}
expect_failure
expect_failure root /var/lib/arcadecloud-drive-tmp /var/lib/arcadecloud-disk-admission
expect_failure 'bad;user' /var/lib/a /var/lib/b
# Use current non-root identity when available; invalid path must fail
# before querying systemd or emitting any drop-in.
if [[ $(id -u) != 0 ]]; then
  expect_failure "$(id -un)" /tmp /var/lib/b
fi
echo "CLI runtime planner syntax and rejection contracts OK"
