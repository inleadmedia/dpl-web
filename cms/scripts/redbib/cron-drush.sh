#!/usr/bin/env bash
# Run Drupal cron via Drush (for system crontab or manual use).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="${REDBIB_CMS_ROOT:-$(cd "${SCRIPT_DIR}/../.." && pwd)}"
DRUSH="${CMS_ROOT}/vendor/bin/drush"
URI="${REDBIB_URI:-}"

if [[ ! -x "${DRUSH}" ]]; then
  echo "Drush not found: ${DRUSH}" >&2
  exit 1
fi

cd "${CMS_ROOT}"

if [[ -n "${URI}" ]]; then
  exec "${DRUSH}" cron --uri="${URI}"
fi

exec "${DRUSH}" cron