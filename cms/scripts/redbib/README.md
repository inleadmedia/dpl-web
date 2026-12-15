# Redbridge (`redbib`) pre-upgrade

Prepares an older Redbridge staging database so `task drupal:upgrade` in `cms/Taskfile.yaml` can run without overwriting library-specific configuration.

**Staging QA (EONEXT-445 comment 122104):** see [EONEXT-445-stg-qa-checklist.md](./EONEXT-445-stg-qa-checklist.md) for the post-upgrade checklist (core bump, status report, modules, translation, path cleanup, OH cron, prod).

## Order of operations

1. Ensure DDEV uses the `redbib` database (`DPL_DDEV_DATABASE=redbib` in `.ddev/config.local.yaml`).
2. Import a clean dump:
   ```bash
   ddev import-db --database=redbib --file=~/db-dumps/dpl-web/redbib.sql.gz
   ```
3. Run the pre-upgrade script **inside DDEV** (from `cms/`):
   ```bash
   ddev exec bash -c 'cd /var/www/html/cms && ./scripts/redbib/pre-upgrade.sh'
   ```
4. Run the normal upgrade (React/Go optional in this workspace). Use `SKIP_LANGUAGE_IMPORT=true` when FTP translation fetch is unavailable; Drush may still print locale batch JSON during `updb` and cause `task` to exit 1 even though the site is healthy—confirm with `drush cr`, `curl`, and `drush config:status`:
   ```bash
   ddev exec bash -c 'cd /var/www/html/cms && SKIP_REACT_BUILD=true SKIP_GO_DEPLOY=true SKIP_LANGUAGE_IMPORT=true task -t Taskfile.yaml drupal:upgrade'
   ```

5. Run the post-upgrade cleanup (calendar locale, CQL search field schema, removes events/e-material content and unused modules):
   ```bash
   ddev exec bash -c 'cd /var/www/html/cms && ./scripts/redbib/post-upgrade.sh'
   ```
   On stg/prod run `./scripts/redbib/post-upgrade.sh` from `cms/` with the site's Drush (set `DRUSH=` if it is not `vendor/bin/drush`). It is safe to re-run.

## What the script does

1. **Core schema** – adds `router.alias` and `locale_file.hash` before `drupal:upgrade` enables modules (matches core updates 11201 / locale 11401 on old dumps).
2. **GraphQL users** – skips `dpl_update_update_10052` so `dpl_consumers_deploy_10002` can create `bnf_graphql` / `go_graphql` (env passwords in `settings.ddev-local.php`).
3. **simple_oauth** – repairs a half-applied `simple_oauth_update_8605` when present; otherwise leaves 8605 to `updb`.
4. **GO stub** – enables `next` if needed and creates `next_site` `go` for updates 10053/10058 (Redbridge does not run GO; stub only satisfies hooks).
5. **Skipped updates** – marks schema versions for updates that fail on this dump (`address_dawa` 10064, EN events 10074, `facets_date_range` 10075).
6. **Service messages** – enables `dpl_service_message`, creates `service_message` node type from sync if missing, then installs `field_svcmsg_*` storage/fields (required on every page; configs stay import-ignored during `cim`).
7. **Opening hours API** – installs `field_agency_branch_id` on branch nodes when missing (`dpl_opening_hours` REST).
8. **Branch address (hero)** – enables `dk_address`, installs `field_address_gsearch`, copies `field_address` into it as freetext, and aligns `node.branch.default` view display with `config/sync` so the novel hero can render Address (no theme changes).
9. **config_ignore** – loads `config_ignore.settings` from `config/sync` (including Redbridge-specific import ignores).

## Dev-only settings (`settings.ddev-local.php`, git-excluded)

- Reverse proxy headers so absolute URLs use `https://` on the Coder public URL (fixes opening hours mixed content).
- `putenv()` for GraphQL/GO deploy-hook secrets (`BNF_GRAPHQL_*`, `GO_GRAPHQL_*`, `MOBILE_GRAPHQL_*`, `NEXT_PUBLIC_GO_GRAPHQL_CONSUMER_USER_PASSWORD`, `DRUPAL_REVALIDATE_SECRET`) when not set in the environment (random dev values; not production secrets).
- `$settings['config_exclude_modules']` includes `bnf`, `bnf_client`, `bnf_server`, and `dpl_go` so BNF/GO config is not merged into exports on this lane.

## Refreshing config_ignore import list

After code changes, regenerate ignore entries from a DB that has completed `updb`:

```bash
ddev drush config:status --state=Different --format=list > /tmp/redbib-ignore-candidates.txt
ddev drush config:status --state='Only in DB' --format=list >> /tmp/redbib-ignore-candidates.txt
cp /tmp/redbib-ignore-candidates.txt cms/scripts/redbib/config-ignore-import-candidates.txt
ddev exec bash -c 'cp /var/www/html/cms/scripts/redbib/config-ignore-import-candidates.txt /tmp/redbib-ignore-candidates.txt && ./vendor/bin/drush php:script /var/www/html/cms/scripts/redbib/merge-config-ignore.php'
```

Review the diff in `config/sync/config_ignore.settings.yml` before committing.

## Cron (Drush)

**Staging** — on the server as the `redbib` user (after code is deployed):

```bash
cd /home/redbib/redbib-eonext.stg.inlead.dev/public_html/cms
./scripts/redbib/install-stg-crontab.sh
```

That adds a **15-minute** crontab entry calling [`cron-drush.sh`](./cron-drush.sh). Override paths with `REDBIB_CMS_ROOT`, `REDBIB_URI`, `REDBIB_CRON_LOG_DIR` if needed.

Manual run: `REDBIB_URI=https://redbib-eonext.stg.inlead.dev ./scripts/redbib/cron-drush.sh`

**Trusted hosts** — Staging and production hostnames are set in [`web/sites/default/redbib.settings.php`](../web/sites/default/redbib.settings.php), which `settings.php` loads when `LAGOON` is unset. After deploy, confirm **Administration → Reports → Status** shows Trusted Host Settings as enabled.

**DDEV** — optional `web_extra_daemons` in `.ddev/config.local.yaml` runs `drush cron` every 15 minutes in the web container (see comment in that file).