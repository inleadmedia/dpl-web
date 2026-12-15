#!/usr/bin/env bash
# Read-only staging QA checks for EONEXT-445 (comment 122104).
# Usage (stg CLI or DDEV): ./scripts/redbib/stg-qa-verify.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DRUSH="${DRUSH:-${CMS_ROOT}/vendor/bin/drush}"

fail=0

check() {
  local label="$1"
  shift
  if "$@"; then
    echo "OK  ${label}"
  else
    echo "FAIL ${label}"
    fail=1
  fi
}

echo "==> EONEXT-445 stg QA verify"
echo -n "Drupal version: "
"${DRUSH}" status --field=drupal-version
echo ""

check "Drupal >= 11.4.14" bash -c '
  ver=$('"${DRUSH}"' status --field=drupal-version)
  php -r "
    \$w = array_map(\"intval\", explode(\".\", \$argv[1]));
    \$t = [11, 4, 14];
    for (\$i = 0; \$i < 3; \$i++) {
      if ((\$w[\$i] ?? 0) > \$t[\$i]) { exit(0); }
      if ((\$w[\$i] ?? 0) < \$t[\$i]) { exit(1); }
    }
    exit(0);
  " "$ver"
'

check "eonext_translation.settings exists" \
  "${DRUSH}" config:get eonext_translation.settings translation_type --format=string

check "cron has run at least once" bash -c '
  last=$('"${DRUSH}"' state:get system.cron_last --format=string 2>/dev/null || echo 0)
  [ -n "$last" ] && [ "$last" != "0" ]
'

echo ""
echo "Enabled modules (review manually for Go/BNF/FBS/webform):"
"${DRUSH}" pm:list --status=enabled --format=list | egrep -i 'go|bnf|fbs|unilogin|webform|e_resource|recurring_events|eonext_opening_hours_cleanup' || true

echo ""
"${DRUSH}" php:eval '
try {
  \Drupal::service("router.route_provider")->getRouteByName("view.event_series_admin.page_1");
  echo "NOTE event_series_admin route exists (events lane)\n";
} catch (\Exception $e) {
  echo "OK   event_series_admin route absent (expected without events)\n";
}
$c = \Drupal::moduleHandler()->moduleExists("eonext_opening_hours_cleanup");
echo $c ? "OK   eonext_opening_hours_cleanup enabled\n" : "NOTE eonext_opening_hours_cleanup not enabled (merge PR #85 first)\n";
'

echo ""
if [ "$fail" -eq 0 ]; then
  echo "==> Automated checks passed (manual: status report, path UI, branch translation)."
else
  echo "==> Some automated checks failed — see EONEXT-445-stg-qa-checklist.md"
  exit 1
fi