<?php

/**
 * Add missing dpl_fbi_cql_search columns and sync field storage (Redbib stg).
 *
 * Usage:
 *   drush php:script scripts/redbib/fix-field-cql-search-schema.php
 */

$database = \Drupal::database();
$tables = [
  'paragraph__field_cql_search',
  'paragraph_revision__field_cql_search',
];
$columns = [
  'field_cql_search_branch' => ['type' => 'text', 'size' => 'normal', 'not null' => FALSE],
  'field_cql_search_department' => ['type' => 'text', 'size' => 'normal', 'not null' => FALSE],
  'field_cql_search_location' => ['type' => 'text', 'size' => 'normal', 'not null' => FALSE],
  'field_cql_search_sublocation' => ['type' => 'text', 'size' => 'normal', 'not null' => FALSE],
  'field_cql_search_sort' => ['type' => 'varchar', 'length' => 128, 'not null' => FALSE],
  'field_cql_search_onshelf' => ['type' => 'int', 'size' => 'tiny', 'not null' => FALSE],
  'field_cql_search_first_accession_date_value' => ['type' => 'varchar', 'length' => 20, 'not null' => FALSE],
  'field_cql_search_first_accession_date_operator' => ['type' => 'varchar', 'length' => 1, 'not null' => FALSE],
];

foreach ($tables as $table) {
  if (!$database->schema()->tableExists($table)) {
    echo "Skip missing table {$table}\n";
    continue;
  }
  foreach ($columns as $name => $spec) {
    if (!$database->schema()->fieldExists($table, $name)) {
      $database->schema()->addField($table, $name, $spec);
      echo "Added {$table}.{$name}\n";
    }
  }
}

$definitions = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('paragraph');
if (!isset($definitions['field_cql_search'])) {
  echo "paragraph.field_cql_search not in active storage definitions — check dpl_fbi is enabled.\n";
  return;
}

\Drupal::entityDefinitionUpdateManager()->updateFieldStorageDefinition($definitions['field_cql_search']);
echo "Updated paragraph.field_cql_search storage definition\n";

$summary = \Drupal::entityDefinitionUpdateManager()->getChangeSummary();
if ($summary) {
  echo "Remaining entity definition changes:\n";
  print_r($summary);
}
else {
  echo "Entity/field definitions are up to date.\n";
}