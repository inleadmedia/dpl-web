<?php

declare(strict_types=1);

namespace Drupal\eonext_acta_exchange;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\dpl_event\EventState;
use Drupal\eonext_event_engine\EventApproval;
use Drupal\eonext_event_engine\OrganizationEventInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\workflow\Entity\WorkflowTransition;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Component\Datetime\TimeInterface;
use function Safe\json_encode;
use function Safe\preg_match;
use function Safe\preg_replace;
use function Safe\parse_url;

/**
 * Imports and syncs Acta Cultura events into the event engine.
 *
 * Each Acta event is mapped to one organization event. The mapping
 * (Acta id => organization event id, fingerprint, image url) is kept in the
 * key/value collection "eonext_acta_exchange". Events are never deleted here:
 * events that disappear from the API are only reported.
 */
final class ActaExchangeSync {

  use StringTranslationTrait;

  private const MAP_COLLECTION = 'eonext_acta_exchange';

  /**
   * Legacy map written by the one-off import (Acta id => event id).
   */
  private const LEGACY_COLLECTION = 'ee_acta_import';

  private const STATE_LAST_RUN = 'eonext_acta_exchange.last_run';

  private const STATE_LAST_ERROR = 'eonext_acta_exchange.last_error';

  private const IMAGE_DIRECTORY = 'public://acta-cultura';

  /**
   * Lock name and lifetime (seconds) guarding a sync run.
   */
  private const LOCK_NAME = 'eonext_acta_exchange.sync';
  private const LOCK_LIFETIME = 1800;

  /**
   * Maps Acta status keys to event engine states.
   */
  private const STATUS_MAP = [
    'active' => EventState::Active,
    'status_cf0a348a' => EventState::SoldOut,
    'status_8c848473' => EventState::Cancelled,
    'status_de8308c1' => EventState::TicketSaleNotOpen,
  ];

  private const TIMEZONE = 'Europe/Copenhagen';

  /**
   * Logger for the sync.
   */
  private readonly LoggerChannelInterface $logger;

  public function __construct(
    private readonly ActaExchangeClient $client,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileRepositoryInterface $fileRepository,
    private readonly FileSystemInterface $fileSystem,
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly AccountSwitcherInterface $accountSwitcher,
    private readonly LockBackendInterface $lock,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('eonext_acta_exchange');
  }

  /**
   * Runs an import/sync against the exchange API and returns a summary.
   *
   * Only one sync may run at a time (cron and the admin form share the lock).
   *
   * @return array{created: int, updated: int, unchanged: int, failed: int, messages: list<string>}
   *   Counters (created, updated, unchanged, failed) and a list of messages.
   *
   * @throws \RuntimeException
   *   When a sync is already running, the API cannot be read or no owner or
   *   approver is configured.
   */
  public function run(): array {
    if (!$this->lock->acquire(self::LOCK_NAME, self::LOCK_LIFETIME)) {
      throw new \RuntimeException('An Acta sync is already running.');
    }

    try {
      return $this->sync();
    }
    finally {
      $this->lock->release(self::LOCK_NAME);
    }
  }

  /**
   * Returns the summary of the last run, if any.
   *
   * @return array<string, mixed>|null
   *   Keys: time (int), summary (array).
   */
  public function lastRun(): ?array {
    return $this->state->get(self::STATE_LAST_RUN);
  }

  /**
   * Returns the last sync error from cron, the admin form, or Drush.
   *
   * @return array<string, mixed>|null
   *   Keys: time (int), message (string).
   */
  public function lastError(): ?array {
    return $this->state->get(self::STATE_LAST_ERROR);
  }

