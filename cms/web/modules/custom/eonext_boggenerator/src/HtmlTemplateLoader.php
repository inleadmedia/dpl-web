<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;

/**
 * Loads litteraturfinder HTML prototype into a Drupal render fragment.
 */
final class HtmlTemplateLoader {

  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * @return array{markup: \Drupal\Core\Render\Markup, attached: array<string, mixed>}|null
   */
  public function load(): ?array {
    $path = $this->moduleExtensionList->getPath('eonext_boggenerator') . '/data/litteraturfinder.html';
    if (!is_readable($path)) {
      return NULL;
    }

    $raw = (string) file_get_contents($path);
    $attached = [];

    if (preg_match('/<body[^>]*>(.*)<\/body>/is', $raw, $matches)) {
      $raw = $matches[1];
    }

    if (preg_match_all('/<style[^>]*>(.*?)<\/style>/is', $raw, $styleMatches)) {
      foreach ($styleMatches[1] as $index => $css) {
        $attached['html_head'][] = [
          [
            '#tag' => 'style',
            '#value' => $css,
            '#attributes' => ['data-lf' => 'inline-' . $index],
          ],
          'eonext_boggenerator_lf_style_' . $index,
        ];
      }
      $raw = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $raw) ?? $raw;
    }

    $raw = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $raw) ?? $raw;
    $data_dir = dirname($path);
    if (preg_match_all('/<link[^>]+rel=["\']stylesheet["\'][^>]+href=["\']([^"\']+)["\'][^>]*>/i', $raw, $linkMatches)) {
      foreach ($linkMatches[1] as $index => $href) {
        $css_path = $href;
        if (!str_starts_with($css_path, 'http') && !str_starts_with($css_path, '/')) {
          $css_path = $data_dir . '/' . $css_path;
        }
        if (is_readable($css_path)) {
          $attached['html_head'][] = [
            [
              '#tag' => 'style',
              '#value' => (string) file_get_contents($css_path),
              '#attributes' => ['data-lf' => 'file-' . $index],
            ],
            'eonext_boggenerator_lf_file_' . $index,
          ];
        }
      }
      $raw = preg_replace('/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', '', $raw) ?? $raw;
    }

    if (!str_contains($raw, 'data-eonext-boggenerator')) {
      $raw = '<div data-eonext-boggenerator class="lf">' . $raw . '</div>';
    }
    elseif (!str_contains($raw, 'class="lf"') && !str_contains($raw, "class='lf'")) {
      $raw = preg_replace(
        '/data-eonext-boggenerator/',
        'data-eonext-boggenerator class="lf"',
        $raw,
        1,
      ) ?? $raw;
    }

    return [
      'markup' => Markup::create($raw),
      'attached' => $attached,
    ];
  }

}