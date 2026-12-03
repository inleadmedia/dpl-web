<?php

/**
 * @file
 * Repair a half-applied simple_oauth_update_8605 (scopes_scope_id mismatch).
 *
 * Fresh dumps with scopes_target_id are left to the normal update hook.
 */

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

$database = \Drupal::database();
$schema = $database->schema();
$kv = \Drupal::keyValue('system.schema');
$current = (int) ($kv->get('simple_oauth') ?? 0);

if ($current >= 8605) {
  print "simple_oauth already at $current\n";
  return;
}

if (!$schema->tableExists('oauth2_token__scopes')) {
  print "oauth2_token__scopes missing; skipping oauth repair\n";
  return;
}

$has_scope_id = $schema->fieldExists('oauth2_token__scopes', 'scopes_scope_id');
$has_target_id = $schema->fieldExists('oauth2_token__scopes', 'scopes_target_id');

if (!$has_scope_id && $has_target_id) {
  print "simple_oauth 8605 not half-applied; will run via updb\n";
  return;
}

if ($has_scope_id && !$has_target_id) {
  $spec = [
    'description' => 'The ID of the target entity.',
    'type' => 'varchar',
    'length' => 255,
    'not null' => FALSE,
  ];
  $schema->changeField('oauth2_token__scopes', 'scopes_scope_id', 'scopes_target_id', $spec);
  print "Renamed scopes_scope_id -> scopes_target_id\n";
}

$entity_definition_update_manager = \Drupal::entityDefinitionUpdateManager();
$field_definition = $entity_definition_update_manager->getFieldStorageDefinition('scopes', 'oauth2_token');

if (!$field_definition) {
  print "No scopes field storage; skipping\n";
  return;
}

if ($field_definition->getType() === 'oauth2_scope_reference') {
  if ($current < 8605) {
    $kv->set('simple_oauth', 8605);
    print "simple_oauth marked 8605 (field already migrated)\n";
  }
  return;
}

$entity_definition_update_manager->uninstallFieldStorageDefinition($field_definition);

$field_definition = BaseFieldDefinition::create('oauth2_scope_reference')
  ->setLabel(t('Scopes'))
  ->setDescription(t('The scopes for this Access Token.'))
  ->setRevisionable(TRUE)
  ->setCardinality(FieldStorageDefinitionInterface::CARDINALITY_UNLIMITED)
  ->setTranslatable(FALSE);
$entity_definition_update_manager->installFieldStorageDefinition(
  'scopes',
  'oauth2_token',
  'simple_oauth',
  $field_definition
);

$collector = \Drupal::service('simple_oauth.expired_collector');
do {
  $expired_tokens = $collector->collect(300);
  if (!empty($expired_tokens)) {
    $collector->deleteMultipleTokens($expired_tokens);
  }
} while (!empty($expired_tokens));

if ($current < 8605) {
  $kv->set('simple_oauth', 8605);
}

print "simple_oauth migrated to 8605 (repaired)\n";