  /**
   * Performs the sync. Callers must hold the sync lock.
   *
   * @return array{created: int, updated: int, unchanged: int, failed: int, messages: list<string>}
   *   Counters and messages.
   */
  private function sync(): array {
    $owner_uid = $this->ownerUid();
    $this->loadUser($owner_uid, 'owner');
    $this->loadUser($this->approverUid(), 'approver');
    /** @var array{created: int, updated: int, unchanged: int, failed: int, messages: list<string>} $summary */
    $summary = [
      'created' => 0,
      'updated' => 0,
      'unchanged' => 0,
      'failed' => 0,
      'messages' => [],
    ];

    $events = $this->client->fetchAllEvents();
    $map = $this->map();
    $seen = [];

    foreach ($events as $event) {
      $acta_id = (string) $event['id'];
      $seen[$acta_id] = TRUE;

      try {
        $fingerprint = $this->fingerprint($event);
        $entry = $map[$acta_id] ?? NULL;
        $entity = $this->loadMappedEvent($acta_id, $entry);
        if ($entry !== NULL) {
          $map[$acta_id] = $entry;
        }

        if ($entity === NULL) {
          $entity = $this->createEvent($event, $owner_uid, $fingerprint);
          $map[$acta_id] = [
            'eeid' => (int) $entity->id(),
            'fingerprint' => $fingerprint,
            'image_url' => $event['image']['url'] ?? NULL,
          ];
          $summary['created']++;
          continue;
        }

        if (($entry['fingerprint'] ?? NULL) === $fingerprint) {
          if ($this->isApproved($entity)) {
            $summary['unchanged']++;
          }
          else {
            $this->approveIfNeeded($entity);
            $summary['updated']++;
          }
          continue;
        }

        $image_url = $event['image']['url'] ?? NULL;
        $previous_image = $entry['image_url'] ?? NULL;
        $has_image = !$entity->get('field_event_image')->isEmpty();
        // Legacy entries have no stored image url: keep their existing image.
        $import_image = is_string($image_url) && $image_url !== '' && (!$has_image || ($previous_image !== NULL && $image_url !== $previous_image));
        $image = NULL;
        if ($import_image) {
          $image = $this->tryImportImage($image_url, (string) $event['title'], $owner_uid);
          if ($image === NULL) {
            $import_image = FALSE;
          }
        }

        $this->applyValues($entity, $event, $image, $import_image, $owner_uid);
        $entity->save();
        $this->approveIfNeeded($entity);

        $map[$acta_id] = [
          'eeid' => (int) $entity->id(),
          'fingerprint' => $fingerprint,
          'image_url' => $image_url ?? $previous_image,
        ];
        $summary['updated']++;
        $this->saveEntry($acta_id, $map[$acta_id]);
      }
      catch (\Throwable $e) {
        $summary['failed']++;
        $summary['messages'][] = "Acta {$acta_id}: " . $e->getMessage();
        $this->logger->error('Acta event @id failed: @message', ['@id' => $acta_id, '@message' => $e->getMessage()]);
      }
    }

    $missing = array_diff_key($map, $seen);
    if ($missing) {
      $summary['messages'][] = count($missing) . ' imported event(s) are no longer published by the API and were left unchanged.';
    }

    $this->state->set(self::STATE_LAST_RUN, ['time' => $this->time->getRequestTime(), 'summary' => $summary]);
    $this->state->delete(self::STATE_LAST_ERROR);
    $this->logger->info('Acta sync: @created created, @updated updated, @unchanged unchanged, @failed failed.', [
      '@created' => $summary['created'],
      '@updated' => $summary['updated'],
      '@unchanged' => $summary['unchanged'],
      '@failed' => $summary['failed'],
    ]);

    return $summary;
  }

  /**
   * Creates a new organization event from an Acta event and approves it.
   *
   * @param array<string, mixed> $event
   *   Acta event.
   * @param int $owner_uid
   *   Owner user id.
   * @param string $fingerprint
   *   Content fingerprint used for change detection on later runs.
   */
  private function createEvent(array $event, int $owner_uid, string $fingerprint): OrganizationEventInterface {
    $image_url = $event['image']['url'] ?? NULL;
    $image = is_string($image_url) && $image_url !== ''
      ? $this->tryImportImage($image_url, (string) $event['title'], $owner_uid)
      : NULL;

    $entity = $this->entityTypeManager->getStorage('organization_event')->create([
      'type' => 'organization_event',
      'title' => mb_substr((string) $event['title'], 0, 255),
      'uid' => $owner_uid,
    ]);
    if (!$entity instanceof OrganizationEventInterface) {
      throw new \RuntimeException('Could not create the organization event.');
    }
    $this->applyValues($entity, $event, $image, $image !== NULL, $owner_uid);
    $entity->save();

    $acta_id = (string) $event['id'];
    $this->saveEntry($acta_id, [
      'eeid' => (int) $entity->id(),
      'fingerprint' => $fingerprint,
      'image_url' => $event['image']['url'] ?? NULL,
    ]);

    $this->approveIfNeeded($entity);
    return $entity;
  }

