<?php

declare(strict_types=1);

namespace Drupal\eonext_opening_hours_cleanup\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\eonext_opening_hours_cleanup\OpeningHoursCleaner;

/**
 * Configures how long opening hours are kept.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eonext_opening_hours_cleanup_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['eonext_opening_hours_cleanup.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('eonext_opening_hours_cleanup.settings');
    $form['retention_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Delete opening hours older than'),
      '#field_suffix' => $this->t('days'),
      '#description' => $this->t('Cron deletes instances dated before today minus this many days. 365 is one year. Future dates in a repeating series are kept.'),
      '#default_value' => $config->get('retention_days') ?? 365,
      '#min' => 1,
      '#required' => TRUE,
    ];
    $form['actions']['cleanup'] = [
      '#type' => 'submit',
      '#value' => $this->t('Delete now'),
      '#submit' => ['::submitCleanup'],
      '#limit_validation_errors' => [['retention_days']],
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('eonext_opening_hours_cleanup.settings')
      ->set('retention_days', (int) $form_state->getValue('retention_days'))
      ->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Saves the retention and deletes old instances immediately.
   */
  public function submitCleanup(array &$form, FormStateInterface $form_state): void {
    $this->submitForm($form, $form_state);
    $result = \Drupal::service(OpeningHoursCleaner::class)->deleteOlderThanConfigured();
    $this->messenger()->addStatus($this->t('Deleted @instances opening hours and @repetitions unused repetitions.', [
      '@instances' => $result['instances'],
      '@repetitions' => $result['repetitions'],
    ]));
  }

}
