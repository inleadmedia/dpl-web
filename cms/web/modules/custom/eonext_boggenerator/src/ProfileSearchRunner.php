<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Searches a reading profile, then drops constraints until FBI returns hits.
 */
final class ProfileSearchRunner {

  /**
   * @var string[]
   */
  private const ALL_MATERIALS = ['bøger', 'ebøger', 'lydbøger'];

  public function __construct(
    private readonly CqlBuilder $cqlBuilder,
    private readonly FbiSearchClient $searchClient,
    private readonly ProfileCqlMapper $profileCqlMapper,
  ) {}

  /**
   * @param array<string, mixed> $payload
   *
   * @return array{
   *   hitcount: int,
   *   works: array<int, array<string, mixed>>,
   *   cql: string,
   *   relaxed: bool,
   *   relaxedMessage: string|null,
   *   appliedProfile: array{
   *     chip: string,
   *     sliders: array<string, int>,
   *     materials: string[],
   *     onlyOnShelf: bool
   *   }|null
   * }
   */
  public function search(array $payload, int $limit): array {
    $structured = $this->profileCqlMapper->structuredFromPayload($payload);
    $only_on_shelf = !empty($payload['onlyOnShelf']);
    $materials = $structured['materials'] !== [] ? $structured['materials'] : self::ALL_MATERIALS;
    $genres = $this->profileCqlMapper->genresFromPayload($payload);

    $empty = [
      'hitcount' => 0,
      'works' => [],
      'cql' => '',
      'relaxed' => FALSE,
      'relaxedMessage' => NULL,
      'appliedProfile' => NULL,
      'resultGenres' => [],
    ];

    $last = $empty;
    foreach ($this->plans($structured['or_groups'], $structured['and_facets'], $materials, $genres, $only_on_shelf) as $plan) {
      $cql = $this->cqlBuilder->buildStructured($plan['or_groups'], $plan['and_facets'], $plan['materials'], $plan['genres']);
      if ($cql === '') {
        continue;
      }

      $result = $this->searchClient->search($cql, $limit, $plan['only_on_shelf']);
      $relaxed = $plan['message'] !== NULL;
      $last = [
        'hitcount' => $result['hitcount'],
        'works' => $result['works'],
        'cql' => $cql,
        'relaxed' => $relaxed,
        'relaxedMessage' => $plan['message'],
        'appliedProfile' => $relaxed ? $this->appliedProfile($payload, $plan) : NULL,
        'resultGenres' => [],
      ];

      if ($result['hitcount'] > 0 && $result['works'] !== []) {
        $last['resultGenres'] = $this->searchClient->topGenres($cql);
        return $last;
      }
    }

    return $last;
  }

  /**
   * @param string[][] $or_groups
   * @param string[] $and_facets
   * @param string[] $materials
   * @param string[] $genres
   *
   * @return array<int, array{
   *   or_groups: string[][],
   *   and_facets: string[],
   *   materials: string[],
   *   genres: string[],
   *   only_on_shelf: bool,
   *   message: string|null
   * }>
   */
  private function plans(array $or_groups, array $and_facets, array $materials, array $genres, bool $only_on_shelf): array {
    $broader = 'Viser et bredere udvalg, så der er noget at vælge imellem.';
    $plans = [];

    $plans[] = $this->plan($or_groups, $and_facets, $materials, $genres, $only_on_shelf, NULL);

    if ($only_on_shelf) {
      $plans[] = $this->plan(
        $or_groups,
        $and_facets,
        $materials,
        $genres,
        FALSE,
        'Ingen titler på hylden med den profil — viser også det, der kan lånes hjem.',
      );
    }

    for ($keep = count($and_facets) - 1; $keep >= 0; $keep--) {
      $plans[] = $this->plan(
        $or_groups,
        array_slice($and_facets, 0, $keep),
        $materials,
        $genres,
        FALSE,
        $broader,
      );
    }

    if ($genres !== []) {
      $plans[] = $this->plan(
        $or_groups,
        [],
        $materials,
        [],
        FALSE,
        'Ingen match på de valgte genrer — viser alle genrer.',
      );
    }

    if (!$this->sameMaterials($materials, self::ALL_MATERIALS)) {
      $plans[] = $this->plan(
        $or_groups,
        [],
        self::ALL_MATERIALS,
        [],
        FALSE,
        'Ingen match på de valgte materialer — viser alle typer.',
      );
    }

    if ($or_groups !== []) {
      $plans[] = $this->plan(
        [],
        [],
        self::ALL_MATERIALS,
        [],
        FALSE,
        'Viser et bredere udvalg af voksen skønlitteratur.',
      );
    }

    $unique = [];
    $seen = [];
    foreach ($plans as $plan) {
      $key = json_encode([
        $plan['or_groups'],
        $plan['and_facets'],
        $plan['materials'],
        $plan['genres'],
        $plan['only_on_shelf'],
      ]);
      if (isset($seen[$key])) {
        continue;
      }
      $seen[$key] = TRUE;
      $unique[] = $plan;
    }

    return $unique;
  }