  /**
   * Copies Acta values onto an organization event.
   *
   * @param \Drupal\eonext_event_engine\OrganizationEventInterface $entity
   *   The event to update.
   * @param array<string, mixed> $event
   *   Acta event.
   * @param \Drupal\media\MediaInterface|null $image
   *   New image media, or NULL to keep the current image.
   * @param bool $replace_image
   *   Whether the image should be replaced.
   * @param int $owner_uid
   *   Owner user id.
   */
  private function applyValues(OrganizationEventInterface $entity, array $event, ?MediaInterface $image, bool $replace_image, int $owner_uid): void {
    $location = $event['location'] ?? [];
    $ticket = $event['ticket'] ?? [];
    $status = $event['status']['key'] ?? '';
    $place = array_values(array_filter([
      $location['venue_name'] ?? NULL,
      $location['address'] ?? NULL,
      trim(($location['postal_code'] ?? '') . ' ' . ($location['city'] ?? '')) ?: NULL,
    ]));

    $entity->set('title', mb_substr((string) $event['title'], 0, 255));
    $entity->set('field_acta_id', (string) $event['id']);
    $entity->set('field_description', $this->eventDescription($event));
    $entity->set('field_event_location_type', 'physical');
    $entity->set('field_event_state', (self::STATUS_MAP[$status] ?? EventState::Active)->value);
    $entity->set('field_event_all_day', (bool) ($event['is_all_day'] ?? FALSE));
    $entity->set('field_event_location', $location['name'] ?? NULL);
    $entity->set('field_event_place', $place);
    $entity->set('field_ticket_capacity', $ticket['capacity'] ?? NULL);
    $ticket_title = $this->t('Buy ticket', [], ['context' => 'eonext_acta_exchange'])->render();
    $entity->set('field_event_link', !empty($ticket['link']) ? ['uri' => $ticket['link'], 'title' => $ticket_title] : NULL);

    if (!empty($event['start_date'])) {
      $end_date = ($event['end_date'] ?? NULL) ?: $event['start_date'];
      $entity->set('field_event_date', [
        'value' => $this->toUtc($event['start_date'], $event['start_time'] ?? NULL),
        'end_value' => $this->toUtc($end_date, $event['end_time'] ?? NULL, TRUE),
      ]);
    }
    else {
      $entity->set('field_event_date', NULL);
    }

    if ($replace_image) {
      $entity->set('field_event_image', $image ? ['target_id' => $image->id()] : NULL);
    }
    $entity->setOwnerId($owner_uid);
  }

  /**
   * Approves an event through the event engine workflow if it is not yet.
   */
  private function approveIfNeeded(OrganizationEventInterface $entity): void {
    $current = workflow_node_current_state($entity, 'field_event_status');
    if ($current === EventApproval::WORKFLOW_APPROVED_STATE) {
      return;
    }

    // The approval transition is limited to administrator and employee roles,
    // so the approval runs as the configured approver account.
    $approver_uid = $this->approverUid();
    $approver = $this->loadUser($approver_uid, 'approver');
    $this->accountSwitcher->switchTo($approver);
    try {
      // Create the transition with its target state and entity in one call.
      // Creating it first and setting the state afterwards makes the workflow
      // module compute a default state without a target entity, which fails.
      $transition = WorkflowTransition::create([
        'entity' => $entity,
        'field_name' => 'field_event_status',
        'from_sid' => $current ?: 'events_approval_creation',
        'to_sid' => EventApproval::WORKFLOW_APPROVED_STATE,
        'uid' => $approver_uid,
        'timestamp' => $this->time->getRequestTime(),
        'comment' => 'Approved on import from Acta Cultura.',
      ]);
      if (!$transition instanceof WorkflowTransition) {
        throw new \RuntimeException('Could not create the approval transition.');
      }
      $transition->executeAndUpdateEntity(TRUE);
      $entity->save();
    }
    finally {
      $this->accountSwitcher->switchBack();
    }

    $id = $entity->id();
    $reloaded = $id === NULL ? NULL : $this->entityTypeManager->getStorage('organization_event')->load($id);
    if (!$reloaded instanceof OrganizationEventInterface || workflow_node_current_state($reloaded, 'field_event_status') !== EventApproval::WORKFLOW_APPROVED_STATE) {
      throw new \RuntimeException('Event could not be approved (check the approver role).');
    }
  }

