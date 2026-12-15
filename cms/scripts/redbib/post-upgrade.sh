#!/usr/bin/env bash
# Redbridge-specific cleanup after `task drupal:upgrade` (EONEXT-445 feedback).
# Safe to re-run. core.extension is import-ignored, so uninstalls survive `cim`.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CMS_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
DRUSH="${DRUSH:-${CMS_ROOT}/vendor/bin/drush}"

# Feature modules Redbridge does not use. dpl_fbs, dpl_fbi, dpl_login,
# dpl_react_apps (and its dependencies), dpl_favorites_list, dpl_patron_reg,
# dpl_patron_menu and dpl_search stay: opening hours, the novel header and
# the login flow depend on them. dpl_redia_legacy stays: it serves the public
# /opening_hours/instances API.
UNUSED_MODULES=(
  dpl_patron_redirect
  dpl_go
  next
  bnf_client
  bnf
  dpl_graphql
  dpl_unilogin
  dpl_webform
  webform_ui
  webform
  dpl_something_similar
  dpl_mapp
  dpl_publication
  dpl_url_proxy
  dpl_event
  recurring_events
  eonext_eresource
  devel
)

echo "==> Redbridge (redbib) post-upgrade"
"${DRUSH}" php:script "${SCRIPT_DIR}/set-calendar-locale.php"
"${DRUSH}" php:script "${SCRIPT_DIR}/fix-cql-search-field-schema.php"
"${DRUSH}" php:script "${SCRIPT_DIR}/delete-events-and-ematerial.php"
"${DRUSH}" php:script "${SCRIPT_DIR}/prepare-module-uninstall.php"

enabled="$("${DRUSH}" pm:list --status=enabled --type=module --field=name)"
to_uninstall=()
for module in "${UNUSED_MODULES[@]}"; do
  if grep -qx "${module}" <<<"${enabled}"; then
    to_uninstall+=("${module}")
  fi
done
if ((${#to_uninstall[@]})); then
  "${DRUSH}" pm:uninstall -y "${to_uninstall[@]}"
fi
"${DRUSH}" php:script "${SCRIPT_DIR}/purge-deleted-fields.php"

"${DRUSH}" cr
echo "==> Post-upgrade finished"
