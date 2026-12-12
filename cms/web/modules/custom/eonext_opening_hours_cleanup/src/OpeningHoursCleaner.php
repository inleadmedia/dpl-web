<?php

declare(strict_types=1);

namespace Drupal\eonext_opening_hours_cleanup;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\dpl_opening_hours\Mapping\OpeningHoursRepetitionType;
use Drupal\dpl_opening_hours\Model\Repetition\RepetitionRepository;
use Drupal\dpl_opening_hours\Model\Repetition\WeeklyRepetition;
use Psr\Log\LoggerInterface;

/**
 * Deletes opening hours instances older than the configured retention.
 */
final class OpeningHoursCleaner {

  public function __construct(
    private readonly Connection $connection,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly RepetitionRepository $repetitionRepository,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * @return array{instances: int, repetitions: int}
   */
  public function deleteOlderThanConfigured(): array {
    $days = (int) $this->configFactory->get('eonext_opening_hours_cleanup.settings')->get('retention_days');
    if ($days < 1) {
      $this->logger->error('Opening hours cleanup skipped: retention_days must be at least 1.');
      return ['instances' => 0, 'repetitions' => 0];
    }
    return $this->deleteOlderThan($days);
  }

  /**
   * @return array{instances: int, repetitions: int}
   */
  public function deleteOlderThan(int $days): array {
    $cutoff = (new \DateTimeImmutable('today'))->modify(sprintf('-%d days', $days))->format('Y-m-d');

    $repetition_ids = $this->connection->select('dpl_opening_hours_instance', 'i')
      ->fields('i', ['repetition_id'])
      ->condition('date', $cutoff, '<')
      ->distinct()
      ->execute()
      ?->fetchCol() ?? [];

    $deleted_instances = (int) $this->connection->delete('dpl_opening_hours_instance')
      ->condition('date', $cutoff, '<')
      ->execute();

    $deleted_repetitions = 0;
    foreach (array_unique(array_map('intval', $repetition_ids)) as $repetition_id) {
      if ($repetition_id < 1) {
        continue;
      }
      if ($this->pruneRepetition($repetition_id)) {
        $deleted_repetitions++;
      }
    }

    $this->logger->info('Deleted @instances opening hours older than @cutoff and @repetitions unused repetitions.', [
      '@instances' => $deleted_instances,
      '@cutoff' => $cutoff,
      '@repetitions' => $deleted_repetitions,
    ]);

    return [
      'instances' => $deleted_instances,
      'repetitions' => $deleted_repetitions,
    ];
  }

  /**
   * Drops a repetition with no instances left, or shortens a weekly end date.
   */
  private function pruneRepetition(int $repetition_id): bool {
    $remaining = $this->connection->select('dpl_opening_hours_instance', 'i')
      ->condition('repetition_id', $repetition_id);
    $remaining->addExpression('COUNT(id)', 'instance_count');
    $remaining->addExpression('MAX(date)', 'last_date');
    $row = $remaining->execute()?->fetchAssoc();
    $count = (int) ($row['instance_count'] ?? 0);

    $repetition = $this->repetitionRepository->load($repetition_id);
    if ($repetition === NULL) {
      return FALSE;
    }

    if ($count === 0) {
      return $this->repetitionRepository->delete($repetition);
    }

    $meta = $this->connection->select('dpl_opening_hours_repetition', 'r')
      ->fields('r', ['type'])
      ->condition('id', $repetition_id)
      ->execute()
      ?->fetchField();
    if ($meta === OpeningHoursRepetitionType::Weekly->value && !empty($row['last_date'])) {
      $this->repetitionRepository->updateWeekly(new WeeklyRepetition(
        $repetition_id,
        new \DateTimeImmutable((string) $row['last_date']),
      ));
    }

    return FALSE;
  }

}
