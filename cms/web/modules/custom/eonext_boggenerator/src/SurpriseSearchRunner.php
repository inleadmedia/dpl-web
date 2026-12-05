<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Runs surprise searches with progressively broader FBI queries until hits exist.
 */
final class SurpriseSearchRunner {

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
   *   surpriseProfile: array{chip: string, sliders: array<string, int>}|null
   * }
   */
  public function search(array $payload, int $limit, bool $only_on_shelf): array {
    $plans = $this->profileCqlMapper->surpriseSearchPlans($payload);
    shuffle($plans);

    $last = [
      'hitcount' => 0,
      'works' => [],
      'cql' => '',
      'surpriseProfile' => NULL,
    ];

    foreach ($plans as $plan) {
      $profile = $plan['profile'];
      unset($plan['profile']);

      $cql = $this->cqlBuilder->buildStructured(
        $plan['or_groups'],
        $plan['and_facets'],
        $plan['materials'],
        $this->profileCqlMapper->genresFromPayload($payload),
      );
      if ($cql === '') {
        continue;
      }

      $result = $this->searchClient->search($cql, $limit, $only_on_shelf);
      $last = [
        'hitcount' => $result['hitcount'],
        'works' => $result['works'],
        'cql' => $cql,
        'surpriseProfile' => $profile,
      ];

      if ($result['hitcount'] > 0 && $result['works'] !== []) {
        $last['resultGenres'] = $this->searchClient->topGenres($cql);
        return $last;
      }
    }

    if ($only_on_shelf && $last['cql'] !== '') {
      $fallback = $this->searchClient->search($last['cql'], $limit, FALSE);
      if ($fallback['hitcount'] > 0 && $fallback['works'] !== []) {
        return [
          'hitcount' => $fallback['hitcount'],
          'works' => $fallback['works'],
          'cql' => $last['cql'],
          'surpriseProfile' => $last['surpriseProfile'],
          'resultGenres' => $this->searchClient->topGenres($last['cql']),
        ];
      }
    }

    return $last;
  }

}