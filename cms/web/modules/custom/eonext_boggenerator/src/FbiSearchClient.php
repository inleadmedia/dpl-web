<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

use Drupal\dpl_fbi\Fbi;
use Drupal\dpl_library_agency\Branch\BranchRepositoryInterface;
use Drupal\dpl_library_agency\BranchSettings;
use Drupal\dpl_library_token\LibraryTokenHandler;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;

/**
 * FBI complexSearch client for the boggenerator grid.
 */
final class FbiSearchClient {

  private const GENRE_QUERY = <<<'GRAPHQL'
    query BoggeneratorGenres(
      $cql: String!
      $filters: ComplexSearchFiltersInput!
      $facets: ComplexSearchFacetsInput!
    ) {
      complexSearch(cql: $cql, filters: $filters, facets: $facets) {
        facets {
          name
          values { key score }
        }
      }
    }
    GRAPHQL;

  private const QUERY = <<<'GRAPHQL'
    query BoggeneratorComplexSearch(
      $cql: String!
      $offset: Int!
      $limit: PaginationLimitScalar!
      $filters: ComplexSearchFiltersInput!
    ) {
      complexSearch(cql: $cql, filters: $filters) {
        hitcount
        works(offset: $offset, limit: $limit) {
          workId
          titles { main }
          abstract
          creators { display }
          subjects { all { display type } }
          series { title numberInSeries }
          manifestations {
            latest { cover { detail_207 } }
            bestRepresentation { cover { detail_207 } }
            all {
              materialTypes {
                materialTypeGeneral { display }
                materialTypeSpecific { display }
              }
            }
          }
        }
      }
    }
    GRAPHQL;

  public function __construct(
    private readonly Fbi $fbi,
    private readonly LibraryTokenHandler $tokenHandler,
    private readonly BranchRepositoryInterface $branchRepository,
    private readonly BranchSettings $branchSettings,
    private readonly ClientInterface $httpClient,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Highest-scoring genreandform values inside a result set.
   *
   * @return string[]
   */
  public function topGenres(string $cql, int $limit = 5): array {
    $limit = max(1, min(20, $limit));
    if ($cql === '') {
      return [];
    }
    try {
      $payload = $this->postGraphQl(self::GENRE_QUERY, [
        'cql' => $cql,
        'filters' => ['branchId' => $this->getSearchBranchIds()],
        'facets' => [
          'facetLimit' => $limit,
          'facets' => ['GENREANDFORM'],
        ],
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator genre facet failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return [];
    }

    $genres = [];
    foreach ($payload['data']['complexSearch']['facets'] ?? [] as $facet) {
      $name = (string) ($facet['name'] ?? '');
      if ($name !== '' && !str_contains(strtolower($name), 'genreandform')) {
        continue;
      }
      foreach ($facet['values'] ?? [] as $value) {
        $key = trim((string) ($value['key'] ?? ''));
        if ($key !== '') {
          $genres[] = $key;
        }
      }
    }

    return array_slice(array_values(array_unique($genres)), 0, $limit);
  }

  /**
   * @return array{hitcount: int, works: array<int, array<string, mixed>>}
   */
  public function search(string $cql, int $limit = 100, bool $only_on_shelf = FALSE): array {
    if ($cql === '') {
      return ['hitcount' => 0, 'works' => []];
    }

    $filters = ['branchId' => $this->getSearchBranchIds()];
    if ($only_on_shelf) {
      $filters['status'] = ['ONSHELF'];
    }

    $variables = [
      'cql' => $cql,
      'offset' => 0,
      'limit' => max(1, min(100, $limit)),
      'filters' => $filters,
    ];

    try {
      $payload = $this->postGraphQl(self::QUERY, $variables);

      $hitcount = (int) ($payload['data']['complexSearch']['hitcount'] ?? 0);
      $works_raw = $payload['data']['complexSearch']['works'] ?? [];
      $works = [];
      foreach ($works_raw as $work) {
        if (!is_array($work)) {
          continue;
        }
        $mapped = $this->mapWork($work);
        if ($mapped['id'] !== '') {
          $works[] = $mapped;
        }
      }

      return ['hitcount' => $hitcount, 'works' => $works];
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator FBI search failed: @message', [
        '@message' => $exception->getMessage(),
      ]);

      return ['hitcount' => 0, 'works' => []];
    }
  }

  /**
   * @param array<string, mixed> $variables
   *
   * @return array<string, mixed>
   */
  private function postGraphQl(string $query, array $variables): array {
    $response = $this->httpClient->request('POST', $this->fbi->getServiceUrl('local'), [
      'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . ($this->tokenHandler->getToken()?->token ?? ''),
      ],
      'json' => [
        'query' => $query,
        'variables' => $variables,
      ],
      'timeout' => 30,
    ]);

    $payload = json_decode((string) $response->getBody(), TRUE, flags: JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
      throw new \RuntimeException('Unexpected FBI response');
    }
    if (!empty($payload['errors'])) {
      throw new \RuntimeException((string) ($payload['errors'][0]['message'] ?? 'Unknown FBI error'));
    }

    return $payload;
  }

