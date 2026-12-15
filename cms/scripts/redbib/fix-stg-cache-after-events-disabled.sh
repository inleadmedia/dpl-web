#!/usr/bin/env bash
# Unblock drush cr on Redbib stg after dpl_event / recurring_events removal left
# Search API "Events" indexes and views pointing at eventinstance/eventseries.
#
# Also ensure eonext_translation ServiceProvider exists (no dpl_go.go_site).
#
# Usage:
#   cd …/cms
#   ./scripts/redbib/fix-stg-cache-after-events-disabled.sh
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DRUSH="${DRUSH:-${CMS_ROOT}/vendor/bin/drush}"
URI="${REDBIB_URI:-https://redbib-eonext.stg.inlead.dev}"
SP="${CMS_ROOT}/web/modules/custom/eonext_translation/src/EonextTranslationServiceProvider.php"

if [[ ! -f "${SP}" ]]; then
  echo "ERROR: Missing ${SP} — deploy eonext_translation ServiceProvider from repo first."
  exit 1
fi

echo "==> Removing Events search stack (disabled index config still breaks Views rebuild)…"
EVENT_FACETS=(
  facets.facet.branch
  facets.facet.event_categories
  facets.facet.event_date
  facets.facet.audience
)
for cfg in "${EVENT_FACETS[@]}" views.view.events; do
  if "${DRUSH}" config:get "${cfg}" --uri="${URI}" >/dev/null 2>&1; then
    "${DRUSH}" config:delete -y "${cfg}" --uri="${URI}"
    echo "  deleted ${cfg}"
  fi
done
if "${DRUSH}" config:get search_api.index.events --uri="${URI}" >/dev/null 2>&1; then
  if ! "${DRUSH}" config:delete -y search_api.index.events --uri="${URI}" 2>/dev/null; then
    echo "  config:delete failed — removing search_api.index.events via SQL"
    "${DRUSH}" sql:query --uri="${URI}" "DELETE FROM config WHERE name = 'search_api.index.events'"
  fi
  if "${DRUSH}" config:get search_api.index.events --uri="${URI}" >/dev/null 2>&1; then
    echo "ERROR: search_api.index.events still present."
    exit 1
  fi
  echo "  deleted search_api.index.events"
fi
# Content + Events index: disable only (editorial search may still use nodes).
if "${DRUSH}" config:get search_api.index.content_events status --uri="${URI}" 2>/dev/null | grep -q 'true'; then
  "${DRUSH}" config:set -y search_api.index.content_events status 0 --uri="${URI}"
  echo "  disabled search_api.index.content_events"
fi

echo "==> Cache rebuild…"
"${DRUSH}" cr --uri="${URI}"
echo "Done."