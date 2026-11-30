# EONEXT Acta exchange

Imports published events from the Acta Cultura exchange API into
`organization_event` entities, updates changed events and approves them
through the event engine workflow.

## Configuration

Set in `settings.php` (or the environment variable in brackets):

- `eonext_acta_exchange.api_key` (`ACTA_EXCHANGE_API_KEY`): API token.
  Never commit it.
- `eonext_acta_exchange.base_url`: API base URL. Defaults to the test API.
- `eonext_acta_exchange.owner_uid` (`ACTA_EXCHANGE_OWNER_UID`): user that
  owns imported events.
- `eonext_acta_exchange.approver_uid` (`ACTA_EXCHANGE_APPROVER_UID`): user
  that approves imported events. Must have a role allowed to approve.
- `eonext_acta_exchange.sync_interval`: minimum seconds between cron runs.
  Defaults to 3600.

Both users must exist; the sync stops with an error otherwise.

## Operation

- Cron runs the sync at most once per `sync_interval`. A failed attempt
  counts toward that interval.
- The admin form at Configuration, Content, Acta Cultura event sync runs
  the sync manually.
- `drush acta-exchange:sync` (alias `aes`) runs the same import from the CLI.
- Only one sync runs at a time. A second run fails with "already running"
  and the lock expires after 30 minutes if a run dies without releasing it.
- Each event is linked by `field_acta_id` and a key/value mapping
  (fingerprint, image url) in collection `eonext_acta_exchange`.
- Mapping is saved as soon as the organization event is created so a failed
  approval does not create duplicates on the next run.
- Events removed from the API are reported, not deleted.
- The status report (`/admin/reports/status`) shows API configuration,
  owner and approver, and the last sync.

## Images

- Only `https` URLs whose host resolves to public addresses are downloaded.
- Up to three redirects are followed. Each Location is checked the same way.
- The download stops at 8 MB.
- If an image cannot be stored, the event is still saved without that image.
- Files are named `acta-<sha1 of URL>.<ext>` in `public://acta-cultura`.

## Known limitations

- Events that disappear from the API stay published until handled manually.
- No automated tests yet.
