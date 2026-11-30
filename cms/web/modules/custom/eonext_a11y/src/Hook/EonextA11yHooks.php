<?php

declare(strict_types=1);

namespace Drupal\eonext_a11y\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\AdminContext;

/**
 * Page and theme hooks for patron accessibility controls.
 */
final class EonextA11yHooks {

  /**
   * Local storage key for patron choices.
   */
  public const STORAGE_KEY = 'eonext_a11y';

  /**
   * HTML class for larger text mode.
   */
  public const CLASS_LARGE_TEXT = 'eonext-a11y-large-text';

  /**
   * HTML class for high contrast mode.
   */
  public const CLASS_HIGH_CONTRAST = 'eonext-a11y-high-contrast';

  /**
   * Config ID for module settings.
   */
  private const SETTINGS_CONFIG = 'eonext_a11y.settings';

  public function __construct(
    protected AdminContext $adminContext,
    protected ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Registers theme implementations.
   *
   * @return array<string, mixed>
   *   Theme hook definitions.
   */
  #[Hook('theme')]
  public function theme(
    mixed $existing,
    string $type,
    string $theme,
    string $path,
  ): array {
    return [
      'eonext_a11y_controls' => [
        'variables' => [],
      ],
    ];
  }

  /**
   * Attaches patron accessibility assets and early-apply script.
   *
   * @param mixed[] $attachments
   *   Page attachments render array.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if ($this->adminContext->isAdminRoute()) {
      return;
    }

    $attachments['#attached']['library'][] = 'eonext_a11y/controls';
    $attachments['#cache']['tags'][] = 'config:' . self::SETTINGS_CONFIG;

    $config = $this->getSettingsConfig();
    $persist = (bool) $config->get('persist_preferences');

    $attachments['#attached']['drupalSettings']['eonextA11y'] = [
      'storageKey' => self::STORAGE_KEY,
      'persist' => $persist,
      'classLargeText' => self::CLASS_LARGE_TEXT,
      'classHighContrast' => self::CLASS_HIGH_CONTRAST,
    ];

    if ($persist) {
      $storageKey = json_encode(self::STORAGE_KEY, JSON_THROW_ON_ERROR);
      $classLargeText = json_encode(self::CLASS_LARGE_TEXT, JSON_THROW_ON_ERROR);
      $classHighContrast = json_encode(self::CLASS_HIGH_CONTRAST, JSON_THROW_ON_ERROR);

      $script = <<<JS
(function () {
  try {
    var raw = localStorage.getItem({$storageKey});
    if (!raw) { return; }
    var state = JSON.parse(raw);
    var root = document.documentElement;
    if (state.largeText) { root.classList.add({$classLargeText}); }
    if (state.highContrast) { root.classList.add({$classHighContrast}); }
  }
  catch (e) {}
})();
JS;

      $attachments['#attached']['html_head'][] = [
        [
          '#tag' => 'script',
          '#value' => Markup::create($script),
          '#weight' => -100,
        ],
        'eonext_a11y_early_apply',
      ];
    }
  }

  /**
   * Renders patron accessibility controls at the bottom of the page.
   *
   * @param mixed[] $page_bottom
   *   Page bottom render array.
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$page_bottom): void {
    if ($this->adminContext->isAdminRoute()) {
      return;
    }

    $page_bottom['eonext_a11y_controls'] = [
      '#theme' => 'eonext_a11y_controls',
      '#weight' => 1000,
    ];
  }

  /**
   * Returns module settings config.
   */
  private function getSettingsConfig(): ImmutableConfig {
    return $this->configFactory->get(self::SETTINGS_CONFIG);
  }

}
