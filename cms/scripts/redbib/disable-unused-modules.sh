#!/usr/bin/env bash
# Disable modules Redbridge does not use (EONEXT-445 / stg QA).
# Drush only — no code changes. Review list before running on prod.
#
# Usage (stg):
#   cd …/cms
#   DRY_RUN=1 ./scripts/redbib/disable-unused-modules.sh   # show enabled matches
#   ./scripts/redbib/disable-unused-modules.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DRUSH="${DRUSH:-${CMS_ROOT}/vendor/bin/drush}"
URI="${REDBIB_URI:-https://redbib-eonext.stg.inlead.dev}"

# Dependents first, then bases. Drush will skip modules that are not enabled.
MODULES=(
  dpl_go
  next_graphql
  next
  bnf_server
  bnf_client
  bnf
  dpl_webform
  webform_ui
  webform
  dpl_event
  recurring_events_registration
  recurring_events_reminders
  recurring_events_views
  recurring_events_ical
  recurring_events
  dpl_unilogin
)

# KEEP ENABLED for Redbib opening hours (do not add to MODULES):
#   dpl_fbs, dpl_fbi, dpl_library_agency, dpl_library_token, dpl_opening_hours, eonext_opening_hours
# dpl_library_agency depends on dpl_fbs; dpl_opening_hours depends on dpl_library_agency.

echo "==> Redbib: modules to uninstall (if enabled)"
ENABLED=()
for m in "${MODULES[@]}"; do
  if "${DRUSH}" pm:list --status=enabled --format=list --uri="${URI}" 2>/dev/null | grep -qx "${m}"; then
    ENABLED+=("${m}")
    echo "  - ${m}"
  fi
done

if [[ ${#ENABLED[@]} -eq 0 ]]; then
  echo "No target modules are enabled."
  exit 0
fi

if [[ "${DRY_RUN:-}" == "1" ]]; then
  echo "DRY_RUN=1 — not uninstalling."
  exit 0
fi

echo ""
echo "==> Uninstalling (may take a few passes if dependencies block)…"
for attempt in 1 2 3 4; do
  REMAIN=()
  for m in "${ENABLED[@]}"; do
    if "${DRUSH}" pm:list --status=enabled --format=list --uri="${URI}" | grep -qx "${m}"; then
      REMAIN+=("${m}")
    fi
  done
  if [[ ${#REMAIN[@]} -eq 0 ]]; then
    echo "All target modules disabled."
    "${DRUSH}" cr --uri="${URI}"
    exit 0
  fi
  echo "Attempt ${attempt}: ${REMAIN[*]}"
  if ! "${DRUSH}" pm:uninstall -y "${REMAIN[@]}" --uri="${URI}" 2>&1; then
    echo "Some modules could not be uninstalled yet (see errors above)."
  fi
done

echo ""
echo "Still enabled from target list:"
"${DRUSH}" pm:list --status=enabled --format=list --uri="${URI}" | grep -iE '^(dpl_go|next|bnf|webform|recurring|dpl_event|dpl_fbs|dpl_unilogin)' || true
echo "Fix blockers manually, then re-run this script."
exit 1