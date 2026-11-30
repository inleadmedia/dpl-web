<?php

declare(strict_types=1);

namespace Drupal\eonext_a11y\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Settings for patron accessibility controls.
 */
final class A11ySettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eonext_a11y_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['eonext_a11y.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $config = $this->config('eonext_a11y.settings');

    $form['persist_preferences'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Remember patron choices', [], ['context' => 'eonext_a11y']),
      '#description' => $this->t('When enabled, larger text and contrast choices are stored in the browser and restored on every page load.', [], ['context' => 'eonext_a11y']),
      '#default_value' => $config->get('persist_preferences'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    $this->config('eonext_a11y.settings')
      ->set('persist_preferences', (bool) $form_state->getValue('persist_preferences'))
      ->save();
  }

}
