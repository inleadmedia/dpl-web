<?php

declare(strict_types=1);

namespace Drupal\eonext_acta_exchange\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Site\Settings;
use Drupal\eonext_acta_exchange\ActaExchangeClient;
use Drupal\eonext_acta_exchange\ActaExchangeSync;

/**
 * Cron hook for the Acta Cultura exchange import.
 */
final class ActaExchangeHooks {

  /**
   * Logger for cron failures.
   */
  private readonly LoggerChannelInterface $logger;

  public function __construct(
    private readonly ActaExchangeClient $client,
    private readonly ActaExchangeSync $sync,
    private readonly TimeInterface $time,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    $this->logger = $loggerFactory->get('eonext_acta_exchange');
  }

  /**
   * Runs the sync at most once per interval.
   *
   * The site cron frequency does not control how often the API is called.
   * A failed attempt counts, so a down API is not called on every cron run.
   */
  #[Hook('cron')]
  public function cron(): void {
    if (!$this->client->isConfigured()) {
      return;
    }

    $interval = (int) Settings::get('eonext_acta_exchange.sync_interval', 3600);
    $last_attempt = 0;
    $last = $this->sync->lastRun();
    if ($last) {
      $last_attempt = (int) $last['time'];
    }
    $error = $this->sync->lastError();
    if ($error) {
      $last_attempt = max($last_attempt, (int) $error['time']);
    }
    if ($last_attempt && ($this->time->getRequestTime() - $last_attempt) < $interval) {
      return;
    }

    try {
      $this->sync->run();
    }
    catch (\Throwable $e) {
      $this->sync->recordError($e->getMessage());
      $this->logger->error('Acta sync failed: @message', ['@message' => $e->getMessage()]);
    }
  }

}
