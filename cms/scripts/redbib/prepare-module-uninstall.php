<?php

/**
 * @file
 * Clear what blocks uninstalling next, bnf_client, webform and dpl_event.
 */

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\paragraphs\Entity\ParagraphsType;

$entity_type_manager = \Drupal::entityTypeManager();

if (\Drupal::moduleHandler()->moduleExists('next')) {
  \Drupal::configFactory()->getEditable('next.settings')
    ->set('preview_url_generator', '')
    ->save();
  print "Cleared next preview_url_generator\n";
}

if ($entity_type_manager->hasDefinition('bnf_subscription')) {
  $storage = $entity_type_manager->getStorage('bnf_subscription');
  $ids = $storage->getQuery()->accessCheck(FALSE)->execute();
  $storage->delete($storage->loadMultiple($ids));
  print 'Deleted ' . count($ids) . " bnf_subscription\n";
}

$paragraph_storage = $entity_type_manager->getStorage('paragraph');
$ids = $paragraph_storage->getQuery()->accessCheck(FALSE)->condition('type', 'webform')->execute();
$paragraph_storage->delete($paragraph_storage->loadMultiple($ids));

FieldStorageConfig::loadByName('paragraph', 'field_webform')?->delete();
ParagraphsType::load('webform')?->delete();
print "Removed webform paragraph type and field_webform\n";

// Search API cannot recalculate the events index once the event field
// definitions are gone, so drop it and its event-only facets/views first.
$event_config = [
  'facet' => ['branch', 'event_categories'],
  'view' => ['events', 'filtered_event_list'],
  'search_api_index' => ['events'],
];
foreach ($event_config as $entity_type_id => $ids) {
  if (!$entity_type_manager->hasDefinition($entity_type_id)) {
    continue;
  }
  $storage = $entity_type_manager->getStorage($entity_type_id);
  $storage->delete($storage->loadMultiple($ids));
}
print "Removed events search index, facets and views\n";

$index = $entity_type_manager->getStorage('search_api_index')->load('content_events');
if ($index) {
  foreach ($index->getFields() as $field) {
    $configuration = $field->getConfiguration();
    if (empty($configuration['fields'])) {
      continue;
    }
    $configuration['fields'] = array_values(array_filter(
      $configuration['fields'],
      static fn (string $property_path): bool => !str_starts_with($property_path, 'entity:eventseries/'),
    ));
    $field->setConfiguration($configuration);
  }
  $index->save();
  print "Removed eventseries sources from content_events aggregated fields\n";
}
