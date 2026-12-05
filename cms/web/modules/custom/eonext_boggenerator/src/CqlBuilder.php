<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator;

/**
 * Builds FBI CQL from boggenerator facet and material selections.
 */
final class CqlBuilder {

  /**
   * @param string[] $values
   *   Raw checkbox values (name="lg[]") — legacy, all ANDed.
   */
  public function build(array $values): string {
    $facets = [];
    $materials = [];
    foreach ($values as $value) {
      if ($this->isMaterialValue($value)) {
        $materials[] = $value;
      }
      else {
        $facets[] = $value;
      }
    }

    return $this->buildStructured(
      $facets !== [] ? [$facets] : [],
      [],
      $materials,
    );
  }

  /**
   * @param string[][] $or_groups
   *   Facet groups; values inside a group are ORed, groups are ANDed.
   * @param string[] $and_facets
   *   Single facets ANDed onto the query.
   * @param string[] $materials
   *   Material types ORed together.
   * @param string[] $genres
   *   Main genres ORed together.
   */
  public function buildStructured(array $or_groups, array $and_facets, array $materials, array $genres = []): string {
    $parts = [];

    foreach ($or_groups as $group) {
      $group_parts = [];
      foreach ($group as $value) {
        $condition = $this->conditionForValue($value);
        if ($condition !== '') {
          $group_parts[] = $condition;
        }
      }
      if (count($group_parts) === 1) {
        $parts[] = $group_parts[0];
      }
      elseif (count($group_parts) > 1) {
        $parts[] = '(' . implode(' OR ', $group_parts) . ')';
      }
    }

    foreach ($and_facets as $value) {
      $condition = $this->conditionForValue($value);
      if ($condition !== '') {
        $parts[] = $condition;
      }
    }

    $material_parts = [];
    foreach ($materials as $value) {
      $condition = $this->materialCondition($value);
      if ($condition !== '') {
        $material_parts[] = $condition;
      }
    }
    if (count($material_parts) === 1) {
      $parts[] = $material_parts[0];
    }
    elseif (count($material_parts) > 1) {
      $parts[] = '(' . implode(' OR ', $material_parts) . ')';
    }

    $genre_parts = [];
    foreach ($genres as $genre) {
      $genre = trim($genre);
      if ($genre === '') {
        continue;
      }
      $genre_parts[] = "phrase.genreandform='" . str_replace("'", "''", $genre) . "'";
    }
    if (count($genre_parts) === 1) {
      $parts[] = $genre_parts[0];
    }
    elseif (count($genre_parts) > 1) {
      $parts[] = '(' . implode(' OR ', $genre_parts) . ')';
    }

    if ($parts === []) {
      return '';
    }

    $query = implode(' AND ', $parts);
    $query .= " AND term.childrenoradults = 'til voksne' AND dk5='sk'";

    return $query;
  }

  private function isMaterialValue(string $value): bool {
    $lower = mb_strtolower(trim($value));
    return in_array($lower, [
      'bøger', 'ebøger', 'lydbøger', 'bog', 'e-bog', 'ebog', 'lydbog',
      'bøger, stor skrift', 'tegneserier', 'romaner', 'noveller', 'digte',
    ], TRUE);
  }

  private function materialCondition(string $raw): string {
    $lower = mb_strtolower(trim($raw));
    return match ($lower) {
      'bøger', 'bog' => "phrase.generalmaterialtype='bøger'",
      'ebøger', 'e-bog', 'ebog' => "phrase.generalmaterialtype='e-bøger'",
      'lydbøger', 'lydbog' => "phrase.generalmaterialtype='lydbøger'",
      'bøger, stor skrift' => "term.specificmaterialtype='bog stor skrift'",
      'tegneserier' => "term.specificmaterialtype='tegneserie'",
      'romaner' => "phrase.genreandform='romaner'",
      'noveller' => "phrase.genreandform='noveller'",
      'digte' => "phrase.genreandform='digte'",
      default => '',
    };
  }

  private function conditionForValue(string $raw): string {
    $value = trim($raw);
    if ($value === '') {
      return '';
    }

    if ($this->isMaterialValue($value)) {
      return $this->materialCondition($value);
    }

    $safe = str_replace("'", "''", $value);
    return "(phrase.mood='" . $safe . "' OR phrase.narrativetechnique='" . $safe . "' OR phrase.setting='" . $safe . "')";
  }

}