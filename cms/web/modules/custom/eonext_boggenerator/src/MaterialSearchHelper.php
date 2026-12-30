<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Broadens material filters and reports per-type hit counts for safe UI.
 */
final class MaterialSearchHelper {

  /**
   * @var array<string, string>
   */
  private const MATERIAL_KEYS = [
    'bog' => 'bøger',
    'e-bog' => 'ebøger',
    'lydbog' => 'lydbøger',
  ];

  public function __construct(
    private readonly CqlBuilder $cqlBuilder,
    private readonly FbiSearchClient $searchClient,
  ) {}

  /**
   * Hit counts per UI material key for the current profile (3 FBI lookups).
   *
   * @param string[][] $or_groups
   * @param string[] $and_facets
   *
   * @return array<string, int>
   */
  public function hitCountsPerMaterial(array $or_groups, array $and_facets, bool $only_on_shelf): array {
    $counts = [];
    foreach (self::MATERIAL_KEYS as $ui_key => $fbi_material) {
      $cql = $this->cqlBuilder->buildStructured($or_groups, $and_facets, [$fbi_material]);
      if ($cql === '') {
        $counts[$ui_key] = 0;
        continue;
      }
      $result = $this->searchClient->search($cql, 1, $only_on_shelf);
      $counts[$ui_key] = $result['hitcount'];
    }

    return $counts;
  }

}