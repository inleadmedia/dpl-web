#!/usr/bin/env bash
# Install system crontab to run Drupal cron via Drush on Redbib staging.
# Run once on the stg server as the site user (e.g. redbib):
#   ./scripts/redbib/install-stg-crontab.sh
set -euo pipefail

CMS_ROOT="${REDBIB_CMS_ROOT:-/home/redbib/redbib-eonext.stg.inlead.dev/public_html/cms}"
URI="${REDBIB_URI:-https://redbib-eonext.stg.inlead.dev}"
LOG_DIR="${REDBIB_CRON_LOG_DIR:-/home/redbib/logs}"
LOG_FILE="${LOG_DIR}/drush-cron.log"
CRON_SCRIPT="${CMS_ROOT}/scripts/redbib/cron-drush.sh"
MARKER="scripts/redbib/cron-drush.sh"

if [[ ! -f "${CRON_SCRIPT}" ]]; then
  echo "Missing ${CRON_SCRIPT} — deploy cms/ first." >&2
  exit 1
fi

chmod +x "${CRON_SCRIPT}"

mkdir -p "${LOG_DIR}"

CRON_LINE="*/15 * * * * REDBIB_CMS_ROOT=${CMS_ROOT} REDBIB_URI=${URI} ${CRON_SCRIPT} >> ${LOG_FILE} 2>&1"

EXISTING="$(crontab -l 2>/dev/null || true)"
if echo "${EXISTING}" | grep -Fq "${MARKER}"; then
  echo "Crontab already contains Redbib Drush cron (${MARKER})."
  echo "Current matching line:"
  echo "${EXISTING}" | grep "${MARKER}" || true
  exit 0
fi

{
  echo "${EXISTING}"
  echo "${CRON_LINE}"
} | crontab -

echo "Installed crontab (every 15 minutes, Drush cron):"
echo "  ${CRON_LINE}"
echo ""
echo "Test now:"
echo "  REDBIB_CMS_ROOT=${CMS_ROOT} REDBIB_URI=${URI} ${CRON_SCRIPT}"
echo "  cd ${CMS_ROOT} && ./vendor/bin/drush state:get system.cron_last"