  /**
   * @param string[][] $or_groups
   * @param string[] $and_facets
   * @param string[] $materials
   * @param string[] $genres
   *
   * @return array{
   *   or_groups: string[][],
   *   and_facets: string[],
   *   materials: string[],
   *   genres: string[],
   *   only_on_shelf: bool,
   *   message: string|null
   * }
   */
  private function plan(array $or_groups, array $and_facets, array $materials, array $genres, bool $only_on_shelf, ?string $message): array {
    return [
      'or_groups' => $or_groups,
      'and_facets' => array_values($and_facets),
      'materials' => array_values($materials),
      'genres' => array_values($genres),
      'only_on_shelf' => $only_on_shelf,
      'message' => $message,
    ];
  }

  /**
   * @param array<string, mixed> $payload
   * @param array{
   *   or_groups: string[][],
   *   and_facets: string[],
   *   materials: string[],
   *   genres: string[],
   *   only_on_shelf: bool,
   *   message: string|null
   * } $plan
   *
   * @return array{
   *   chip: string,
   *   sliders: array<string, int>,
   *   materials: string[],
   *   genres: string[],
   *   onlyOnShelf: bool
   * }
   */
  private function appliedProfile(array $payload, array $plan): array {
    $sliders = [];
    foreach ($payload['sliders'] ?? [] as $key => $position) {
      if (is_string($key)) {
        $sliders[$key] = (int) $position;
      }
    }

    $selection_count = 0;
    foreach ($payload['selections'] ?? [] as $selection) {
      if (is_string($selection) && $selection !== '') {
        $selection_count++;
      }
    }
    $kept_sliders = max(0, count($plan['and_facets']) - $selection_count);
    foreach ($this->profileCqlMapper->orderedSliderFacets($payload) as $index => $facet) {
      if ($index >= $kept_sliders) {
        $sliders[$facet['key']] = 50;
      }
    }

    $ui_materials = [];
    foreach ($plan['materials'] as $material) {
      $ui_materials[] = match ($material) {
        'bøger' => 'bog',
        'ebøger' => 'e-bog',
        'lydbøger' => 'lydbog',
        default => $material,
      };
    }

    $chip = '';
    if ($plan['or_groups'] !== []) {
      $chip = is_string($payload['chip'] ?? NULL) ? $payload['chip'] : '';
    }

    return [
      'chip' => $chip,
      'sliders' => $sliders,
      'materials' => array_values(array_unique($ui_materials)),
      'genres' => $plan['genres'],
      'onlyOnShelf' => $plan['only_on_shelf'],
    ];
  }

  /**
   * @param string[] $left
   * @param string[] $right
   */
  private function sameMaterials(array $left, array $right): bool {
    $left = array_values(array_unique($left));
    $right = array_values(array_unique($right));
    sort($left);
    sort($right);
    return $left === $right;
  }

}
