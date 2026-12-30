<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Builds the boggenerator render array.
 */
final class BoggeneratorViewBuilder {

  public function __construct(
    private readonly FacetsRepository $facetsRepository,
    private readonly ModuleExtensionList $moduleExtensionList,
    private readonly HtmlTemplateLoader $htmlTemplateLoader,
  ) {}

  /**
   * @param string|null $variant
   *   Route variant: v2, v3, or NULL for the default litteraturfinder UI.
   *
   * @return array<string, mixed>
   */
  public function build(?string $variant = NULL): array {
    $template = match ($variant) {
      'v2' => 'bogjagten-v2',
      'v3' => 'bogjagten-v3',
      'v4' => 'bogjagten-v4',
      'v5' => 'bogjagten-v5',
      default => 'litteraturfinder',
    };
    $library = match ($variant) {
      'v2' => 'eonext_boggenerator/bogjagten_v2',
      'v3' => 'eonext_boggenerator/bogjagten_v3',
      'v4' => 'eonext_boggenerator/bogjagten_v4',
      'v5' => 'eonext_boggenerator/bogjagten_v5',
      default => 'eonext_boggenerator/litteraturfinder',
    };

    $attached = [
      'library' => [$library],
      'drupalSettings' => [
        'eonextBoggenerator' => [
          'searchUrl' => '/eonext/bogjagten/search',
          'moodUrl' => '/eonext/bogjagten/mood',
          'suggestUrl' => '/eonext/bogjagten/suggest',
          'exploreUrl' => '/eonext/bogjagten/explore',
          'browseUrl' => '/eonext/bogjagten/browse',
        ],
      ],
    ];

    $loaded = $this->htmlTemplateLoader->load($template);
    if ($loaded !== NULL) {
      return [
        '#markup' => $loaded['markup'],
        '#attached' => array_merge_recursive($attached, $loaded['attached']),
        '#cache' => [
          'max-age' => 0,
        ],
      ];
    }

    $intro = '<p>Hvilken stemning er du i humør til?<br>Og vil du helst have en læseoplevelse med masser af tempo? Eller må det gerne være mere langsomt og dvælende?<br>Og hvordan skal sprog og skrivestil være? Detaljeret sprog og meget dialog? Eller poetisk sprog med spring i tiden?</p><p>Du bestemmer selv!</p><p>Vælg selv herunder - du kan kombinere på alle mulige måder, og få inspiration til din næste læseoplevelse.</p>';

    return [
      '#theme' => 'eonext_boggenerator',
      '#intro' => $intro,
      '#sections' => $this->facetsRepository->getSections(),
      '#attached' => [
        'library' => ['eonext_boggenerator/boggenerator'],
        'drupalSettings' => [
          'eonextBoggenerator' => [
            'searchUrl' => '/eonext/bogjagten/search',
            'insertAfterMainContent' => TRUE,
          ],
        ],
      ],
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

  public function usesLitteraturfinderTemplate(): bool {
    $path = $this->moduleExtensionList->getPath('eonext_boggenerator') . '/data/litteraturfinder.html';
    return is_readable($path);
  }

  /**
   * Whether the page should use the full-width prototype shell (no legacy page theme).
   */
  public function usesPrototypeLayout(?string $variant = NULL): bool {
    if (in_array($variant, ['v2', 'v3', 'v4', 'v5'], TRUE)) {
      return is_readable($this->moduleExtensionList->getPath('eonext_boggenerator') . '/data/bogjagten-' . $variant . '.html');
    }
    return $this->usesLitteraturfinderTemplate();
  }

}