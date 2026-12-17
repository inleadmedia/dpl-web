<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Extension\ModuleExtensionList;

/**
 * Loads boggenerator facet configuration shipped with the module.
 */
final class FacetsRepository {

  /**
   * @var array<string, mixed>|null
   */
  private ?array $facets = NULL;

  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * @return array<string, mixed>
   *   Facet configuration with a `sections` key.
   */
  public function getFacets(): array {
    if ($this->facets !== NULL) {
      return $this->facets;
    }

    $path = $this->moduleExtensionList->getPath('eonext_boggenerator') . '/data/facets.json';
    $json = (string) file_get_contents($path);
    $this->facets = Json::decode($json) ?? ['sections' => []];

    return $this->facets;
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  public function getSections(): array {
    return $this->getFacets()['sections'] ?? [];
  }

}