  /**
   * Downloads an Acta image, or returns NULL when it cannot be stored.
   *
   * A failed image must not block the event itself.
   */
  private function tryImportImage(string $url, string $title, int $owner_uid): ?MediaInterface {
    try {
      return $this->importImage($url, $title, $owner_uid);
    }
    catch (\Throwable $e) {
      $this->logger->warning('Acta image skipped for @url: @message', [
        '@url' => $url,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

  /**
   * Downloads an Acta image and wraps it in an image media entity.
   */
  private function importImage(string $url, string $title, int $owner_uid): MediaInterface {
    // prepareDirectory() takes its argument by reference.
    $directory = self::IMAGE_DIRECTORY;
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    // The name is derived from the URL, so two events never share a file
    // unless they share the same image URL.
    $file = $this->fileRepository->writeData($this->client->download($url), $directory . '/' . $this->imageFilename($url), FileExists::Replace);

    $media = Media::create([
      'bundle' => 'image',
      'name' => mb_substr($title, 0, 250),
      'uid' => $owner_uid,
      'status' => 1,
      'field_media_image' => ['target_id' => $file->id(), 'alt' => mb_substr($title, 0, 500)],
    ]);
    $media->save();
    return $media;
  }

  /**
   * Returns a collision-safe file name for an image URL.
   */
  private function imageFilename(string $url): string {
    $path = (string) (parse_url($url)['path'] ?? '');
    $extension = preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($path, PATHINFO_EXTENSION)));
    return 'acta-' . sha1($url) . ($extension !== '' ? ".{$extension}" : '');
  }

  /**
   * Converts an Acta local date and time to UTC storage format.
   *
   * Acta uses Europe/Copenhagen local time.
   *
   * @throws \RuntimeException
   *   When the date or time is malformed.
   */
  private function toUtc(string $date, ?string $time, bool $end = FALSE): string {
    $time = $time ?: ($end ? '23:59' : '00:00');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
      throw new \RuntimeException("Invalid Acta date or time: {$date} {$time}.");
    }
    return (new DrupalDateTime("$date $time", new \DateTimeZone(self::TIMEZONE)))
      ->setTimezone(new \DateTimeZone('UTC'))
      ->format('Y-m-d\TH:i:s');
  }

  /**
   * Loads an organization event from the map or field_acta_id.
   *
   * A mapped entity is ignored when its field_acta_id does not match, so a
   * stale id cannot hide the row that actually stores this Acta id. The map
   * entry is rewritten whenever the resolved event id differs.
   *
   * @param string $acta_id
   *   Acta Cultura event id.
   * @param array{eeid: int, fingerprint: ?string, image_url: ?string}|null $entry
   *   Known mapping entry, if any. Replaced when the stored id is stale.
   */
  private function loadMappedEvent(string $acta_id, ?array &$entry): ?OrganizationEventInterface {
    $entity = NULL;
    if ($entry !== NULL) {
      $loaded = $this->entityTypeManager->getStorage('organization_event')->load($entry['eeid']);
      if ($loaded instanceof OrganizationEventInterface && $this->actaIdOf($loaded) === $acta_id) {
        $entity = $loaded;
      }
    }

    if ($entity === NULL) {
      $entity = $this->loadByActaId($acta_id);
    }
    if ($entity === NULL) {
      return NULL;
    }

    $eeid = (int) $entity->id();
    $previous_image = $entry === NULL ? NULL : ($entry['image_url'] ?? NULL);
    if ($entry === NULL || (int) $entry['eeid'] !== $eeid) {
      $entry = [
        'eeid' => $eeid,
        'fingerprint' => NULL,
        'image_url' => $previous_image,
      ];
      $this->saveEntry($acta_id, $entry);
    }

    return $entity;
  }

  /**
   * Returns the Acta id stored on an organization event, if any.
   */
  private function actaIdOf(OrganizationEventInterface $entity): string {
    if (!$entity->hasField('field_acta_id') || $entity->get('field_acta_id')->isEmpty()) {
      return '';
    }
    return (string) $entity->get('field_acta_id')->value;
  }

  /**
   * Loads an organization event by its Acta Cultura id field.
   */
  private function loadByActaId(string $acta_id): ?OrganizationEventInterface {
    $ids = $this->entityTypeManager->getStorage('organization_event')->getQuery()
      ->accessCheck(FALSE)
      ->condition('field_acta_id', $acta_id)
      ->range(0, 1)
      ->execute();
    if ($ids === []) {
      return NULL;
    }
    $entity = $this->entityTypeManager->getStorage('organization_event')->load(reset($ids));
    return $entity instanceof OrganizationEventInterface ? $entity : NULL;
  }

  /**
   * Whether the event has passed event engine approval.
   */
  private function isApproved(OrganizationEventInterface $entity): bool {
    return workflow_node_current_state($entity, 'field_event_status') === EventApproval::WORKFLOW_APPROVED_STATE;
  }

  /**
   * Builds a stable fingerprint from Acta fields that are synced to Drupal.
   *
   * @param array<string, mixed> $event
   *   Acta event payload.
   */
  private function fingerprint(array $event): string {
    $location = $event['location'] ?? [];
    $ticket = $event['ticket'] ?? [];
    $status = $event['status'] ?? [];
    $image = $event['image'] ?? [];

    $normalized = [
      'title' => (string) ($event['title'] ?? ''),
      'lead_text' => (string) ($event['lead_text'] ?? ''),
      'description' => (string) ($event['description'] ?? ''),
      'is_all_day' => (bool) ($event['is_all_day'] ?? FALSE),
      'start_date' => (string) ($event['start_date'] ?? ''),
      'start_time' => (string) ($event['start_time'] ?? ''),
      'end_date' => (string) ($event['end_date'] ?? ''),
      'end_time' => (string) ($event['end_time'] ?? ''),
      'status_key' => (string) ($status['key'] ?? ''),
      'location_name' => (string) ($location['name'] ?? ''),
      'venue_name' => (string) ($location['venue_name'] ?? ''),
      'address' => (string) ($location['address'] ?? ''),
      'postal_code' => (string) ($location['postal_code'] ?? ''),
      'city' => (string) ($location['city'] ?? ''),
      'ticket_capacity' => $ticket['capacity'] ?? NULL,
      'ticket_link' => (string) ($ticket['link'] ?? ''),
      'image_url' => (string) ($image['url'] ?? ''),
    ];

    return sha1(json_encode($normalized));
  }

  /**
   * Returns the description text to store on the organization event.
   *
   * @param array<string, mixed> $event
   *   Acta event payload.
   */
  private function eventDescription(array $event): string {
    $lead = trim((string) ($event['lead_text'] ?? ''));
    if ($lead !== '') {
      return $lead;
    }
    $description = trim((string) ($event['description'] ?? ''));
    if ($description !== '') {
      return $description;
    }
    return (string) ($event['title'] ?? '');
  }

  /**
   * Records the last sync error (for example when cron catches an exception).
   */
  public function recordError(string $message): void {
    $this->state->set(self::STATE_LAST_ERROR, [
      'time' => $this->time->getRequestTime(),
      'message' => $message,
    ]);
  }

  /**
   * Returns the mapping, including entries from the one-off import.
   *
   * @return array<string, array{eeid: int, fingerprint: ?string, image_url: ?string}>
   *   Mapping keyed by Acta id.
   */
  private function map(): array {
    $map = $this->keyValue->get(self::MAP_COLLECTION)->getAll();

    foreach ($this->keyValue->get(self::LEGACY_COLLECTION)->getAll() as $acta_id => $eeid) {
      if (!isset($map[$acta_id])) {
        $map[$acta_id] = ['eeid' => (int) $eeid, 'fingerprint' => NULL, 'image_url' => NULL];
      }
    }

    return $map;
  }

  /**
   * Persists one mapping entry right after its event is processed.
   *
   * @param string $acta_id
   *   Acta event id.
   * @param array{eeid: int, fingerprint: ?string, image_url: ?string} $entry
   *   The mapping entry for the Acta event.
   */
  private function saveEntry(string $acta_id, array $entry): void {
    $this->keyValue->get(self::MAP_COLLECTION)->set($acta_id, $entry);
  }

  /**
   * Returns the owner user id configured for imported events.
   *
   * @throws \RuntimeException
   *   When no owner is configured.
   */
  private function ownerUid(): int {
    return $this->configuredUid('owner_uid', 'ACTA_EXCHANGE_OWNER_UID', 'owner');
  }

  /**
   * Returns the user id that approves imported events.
   *
   * @throws \RuntimeException
   *   When no approver is configured.
   */
  private function approverUid(): int {
    return $this->configuredUid('approver_uid', 'ACTA_EXCHANGE_APPROVER_UID', 'approver');
  }

  /**
   * Loads a configured user account.
   *
   * @throws \RuntimeException
   *   When the user does not exist.
   */
  private function loadUser(int $uid, string $label): AccountInterface {
    $account = $this->entityTypeManager->getStorage('user')->load($uid);
    if (!$account instanceof AccountInterface) {
      throw new \RuntimeException("The configured {$label} user {$uid} does not exist.");
    }
    return $account;
  }

  /**
   * Reads a user id from settings.php or the environment.
   *
   * @throws \RuntimeException
   *   When the value is missing or invalid.
   */
  private function configuredUid(string $setting, string $env, string $label): int {
    $uid = (int) Settings::get('eonext_acta_exchange.' . $setting, 0);
    if ($uid === 0) {
      $uid = (int) getenv($env);
    }
    if ($uid <= 0) {
      throw new \RuntimeException("No {$label} configured for Acta events ({$env}).");
    }
    return $uid;
  }

}
