<?php

/**
 * @file
 * Delete event and e-material content Redbridge does not use.
 *
 * Must run before uninstalling recurring_events / eonext_eresource, which
 * refuse to uninstall while their entities exist. Deleting the entities also
 * removes their /events/* and /e-material/* path aliases.
 */

$entity_type_manager = \Drupal::entityTypeManager();

$delete_all = function (string $entity_type_id, array $properties = []) use ($entity_type_manager): void {
  if (!$entity_type_manager->hasDefinition($entity_type_id)) {
    return;
  }
  $storage = $entity_type_manager->getStorage($entity_type_id);
  $query = $storage->getQuery()->accessCheck(FALSE);
  foreach ($properties as $field => $value) {
    $query->condition($field, $value, is_array($value) ? 'IN' : '=');
  }
  $ids = $query->execute();
  foreach (array_chunk($ids, 50) as $chunk) {
    $storage->delete($storage->loadMultiple($chunk));
  }
  print 'Deleted ' . count($ids) . " {$entity_type_id}\n";
};

$delete_all('eventinstance');
$delete_all('eventseries');
$delete_all('node', ['type' => 'e_resource']);
$delete_all('taxonomy_term', ['vid' => ['e_resource_category', 'e_resource_availability']]);

$alias_storage = $entity_type_manager->getStorage('path_alias');
$ids = $alias_storage->getQuery()
  ->accessCheck(FALSE)
  ->condition($alias_storage->getQuery()->orConditionGroup()
    ->condition('path', '/events', 'STARTS_WITH')
    ->condition('alias', '/events', 'STARTS_WITH')
    ->condition('alias', '/e-material', 'STARTS_WITH'))
  ->execute();
$alias_storage->delete($alias_storage->loadMultiple($ids));
print 'Deleted ' . count($ids) . " leftover event/e-material aliases\n";
