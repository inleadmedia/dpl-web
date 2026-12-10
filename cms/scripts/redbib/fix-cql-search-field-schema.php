<?php

/**
 * @file
 * Add the missing filter columns to paragraph field_cql_search tables.
 *
 * The CQL search field type gained filter columns (branch, location, ...)
 * without an update hook. Redbridge's tables only have the value column, so
 * the status report flags a mismatched field definition. Field storage
 * updates are refused when data exists, so add the columns directly and
 * record the resulting schema as installed.
 */

use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

$entity_type_manager = \Drupal::entityTypeManager();
$definition = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions('paragraph')['field_cql_search'] ?? NULL;
if (!$definition) {
  print "field_cql_search not present\n";
  return;
}

$storage = $entity_type_manager->getStorage('paragraph');
$storage_schema = new SqlContentEntityStorageSchema(
  $entity_type_manager,
  $entity_type_manager->getDefinition('paragraph'),
  $storage,
  \Drupal::database(),
  \Drupal::service('entity_field.manager'),
);
$get_schema = new \ReflectionMethod($storage_schema, 'getSchemaFromStorageDefinition');
$schema = $get_schema->invoke($storage_schema, $definition);

$db_schema = \Drupal::database()->schema();
foreach ($schema as $table => $table_schema) {
  foreach ($table_schema['fields'] as $column => $spec) {
    if (!$db_schema->fieldExists($table, $column)) {
      $db_schema->addField($table, $column, $spec);
      print "Added {$table}.{$column}\n";
    }
  }
}

\Drupal::keyValue('entity.storage_schema.sql')->set('paragraph.field_schema_data.field_cql_search', $schema);
\Drupal::service('entity.last_installed_schema.repository')->setLastInstalledFieldStorageDefinition($definition);
print "field_cql_search schema is up to date\n";