  /**
   * @param array<string, mixed> $work
   *
   * @return array<string, mixed>
   */
  private function mapWork(array $work): array {
    $id = (string) ($work['workId'] ?? '');
    $titles = array_values(array_filter(array_map('strval', $work['titles']['main'] ?? [])));
    $creators = [];
    foreach ($work['creators'] ?? [] as $creator) {
      if (!empty($creator['display'])) {
        $creators[] = (string) $creator['display'];
      }
    }

    $abstract = '';
    if (!empty($work['abstract']) && is_array($work['abstract'])) {
      $abstract = (string) ($work['abstract'][0] ?? '');
    }

    $series = $work['series'][0] ?? NULL;
    $series_title = is_array($series) ? (string) ($series['title'] ?? '') : '';
    $series_number = is_array($series) ? (string) ($series['numberInSeries'] ?? '') : '';

    $types = [];
    foreach ($work['manifestations']['all'] ?? [] as $manifestation) {
      foreach ($manifestation['materialTypes'] ?? [] as $material_type) {
        $label = $material_type['materialTypeSpecific']['display']
          ?? $material_type['materialTypeGeneral']['display']
          ?? '';
        if ($label !== '') {
          $types[] = (string) $label;
        }
      }
    }
    $types = array_values(array_unique($types));
    sort($types);

    $cover = $this->pickCover($work['manifestations'] ?? []);

    return [
      'id' => $id,
      'title' => $titles[0] ?? '',
      'titles' => $titles,
      'creators' => $creators,
      'abstract' => $abstract,
      'cover' => $cover,
      'types' => $types,
      'series' => $series_title,
      'seriesNumber' => $series_number,
      'appeal' => AppealProfileMapper::fromSubjects($work['subjects']['all'] ?? []),
    ];
  }

  /**
   * @param array<string, mixed> $manifestations
   */
  private function pickCover(array $manifestations): string {
    $candidates = [];
    foreach (['bestRepresentation', 'latest'] as $key) {
      $url = $manifestations[$key]['cover']['detail_207'] ?? '';
      if (is_string($url) && $url !== '') {
        $candidates[] = $url;
      }
    }

    foreach ($candidates as $url) {
      if (!str_contains($url, 'default-forsider.dbc.dk')) {
        return $url;
      }
    }

    return $candidates[0] ?? '';
  }

  /**
   * @return string[]
   */
  private function getSearchBranchIds(): array {
    $branch_ids = [];

    foreach ($this->branchRepository->getBranches() as $branch) {
      if (in_array($branch->id, $this->branchSettings->getExcludedSearchBranches(), TRUE)) {
        continue;
      }

      if (preg_match('/-(\d+)/', $branch->id, $matches)) {
        $branch_ids[] = $matches[1];
      }
    }

    return $branch_ids;
  }

}