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

    if (!empty($payload['surprise'])) {
      foreach (self::SLIDERS as $pool) {
        $options = array_merge($pool['low'], $pool['high']);
        $and_facets[] = $options[array_rand($options)];
      }
    }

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