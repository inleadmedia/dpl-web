<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Turns FBI appeal subjects (MOOD/TEMPO/REALITY/STYLE) into a six-axis profile.
 *
 * The axes and their 0-4 positions mirror the Bogjagten v2/v3 prototypes
 * (Stemning, Tempo, Univers, Sprog, Følelser, Humor). Only terms that can be
 * placed on an axis are used; an axis without a placeable term stays NULL so
 * the UI can say "not specified" instead of inventing a value.
 */
final class AppealProfileMapper {

  /**
   * Axis keys, in prototype order.
   *
   * @var string[]
   */
  public const AXES = ['stemning', 'tempo', 'univers', 'sprog', 'foelelser', 'humor'];

  /**
   * FBI subject type per axis.
   *
   * @var array<string, string>
   */
  private const AXIS_TYPE = [
    'stemning' => 'MOOD',
    'tempo' => 'TEMPO',
    'univers' => 'REALITY',
    'sprog' => 'STYLE',
    'foelelser' => 'MOOD',
    'humor' => 'MOOD',
  ];

  /**
   * Term => position (0-4) per axis. Terms are lower case.
   *
   * @var array<string, array<string, int>>
   */
  private const TERMS = [
    'stemning' => [
      'glad' => 0, 'lys' => 0, 'optimistisk' => 0, 'hyggelig' => 0, 'varm' => 0, 'munter' => 0,
      'opløftende' => 1, 'livsbekræftende' => 1, 'håbefuld' => 1, 'trøstende' => 1, 'tryg' => 1,
      'nuanceret' => 2, 'eftertænksom' => 2, 'tankevækkende' => 2, 'dybsindig' => 2, 'filosofisk' => 2,
      'melankolsk' => 3, 'vemodig' => 3, 'sørgmodig' => 3, 'trist' => 3, 'smertefuld' => 3,
      'spændende' => 3, 'anspændt' => 3,
      'dyster' => 4, 'uhyggelig' => 4, 'mørk' => 4, 'grum' => 4, 'brutal' => 4, 'intens' => 4,
    ],
    'tempo' => [
      'dvælende' => 0, 'langsom' => 0, 'langsomt' => 0,
      'stille' => 1, 'roligt' => 1, 'rolig' => 1,
      'afbalanceret' => 2, 'moderat' => 2,
      'fremadskridende' => 3, 'hurtigt' => 3, 'tempofyldt' => 3,
      'hæsblæsende' => 4,
    ],
    'univers' => [
      'realistisk' => 0,
      'virkelighedsnær' => 1, 'virkelighedsnært' => 1, 'faktion' => 1,
      'spekulativ' => 2, 'spekulativt' => 2, 'dystopisk' => 2,
      'eventyrlig' => 3, 'eventyrligt' => 3, 'magisk' => 3,
      'fantastisk' => 4, 'overnaturligt' => 4, 'fantasifuld' => 4,
    ],
    'sprog' => [
      'let sprog' => 0, 'lettilgængeligt sprog' => 0, 'enkelt sprog' => 0, 'let at læse' => 0,
      'almindeligt sprog' => 1,
      'flydende sprog' => 2, 'flydende' => 2,
      'litterært sprog' => 3, 'poetisk sprog' => 3, 'handling på flere niveauer' => 3,
      'krævende sprog' => 4, 'komplekst sprog' => 4, 'eksperimenterende' => 4,
    ],
    'foelelser' => [
      'nøgtern' => 0, 'nøgternt' => 0, 'kølig' => 0,
      'behersket' => 1, 'afdæmpet' => 1,
      'indlevende' => 2, 'intim' => 2,
      'rørende' => 3, 'bevægende' => 3, 'gribende' => 3,
      'følelsesladet' => 4, 'følsom' => 4, 'hjerteskærende' => 4, 'romantisk' => 4,
    ],
    'humor' => [
      'alvorlig' => 0, 'alvorligt' => 0,
      'underspillet' => 1, 'ironisk' => 1,
      'lun' => 2, 'lun humor' => 2,
      'vittig' => 3, 'satirisk' => 3, 'sarkastisk' => 3,
      'humoristisk' => 4, 'morsom' => 4, 'komisk' => 4, 'sjov' => 4,
    ],
  ];

  /**
   * @param array<int, mixed> $subjects
   *   FBI subjects: [{display, type}, ...].
   *
   * @return array{
   *   profile: array<int, int|null>,
   *   labels: array<int, string|null>,
   *   terms: array<string, string[]>
   * }|null
   *   NULL when the work has no appeal terms at all.
   */
  public static function fromSubjects(array $subjects): ?array {
    $by_type = [];
    foreach ($subjects as $subject) {
      if (!is_array($subject)) {
        continue;
      }
      $type = (string) ($subject['type'] ?? '');
      $display = trim((string) ($subject['display'] ?? ''));
      if ($display === '' || !in_array($type, ['MOOD', 'TEMPO', 'REALITY', 'STYLE'], TRUE)) {
        continue;
      }
      $by_type[$type][] = $display;
    }

    if ($by_type === []) {
      return NULL;
    }

    $profile = [];
    $labels = [];
    foreach (self::AXES as $axis) {
      $positions = [];
      $first_label = NULL;
      foreach ($by_type[self::AXIS_TYPE[$axis]] ?? [] as $display) {
        $key = mb_strtolower($display);
        if (isset(self::TERMS[$axis][$key])) {
          $positions[] = self::TERMS[$axis][$key];
          $first_label ??= $display;
        }
      }
      if ($positions === []) {
        $profile[] = NULL;
        $labels[] = NULL;
        continue;
      }
      $profile[] = (int) round(array_sum($positions) / count($positions));
      $labels[] = mb_strtoupper(mb_substr($first_label, 0, 1)) . mb_substr($first_label, 1);
    }

    if (count(array_filter($profile, static fn ($v) => $v !== NULL)) === 0) {
      return NULL;
    }

    return [
      'profile' => $profile,
      'labels' => $labels,
      'terms' => array_map(static fn (array $list) => array_values(array_unique($list)), $by_type),
    ];
  }

}
