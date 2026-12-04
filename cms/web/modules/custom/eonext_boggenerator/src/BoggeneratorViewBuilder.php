<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Render\Markup;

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
   * @return array<string, mixed>
   */
  public function build(): array {
    $attached = [
      'library' => ['eonext_boggenerator/litteraturfinder'],
      'drupalSettings' => [
        'eonextBoggenerator' => [
          'searchUrl' => '/eonext/boggenerator/search',
        ],
      ],
    ];

    $loaded = $this->htmlTemplateLoader->load();
    if ($loaded !== NULL) {
      $data_css = $this->moduleExtensionList->getPath('eonext_boggenerator') . '/data/litteraturfinder.css';
      if (is_readable($data_css)) {
        $loaded['attached']['html_head'][] = [
          [
            '#tag' => 'style',
            '#value' => (string) file_get_contents($data_css),
            '#attributes' => ['data-lf' => 'prototype'],
          ],
          'eonext_boggenerator_lf_prototype_css',
        ];
      }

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
            'searchUrl' => '/eonext/boggenerator/search',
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

}