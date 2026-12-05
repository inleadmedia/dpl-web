<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Maps litteraturfinder chips and sliders to FBI facet values.
 */
final class ProfileCqlMapper {

  /**
   * @var array<string, string[]>
   */
  private const CHIPS = [
    'til-dig' => ['Glad', 'Hyggelig'],
    'hyggelaesning' => ['Hyggelig', 'Tryg', 'Varm'],
    'nervepirrende' => ['Spændende', 'Anspændt', 'Gribende'],
    'taenke' => ['Filosofisk', 'Tankevækkende', 'Dybsindig'],
    'eventyr' => ['Eventyrlig', 'Fantasifuld', 'Magisk'],
  ];

  /**
   * @var array<string, array{low: string[], high: string[]}>
   */
  private const SLIDERS = [
    'stemning' => [
      'low' => ['Glad', 'Optimistisk', 'Hyggelig'],
      'high' => ['Dyster', 'Uhyggelig', 'Melankolsk'],
    ],
    'tempo' => [
      'low' => ['Dvælende', 'Statisk'],
      'high' => ['Hæsblæsende', 'Hurtigt', 'Fremadskridende'],
    ],
    'univers' => [
      'low' => ['Realistisk', 'Faktion'],
      'high' => ['Fantastisk', 'Eventyrlig', 'Overnaturligt'],
    ],
    'sprog' => [
      'low' => ['Lettilgængeligt sprog', 'Almindeligt sprog'],
      'high' => ['Krævende sprog', 'Poetisk sprog'],
    ],
    'foelelser' => [
      'low' => ['Nøgternt sprog'],
      'high' => ['Følelsesladet', 'Bevægende', 'Følsom'],
    ],
    'humor' => [
      'low' => ['Dyster'],
      'high' => ['Humoristisk', 'Lun humor', 'Komisk'],
    ],
  ];

  /**
   * @param array<string, mixed> $payload
   *
   * @return array{or_groups: string[][], and_facets: string[], materials: string[]}
   */
  public function structuredFromPayload(array $payload): array {
    $or_groups = [];
    $and_facets = [];
    $materials = [];

    foreach ($payload['selections'] ?? [] as $selection) {
      if (is_string($selection) && $selection !== '') {
        $and_facets[] = $selection;
      }
    }

    $chip = is_string($payload['chip'] ?? NULL) ? $payload['chip'] : '';
    if ($chip !== '' && isset(self::CHIPS[$chip])) {
      $or_groups[] = self::CHIPS[$chip];
    }

    if (!empty($payload['sliders']) && is_array($payload['sliders'])) {
      foreach ($payload['sliders'] as $key => $position) {
        if (!is_string($key)) {
          continue;
        }
        $picked = $this->pickSliderValue($key, (int) $position);
        if ($picked !== '') {
          $and_facets[] = $picked;
        }
      }
    }

    $materials = $this->materialsFromPayload($payload);

    if ($or_groups === [] && $and_facets === [] && $chip === 'til-dig') {
      $or_groups[] = self::CHIPS['til-dig'];
    }

    return [
      'or_groups' => $or_groups,
      'and_facets' => array_values(array_unique($and_facets)),
      'materials' => array_values(array_unique($materials)),
    ];
  }

  /**
   * @param array<string, mixed> $payload
   *
   * @return string[]
   *
   * @deprecated Use structuredFromPayload(); kept for tests.
   */
  public function valuesFromPayload(array $payload): array {
    $structured = $this->structuredFromPayload($payload);
    return array_merge(
      array_merge(...$structured['or_groups'] ?: [[]]),
      $structured['and_facets'],
      $structured['materials'],
    );
  }

