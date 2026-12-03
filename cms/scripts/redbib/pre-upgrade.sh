#!/usr/bin/env bash
# Prepare the redbib database so `task drupal:upgrade` can run (run inside DDEV).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DRUSH="${DRUSH:-${CMS_ROOT}/vendor/bin/drush}"

run_php() {
  local script="$1"
  "${DRUSH}" php:script "${script}"
}

echo "==> Redbridge (redbib) pre-upgrade"
run_php "${SCRIPT_DIR}/fix-router-alias.php"
run_php "${SCRIPT_DIR}/fix-locale-schema.php"
run_php "${SCRIPT_DIR}/skip-dpl-update-10052.php"
run_php "${SCRIPT_DIR}/fix-simple-oauth.php"
run_php "${SCRIPT_DIR}/ensure-next-site-go.php"
run_php "${SCRIPT_DIR}/skip-address-dawa-update.php"
run_php "${SCRIPT_DIR}/skip-dpl-update-10074.php"
run_php "${SCRIPT_DIR}/skip-facets-date-range-update.php"
run_php "${SCRIPT_DIR}/ensure-service-message-fields.php"
run_php "${SCRIPT_DIR}/ensure-library-agency-branch-field.php"
run_php "${SCRIPT_DIR}/ensure-branch-address-gsearch-field.php"
run_php "${SCRIPT_DIR}/populate-branch-address-gsearch.php"
run_php "${SCRIPT_DIR}/ensure-branch-view-display-address.php"
run_php "${SCRIPT_DIR}/apply-config-ignore-from-sync.php"
run_php "${SCRIPT_DIR}/skip-redbib-deploy-hooks.php"
echo "==> Pre-upgrade finished"