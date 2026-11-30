<?php

declare(strict_types=1);

namespace Drupal\eonext_acta_exchange\Form;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\eonext_acta_exchange\ActaExchangeClient;
use Drupal\eonext_acta_exchange\ActaExchangeSync;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Admin form with an "Import now" button for the Acta Cultura sync.
 */
final class ActaExchangeSyncForm extends FormBase {

  public function __construct(
    protected readonly ActaExchangeClient $client,
    protected readonly ActaExchangeSync $sync,
    protected readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('eonext_acta_exchange.client'),
      $container->get('eonext_acta_exchange.sync'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eonext_acta_exchange_sync_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    if (!$this->client->isConfigured()) {
      $form['not_configured'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t('No Acta Cultura API key is configured. Set ACTA_EXCHANGE_API_KEY in the environment.', [], ['context' => 'eonext_acta_exchange']) . '</p>',
      ];
      return $form;
    }

    $form['description'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('Imports published events from the Acta Cultura exchange API and updates events that have changed. Runs automatically on cron at most once per hour.', [], ['context' => 'eonext_acta_exchange']) . '</p>',
    ];

    $last_error = $this->sync->lastError();
    if ($last_error) {
      $form['last_error'] = [
        '#type' => 'markup',
        '#markup' => '<p><strong>' . $this->t('Last error (@date): @message', [
          '@date' => $this->dateFormatter->format((int) $last_error['time'], 'short'),
          '@message' => $last_error['message'],
        ], ['context' => 'eonext_acta_exchange']) . '</strong></p>',
      ];
    }

    $last = $this->sync->lastRun();
    if ($last) {
      $summary = $last['summary'];
      $form['last_run'] = [
        '#type' => 'details',
        '#title' => $this->t('Last run: @date', ['@date' => $this->dateFormatter->format($last['time'], 'short')], ['context' => 'eonext_acta_exchange']),
        '#open' => TRUE,
        'summary' => [
          '#theme' => 'item_list',
          '#items' => [
            $this->t('Created: @n', ['@n' => $summary['created']], ['context' => 'eonext_acta_exchange']),
            $this->t('Updated: @n', ['@n' => $summary['updated']], ['context' => 'eonext_acta_exchange']),
            $this->t('Unchanged: @n', ['@n' => $summary['unchanged']], ['context' => 'eonext_acta_exchange']),
            $this->t('Failed: @n', ['@n' => $summary['failed']], ['context' => 'eonext_acta_exchange']),
          ],
        ],
      ];
      if (!empty($summary['messages'])) {
        $form['last_run']['messages'] = [
          '#theme' => 'item_list',
          '#items' => $summary['messages'],
        ];
      }
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['import'] = [
      '#type' => 'submit',
      '#value' => $this->t('Import now', [], ['context' => 'eonext_acta_exchange']),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $summary = $this->sync->run();
      $this->messenger()->addStatus($this->t('Acta sync finished: @created created, @updated updated, @unchanged unchanged, @failed failed.', [
        '@created' => $summary['created'],
        '@updated' => $summary['updated'],
        '@unchanged' => $summary['unchanged'],
        '@failed' => $summary['failed'],
      ], ['context' => 'eonext_acta_exchange']));
    }
    catch (\Throwable $e) {
      $this->sync->recordError($e->getMessage());
      $this->messenger()->addError($this->t('Acta sync failed: @message', ['@message' => $e->getMessage()], ['context' => 'eonext_acta_exchange']));
    }
  }

}
