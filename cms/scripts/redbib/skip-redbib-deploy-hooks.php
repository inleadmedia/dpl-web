<?php

/**
 * @file
 * Mark deploy hooks as already run when they need config this library kept local.
 */

$skip = [
  'dpl_paragraphs_deploy_migrate_material_amount',
  'dpl_event_deploy_migrate_gsearch_eventseries',
  'dpl_go_deploy_0001_create_next_go_site_configuration',
];

$kv = \Drupal::keyValue('deploy_hook');
$existing = $kv->get('existing_updates');
if (!is_array($existing)) {
  $existing = [];
}

$added = array_diff($skip, $existing);
if ($added === []) {
  print "Deploy hook skips already recorded\n";
  return;
}

$kv->set('existing_updates', array_values(array_merge($existing, $skip)));
print 'Marked deploy hooks complete: ' . implode(', ', $skip) . "\n";