  /**
   * Ordered surprise attempts (broad → narrow) until FBI returns hits.
   *
   * @param array<string, mixed> $payload
   *
   * @return array<int, array{
   *   or_groups: string[][],
   *   and_facets: string[],
   *   materials: string[],
   *   profile: array{chip: string, sliders: array<string, int>}
   * }>
   */
  public function surpriseSearchPlans(array $payload): array {
    $materials = $this->materialsFromPayload($payload);
    if ($materials === []) {
      $materials = ['bøger', 'ebøger', 'lydbøger'];
    }

    $neutral_sliders = $this->neutralSliderPositions();
    $plans = [];
    $chip_keys = array_keys(self::CHIPS);
    shuffle($chip_keys);

    foreach ($chip_keys as $chip_key) {
      $plans[] = [
        'or_groups' => [self::CHIPS[$chip_key]],
        'and_facets' => [],
        'materials' => $materials,
        'profile' => [
          'chip' => $chip_key,
          'sliders' => $neutral_sliders,
        ],
      ];
    }

    for ($i = 0; $i < 6; $i++) {
      $chip_key = $chip_keys[array_rand($chip_keys)];
      $slider_key = array_rand(self::SLIDERS);
      $pool = self::SLIDERS[$slider_key];
      $low = random_int(0, 1) === 0;
      $options = $low ? $pool['low'] : $pool['high'];
      $term = $options[array_rand($options)];
      $sliders = $neutral_sliders;
      $sliders[$slider_key] = $low ? 20 : 80;

      $plans[] = [
        'or_groups' => [self::CHIPS[$chip_key]],
        'and_facets' => [$term],
        'materials' => $materials,
        'profile' => [
          'chip' => $chip_key,
          'sliders' => $sliders,
        ],
      ];
    }

    $plans[] = [
      'or_groups' => [],
      'and_facets' => [],
      'materials' => $materials,
      'profile' => [
        'chip' => 'til-dig',
        'sliders' => $neutral_sliders,
      ],
    ];

    return $plans;
  }

  /**
   * @param array<string, mixed> $payload
   *
   * @return string[]
   */
  public function genresFromPayload(array $payload): array {
    $allowed = [
      'krimi',
      'spænding',
      'kærlighed',
      'fantasy',
      'science fiction',
      'historisk',
      'gys',
      'humor',
    ];
    $genres = [];
    foreach ($payload['genres'] ?? [] as $genre) {
      if (!is_string($genre)) {
        continue;
      }
      $genre = mb_strtolower(trim($genre));
      if (in_array($genre, $allowed, TRUE)) {
        $genres[] = $genre;
      }
    }
    return array_values(array_unique($genres));
  }

  /**
   * @param array<string, mixed> $payload
   *
   * @return string[]
   */
  public function materialsFromPayload(array $payload): array {
    $materials = [];
    foreach ($payload['materials'] ?? [] as $material) {
      if (!is_string($material)) {
        continue;
      }
      $materials[] = match ($material) {
        'bog' => 'bøger',
        'e-bog', 'ebog' => 'ebøger',
        'lydbog' => 'lydbøger',
        default => $material,
      };
    }

    return array_values(array_unique($materials));
  }

  /**
   * Slider extremes that became AND facets, in payload order.
   *
   * @param array<string, mixed> $payload
   *
   * @return array<int, array{key: string, position: int, term: string}>
   */
  public function orderedSliderFacets(array $payload): array {
    $facets = [];
    foreach ($payload['sliders'] ?? [] as $key => $position) {
      if (!is_string($key)) {
        continue;
      }
      $position = (int) $position;
      $term = $this->pickSliderValue($key, $position);
      if ($term === '') {
        continue;
      }
      $facets[] = [
        'key' => $key,
        'position' => $position,
        'term' => $term,
      ];
    }
    return $facets;
  }

  /**
   * @return array<string, int>
   */
  private function neutralSliderPositions(): array {
    $positions = [];
    foreach (array_keys(self::SLIDERS) as $key) {
      $positions[$key] = 50;
    }
    return $positions;
  }

  private function pickSliderValue(string $key, int $position): string {
    $position = max(0, min(100, $position));
    $pool = self::SLIDERS[$key] ?? NULL;
    if ($pool === NULL) {
      return '';
    }

    if ($position <= 33) {
      $options = $pool['low'];
      $index = (int) round($position / 33 * (count($options) - 1));
    }
    elseif ($position >= 67) {
      $options = $pool['high'];
      $index = (int) round(($position - 67) / 33 * (count($options) - 1));
    }
    else {
      return '';
    }

    return $options[max(0, min(count($options) - 1, $index))] ?? '';
  }

}