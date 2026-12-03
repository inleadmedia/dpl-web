<?php

/**
 * @file
 * Skip dpl_update 10074 on Redbridge when EN eventinstances remain.
 *
 * The hook rewrites langcode to da and fails on this dump (field inheritance /
 * existing DA translation). Redbridge is already Danish; skipping preserves data.
 */

$entity_type_manager = \Drupal::entityTypeManager();
$kv = \Drupal::keyValue('system.schema');
$current = (int) ($kv->get('dpl_update') ?? 0);

if ($current >= 10074) {
  print "dpl_update already at $current\n";
  return;
}

$en_total = 0;
foreach (['eventseries', 'eventinstance'] as $entity_type_id) {
  if (!$entity_type_manager->hasDefinition($entity_type_id)) {
    continue;
  }
  $en_total += (int) $entity_type_manager->getStorage($entity_type_id)
    ->getQuery()
    ->accessCheck(FALSE)
    ->condition('langcode', 'en')
    ->count()
    ->execute();
}

if ($en_total === 0) {
  print "No EN events; leaving update 10074 to updb\n";
  return;
}

$kv->set('dpl_update', 10074);
print "Marked dpl_update at 10074 ($en_total EN event entities skipped)\n";
