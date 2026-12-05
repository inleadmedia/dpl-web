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
   * @param string[][] $or_groups
   * @param string[] $and_facets
   * @param string[] $materials
   *
   * @return array{
   *   hitcount: int,
   *   works: array<int, array<string, mixed>>,
   *   cql: string,
   *   materialsRelaxed: bool
   * }
   */
  public function searchWithMaterialFallback(
    array $or_groups,
    array $and_facets,
    array $materials,
    int $limit,
    bool $only_on_shelf,
  ): array {
    $cql = $this->cqlBuilder->buildStructured($or_groups, $and_facets, $materials);
    if ($cql === '') {
      return [
        'hitcount' => 0,
        'works' => [],
        'cql' => '',
        'materialsRelaxed' => FALSE,
      ];
    }

    $result = $this->searchClient->search($cql, $limit, $only_on_shelf);
    if ($result['hitcount'] > 0) {
      return [
        'hitcount' => $result['hitcount'],
        'works' => $result['works'],
        'cql' => $cql,
        'materialsRelaxed' => FALSE,
      ];
    }

    $all = array_values(self::MATERIAL_KEYS);
    if (count($materials) >= count($all)) {
      return [
        'hitcount' => 0,
        'works' => [],
        'cql' => $cql,
        'materialsRelaxed' => FALSE,
      ];
    }

    $broad_cql = $this->cqlBuilder->buildStructured($or_groups, $and_facets, $all);
    if ($broad_cql === '') {
      return [
        'hitcount' => 0,
        'works' => [],
        'cql' => $cql,
        'materialsRelaxed' => FALSE,
      ];
    }

    $broad = $this->searchClient->search($broad_cql, $limit, $only_on_shelf);
    if ($broad['hitcount'] > 0) {
      return [
        'hitcount' => $broad['hitcount'],
        'works' => $broad['works'],
        'cql' => $broad_cql,
        'materialsRelaxed' => TRUE,
      ];
    }

    if ($only_on_shelf) {
      $broad = $this->searchClient->search($broad_cql, $limit, FALSE);
      if ($broad['hitcount'] > 0) {
        return [
          'hitcount' => $broad['hitcount'],
          'works' => $broad['works'],
          'cql' => $broad_cql,
          'materialsRelaxed' => TRUE,
        ];
      }
    }

    return [
      'hitcount' => 0,
      'works' => [],
      'cql' => $cql,
      'materialsRelaxed' => FALSE,
    ];
  }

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