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
          series { seriesId title numberInSeries }
          universes { universeId key title }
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
    $series_id = is_array($series) ? (string) ($series['seriesId'] ?? '') : '';

    $universe = $work['universes'][0] ?? NULL;
    $universe_key = is_array($universe) ? (string) ($universe['key'] ?? '') : '';
    $universe_id = is_array($universe) ? (string) ($universe['universeId'] ?? '') : '';
    $universe_title = is_array($universe) ? (string) ($universe['title'] ?? '') : '';

    $places = [];
    foreach ($work['subjects']['all'] ?? [] as $subject) {
      $type = strtoupper((string) ($subject['type'] ?? ''));
      $display = trim((string) ($subject['display'] ?? ''));
      if ($display === '' || !in_array($type, ['LOCATION', 'SETTING'], TRUE)) {
        continue;
      }
      $places[] = [
        'kind' => $type === 'SETTING' ? 'setting' : 'location',
        'value' => $display,
      ];
    }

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
      'seriesId' => $series_id,
      'universeKey' => $universe_key,
      'universeId' => $universe_id,
      'universeTitle' => $universe_title,
      'places' => $places,
      'appeal' => AppealProfileMapper::fromSubjects($work['subjects']['all'] ?? []),
    ];
  }

  /**
   * @param string[] $tags
   * @param string[] $plus
   * @param string[] $minus
   *
   * @return array<int, array<string, mixed>>
   */
  public function moodTagRecommend(array $tags, array $plus, array $minus, int $limit = 24): array {
    $tags = $this->normalizeMoodTags($tags);
    $plus = $this->normalizeMoodTags($plus);
    $minus = $this->normalizeMoodTags($minus);
    if ($tags === []) {
      $tags = $plus;
    }
    if ($tags === []) {
      return [];
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorMoodTags(
        $tags: [String!]!
        $plus: [String!]
        $minus: [String!]
        $limit: Int
      ) {
        mood {
          moodTagRecommend(tags: $tags, plus: $plus, minus: $minus, limit: $limit, hasCover: true) {
            similarity
            work {
              workId
              titles { main }
              abstract
              creators { display }
              subjects { all { display type } }
              series { seriesId title numberInSeries }
              universes { universeId key title }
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
      }
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, [
        'tags' => $tags,
        'plus' => $plus !== [] ? $plus : $tags,
        'minus' => $minus,
        'limit' => max(1, min(40, $limit)),
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator moodTagRecommend failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return [];
    }

    return $this->mapRecommendList($payload['data']['mood']['moodTagRecommend'] ?? []);
  }

  /**
   * @return array<int, array{term: string, type: string, work: array<string, mixed>|null}>
   */
  public function moodSuggest(string $q, int $limit = 8): array {
    $q = trim($q);
    if ($q === '') {
      return [];
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorMoodSuggest($q: String!, $limit: Int) {
        mood {
          moodSuggest(q: $q, limit: $limit) {
            response {
              term
              type
              work {
                workId
                titles { main }
                creators { display }
                series { seriesId title numberInSeries }
                universes { universeId key title }
                manifestations {
                  latest { cover { detail_207 } }
                  bestRepresentation { cover { detail_207 } }
                }
              }
            }
          }
        }
      }
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, [
        'q' => $q,
        'limit' => max(1, min(12, $limit)),
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator moodSuggest failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return [];
    }

    $items = [];
    foreach ($payload['data']['mood']['moodSuggest']['response'] ?? [] as $row) {
      if (!is_array($row)) {
        continue;
      }
      $work = is_array($row['work'] ?? NULL) ? $this->mapWork($row['work']) : NULL;
      $items[] = [
        'term' => (string) ($row['term'] ?? ''),
        'type' => (string) ($row['type'] ?? ''),
        'work' => ($work && $work['id'] !== '') ? $work : NULL,
      ];
    }

    return $items;
  }

  /**
   * @param string[] $likes
   * @param string[] $dislikes
   *
   * @return array<int, array<string, mixed>>
   */
  public function moodWorkRecommend(array $likes, array $dislikes = [], int $limit = 12): array {
    $likes = array_values(array_filter(array_map('strval', $likes)));
    if ($likes === []) {
      return [];
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorMoodWork(
        $likes: [String!]!
        $dislikes: [String!]
        $limit: Int
      ) {
        mood {
          moodWorkRecommend(likes: $likes, dislikes: $dislikes, limit: $limit, hasCover: true) {
            similarity
            work {
              workId
              titles { main }
              abstract
              creators { display }
              subjects { all { display type } }
              series { seriesId title numberInSeries }
              universes { universeId key title }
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
      }
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, [
        'likes' => $likes,
        'dislikes' => array_values(array_filter(array_map('strval', $dislikes))),
        'limit' => max(1, min(24, $limit)),
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator moodWorkRecommend failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return [];
    }

    return $this->mapRecommendList($payload['data']['mood']['moodWorkRecommend'] ?? []);
  }

  /**
   * @return array<int, array<string, mixed>>
   */
  public function recommend(string $id, int $limit = 12): array {
    if ($id === '') {
      return [];
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorRecommend($id: String!, $limit: Int) {
        recommend(id: $id, limit: $limit) {
          result {
            work {
              workId
              titles { main }
              abstract
              creators { display }
              subjects { all { display type } }
              series { seriesId title numberInSeries }
              universes { universeId key title }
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
      }
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, [
        'id' => $id,
        'limit' => max(1, min(24, $limit)),
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator recommend failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return [];
    }

    $works = [];
    foreach ($payload['data']['recommend']['result'] ?? [] as $row) {
      if (!is_array($row['work'] ?? NULL)) {
        continue;
      }
      $mapped = $this->mapWork($row['work']);
      if ($mapped['id'] !== '') {
        $works[] = $mapped;
      }
    }

    return $works;
  }

  /**
   * @return array<string, mixed>|null
   */
  public function getWork(string $id): ?array {
    if ($id === '') {
      return NULL;
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorWork($id: String!) {
        work(id: $id) {
          workId
          titles { main }
          abstract
          creators { display }
          subjects { all { display type } }
          series { seriesId title numberInSeries }
          universes { universeId key title }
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
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, ['id' => $id]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator work lookup failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return NULL;
    }

    $work = $payload['data']['work'] ?? NULL;
    if (!is_array($work)) {
      return NULL;
    }
    $mapped = $this->mapWork($work);
    return $mapped['id'] !== '' ? $mapped : NULL;
  }

  /**
   * @return array{title: string, hitcount: int, works: array<int, array<string, mixed>>}
   */
  public function seriesShelf(string $series_id, string $series_title, int $limit = 16): array {
    $title = $series_title;
    $works = [];

    if ($series_id !== '') {
      $query = <<<'GRAPHQL'
        query BoggeneratorSeries($id: String!, $limit: Int) {
          series(seriesId: $id) {
            title
            hitcount
            members(limit: $limit, offset: 0) {
              numberInSeries
              work {
                workId
                titles { main }
                abstract
                creators { display }
                subjects { all { display type } }
                series { seriesId title numberInSeries }
                universes { universeId key title }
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
        }
        GRAPHQL;
      try {
        $payload = $this->postGraphQl($query, [
          'id' => $series_id,
          'limit' => max(1, min(24, $limit)),
        ]);
        $series = $payload['data']['series'] ?? NULL;
        if (is_array($series)) {
          $title = (string) ($series['title'] ?? $title);
          foreach ($series['members'] ?? [] as $member) {
            if (!is_array($member['work'] ?? NULL)) {
              continue;
            }
            $mapped = $this->mapWork($member['work']);
            if ($mapped['id'] === '') {
              continue;
            }
            if (!empty($member['numberInSeries'])) {
              $mapped['seriesNumber'] = (string) $member['numberInSeries'];
            }
            $works[] = $mapped;
          }
        }
      }
      catch (\Throwable $exception) {
        $this->logger->error('Boggenerator series lookup failed: @message', [
          '@message' => $exception->getMessage(),
        ]);
      }
    }

    $books = array_values(array_filter($works, fn(array $work): bool => $this->looksLikeBook($work)));
    if ($books !== []) {
      return [
        'title' => $title,
        'hitcount' => count($books),
        'works' => $books,
      ];
    }

    // Podcasts, films and other non-book series members should still appear.
    if ($works !== []) {
      return [
        'title' => $title,
        'hitcount' => count($works),
        'works' => $works,
      ];
    }

    if ($series_title !== '') {
      $safe = str_replace('"', '', $series_title);
      $cql = 'term.series="' . $safe . '" AND dk5="sk"';
      $search = $this->search($cql, $limit);
      if ($search['works'] !== []) {
        return [
          'title' => $title !== '' ? $title : $series_title,
          'hitcount' => $search['hitcount'],
          'works' => $search['works'],
        ];
      }

      $search = $this->search('term.series="' . $safe . '"', $limit);
      return [
        'title' => $title !== '' ? $title : $series_title,
        'hitcount' => $search['hitcount'],
        'works' => $search['works'],
      ];
    }

    return [
      'title' => $title,
      'hitcount' => count($works),
      'works' => $works,
    ];
  }

  /**
   * @return array{title: string, description: string, hitcount: int, works: array<int, array<string, mixed>>}
   */
  public function universeShelf(string $key, string $universe_id, int $limit = 16): array {
    if ($key === '' && $universe_id === '') {
      return ['title' => '', 'description' => '', 'hitcount' => 0, 'works' => []];
    }

    $query = <<<'GRAPHQL'
      query BoggeneratorUniverse($key: String, $id: String, $limit: Int) {
        universe(key: $key, universeId: $id) {
          title
          description
          content(limit: $limit, offset: 0) {
            hitcount
            entries {
              __typename
              ... on Work {
                workId
                titles { main }
                abstract
                creators { display }
                subjects { all { display type } }
                series { seriesId title numberInSeries }
                universes { universeId key title }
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
        }
      }
      GRAPHQL;

    try {
      $payload = $this->postGraphQl($query, [
        'key' => $key !== '' ? $key : NULL,
        'id' => $universe_id !== '' ? $universe_id : NULL,
        'limit' => max(8, min(40, $limit * 2)),
      ]);
    }
    catch (\Throwable $exception) {
      $this->logger->error('Boggenerator universe lookup failed: @message', [
        '@message' => $exception->getMessage(),
      ]);
      return ['title' => '', 'description' => '', 'hitcount' => 0, 'works' => []];
    }

    $universe = $payload['data']['universe'] ?? NULL;
    if (!is_array($universe)) {
      return ['title' => '', 'description' => '', 'hitcount' => 0, 'works' => []];
    }

    $works = [];
    foreach ($universe['content']['entries'] ?? [] as $entry) {
      if (!is_array($entry) || ($entry['__typename'] ?? '') !== 'Work') {
        continue;
      }
      $mapped = $this->mapWork($entry);
      if ($mapped['id'] !== '') {
        $works[] = $mapped;
      }
      if (count($works) >= $limit) {
        break;
      }
    }

    return [
      'title' => (string) ($universe['title'] ?? ''),
      'description' => (string) ($universe['description'] ?? ''),
      'hitcount' => (int) ($universe['content']['hitcount'] ?? count($works)),
      'works' => $works,
    ];
  }

  /**
   * @return array{hitcount: int, works: array<int, array<string, mixed>>}
   */
  public function browsePlace(string $kind, string $value, int $limit = 16): array {
    $value = trim($value);
    if ($value === '') {
      return ['hitcount' => 0, 'works' => []];
    }
    $safe = str_replace("'", "''", $value);
    $cql = $kind === 'setting'
      ? "phrase.setting='" . $safe . "' AND dk5='sk'"
      : "phrase.subject='" . $safe . "' AND dk5='sk'";

    return $this->search($cql, $limit);
  }

  /**
   * Title search used by the book-first picker.
   *
   * @return array{hitcount: int, works: array<int, array<string, mixed>>}
   */
  public function searchTitles(string $q, int $limit = 8): array {
    $q = trim($q);
    if ($q === '') {
      return ['hitcount' => 0, 'works' => []];
    }
    $safe = str_replace('"', '', $q);
    $result = $this->search('phrase.title="' . $safe . '" AND dk5="sk"', $limit);
    if ($result['hitcount'] > 0) {
      return $result;
    }

    return $this->search('term.title="' . $safe . '" AND dk5="sk"', $limit);
  }

  /**
   * @param array<int, mixed> $rows
   *
   * @return array<int, array<string, mixed>>
   */
  private function mapRecommendList(array $rows): array {
    $works = [];
    foreach ($rows as $row) {
      if (!is_array($row) || !is_array($row['work'] ?? NULL)) {
        continue;
      }
      $mapped = $this->mapWork($row['work']);
      if ($mapped['id'] === '') {
        continue;
      }
      if (isset($row['similarity']) && is_numeric($row['similarity'])) {
        $mapped['similarity'] = round((float) $row['similarity'] * 100);
      }
      $works[] = $mapped;
    }
    return $works;
  }

  /**
   * @param string[] $tags
   *
   * @return string[]
   */
  private function normalizeMoodTags(array $tags): array {
    $clean = [];
    foreach ($tags as $tag) {
      if (!is_string($tag)) {
        continue;
      }
      $tag = mb_strtolower(trim($tag));
      if ($tag === '' || mb_strlen($tag) > 60) {
        continue;
      }
      $clean[] = $tag;
    }
    return array_slice(array_values(array_unique($clean)), 0, 8);
  }

  /**
   * @param array<string, mixed> $work
   */
  private function looksLikeBook(array $work): bool {
    $types = array_map('mb_strtolower', $work['types'] ?? []);
    foreach ($types as $type) {
      if (str_contains($type, 'bog') || str_contains($type, 'lyd') || str_contains($type, 'e-bog')) {
        return TRUE;
      }
    }
    return $types === [];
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