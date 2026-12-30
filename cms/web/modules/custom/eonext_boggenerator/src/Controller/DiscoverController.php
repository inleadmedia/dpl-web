<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\eonext_boggenerator\FbiSearchClient;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mood, suggest and book-first browse endpoints for v4/v5.
 */
final class DiscoverController extends ControllerBase {

  public function __construct(
    private readonly FbiSearchClient $searchClient,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(FbiSearchClient::class),
    );
  }

  public function mood(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $plus = $this->stringList($payload['plus'] ?? []);
    $minus = $this->stringList($payload['minus'] ?? []);
    $limit = isset($payload['limit']) ? (int) $payload['limit'] : 24;
    $works = $this->searchClient->moodTagRecommend($plus, $plus, $minus, $limit);

    return new JsonResponse([
      'hitcount' => count($works),
      'works' => $works,
      'plus' => $plus,
      'minus' => $minus,
    ]);
  }

  public function suggest(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $q = is_string($payload['q'] ?? NULL) ? $payload['q'] : '';
    $limit = isset($payload['limit']) ? (int) $payload['limit'] : 8;

    return new JsonResponse([
      'suggestions' => $this->searchClient->moodSuggest($q, $limit),
    ]);
  }

  public function explore(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $id = is_string($payload['id'] ?? NULL) ? trim($payload['id']) : '';
    $q = is_string($payload['q'] ?? NULL) ? trim($payload['q']) : '';

    if ($id === '' && $q !== '') {
      $titles = $this->searchClient->searchTitles($q, 8);
      $works = $titles['works'];
      if ($works === []) {
        foreach ($this->searchClient->moodSuggest($q, 8) as $suggestion) {
          if (!empty($suggestion['work']['id'])) {
            $works[] = $suggestion['work'];
          }
        }
      }
      $first = $works[0]['id'] ?? '';
      if ($first === '') {
        return new JsonResponse([
          'work' => NULL,
          'candidates' => [],
          'similarMood' => [],
          'similarReaders' => [],
          'series' => NULL,
          'universe' => NULL,
        ]);
      }
      $id = $first;
      $candidates = $works;
    }
    else {
      $candidates = [];
    }

    $work = $this->searchClient->getWork($id);
    if ($work === NULL) {
      return new JsonResponse([
        'work' => NULL,
        'candidates' => $candidates,
        'similarMood' => [],
        'similarReaders' => [],
        'series' => NULL,
        'universe' => NULL,
      ], 404);
    }

    $series = NULL;
    if (($work['seriesId'] ?? '') !== '' || ($work['series'] ?? '') !== '') {
      $series = $this->searchClient->seriesShelf(
        (string) ($work['seriesId'] ?? ''),
        (string) ($work['series'] ?? ''),
      );
      $series['works'] = $this->withoutWork($series['works'] ?? [], $id);
      $series['hitcount'] = count($series['works']);
    }

    $universe = NULL;
    if (($work['universeKey'] ?? '') !== '' || ($work['universeId'] ?? '') !== '') {
      $universe = $this->searchClient->universeShelf(
        (string) ($work['universeKey'] ?? ''),
        (string) ($work['universeId'] ?? ''),
      );
      $universe['works'] = $this->withoutWork($universe['works'] ?? [], $id);
      $universe['hitcount'] = count($universe['works']);
    }

    return new JsonResponse([
      'work' => $work,
      'candidates' => $candidates,
      'similarMood' => $this->withoutWork($this->searchClient->moodWorkRecommend([$id], [], 12), $id),
      'similarReaders' => $this->withoutWork($this->searchClient->recommend($id, 12), $id),
      'series' => $series,
      'universe' => $universe,
    ]);
  }

  public function browse(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $kind = is_string($payload['kind'] ?? NULL) ? $payload['kind'] : '';
    $value = is_string($payload['value'] ?? NULL) ? $payload['value'] : '';
    $id = is_string($payload['id'] ?? NULL) ? $payload['id'] : '';
    $limit = isset($payload['limit']) ? (int) $payload['limit'] : 16;

    if ($kind === 'series') {
      $shelf = $this->searchClient->seriesShelf($id, $value, $limit);
      $shelf['works'] = $this->withoutWork($shelf['works'] ?? [], $id);
      $shelf['hitcount'] = count($shelf['works']);
      return new JsonResponse($shelf);
    }
    if ($kind === 'universe') {
      $shelf = $this->searchClient->universeShelf($value, $id, $limit);
      $shelf['works'] = $this->withoutWork($shelf['works'] ?? [], $id);
      $shelf['hitcount'] = count($shelf['works']);
      return new JsonResponse($shelf);
    }
    if (in_array($kind, ['setting', 'location'], TRUE)) {
      $shelf = $this->searchClient->browsePlace($kind, $value, $limit);
      $shelf['works'] = $this->withoutWork($shelf['works'] ?? [], $id);
      $shelf['hitcount'] = count($shelf['works']);
      return new JsonResponse($shelf);
    }

    return new JsonResponse(['hitcount' => 0, 'works' => []], 400);
  }

  /**
   * @param array<int, array<string, mixed>> $works
   *
   * @return array<int, array<string, mixed>>
   */
  private function withoutWork(array $works, string $id): array {
    if ($id === '') {
      return $works;
    }
    return array_values(array_filter(
      $works,
      static fn(array $work): bool => (string) ($work['id'] ?? '') !== $id,
    ));
  }

  /**
   * @param mixed $value
   *
   * @return string[]
   */
  private function stringList(mixed $value): array {
    if (!is_array($value)) {
      return [];
    }
    $items = [];
    foreach ($value as $item) {
      if (is_string($item) && trim($item) !== '') {
        $items[] = trim($item);
      }
    }
    return $items;
  }

}
