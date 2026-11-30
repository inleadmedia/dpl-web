<?php

declare(strict_types=1);

namespace Drupal\eonext_acta_exchange\Drush\Commands;

use Drupal\eonext_acta_exchange\ActaExchangeSync;
use Drush\Attributes\Command;
use Drush\Attributes\Usage;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for the Acta Cultura exchange import.
 */
final class ActaExchangeCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    protected readonly ActaExchangeSync $sync,
  ) {
    parent::__construct();
  }

  /**
   * Imports and syncs published events from the Acta Cultura exchange API.
   */
  #[Command(name: 'acta-exchange:sync', aliases: ['aes'])]
  #[Usage(name: 'drush acta-exchange:sync', description: 'Run the Acta Cultura event import/sync.')]
  public function sync(): void {
    try {
      $summary = $this->sync->run();
    }
    catch (\Throwable $e) {
      $this->sync->recordError($e->getMessage());
      $this->io()->error(dt('Acta sync failed: @message', ['@message' => $e->getMessage()]));
      throw $e;
    }

    $this->io()->success(dt('Acta sync finished: @created created, @updated updated, @unchanged unchanged, @failed failed.', [
      '@created' => $summary['created'],
      '@updated' => $summary['updated'],
      '@unchanged' => $summary['unchanged'],
      '@failed' => $summary['failed'],
    ]));
    foreach ($summary['messages'] as $message) {
      $this->io()->warning($message);
    }
    if ($summary['failed'] > 0) {
      throw new \RuntimeException((string) dt('Acta sync finished with @failed failed event(s).', [
        '@failed' => $summary['failed'],
      ]));
    }
  }

}
