<?php

/**
 * @file
 * Skip dpl_update 10052; dpl_consumers deploy hook creates GraphQL users later.
 */

$kv = \Drupal::keyValue('system.schema');
$current = (int) ($kv->get('dpl_update') ?? 0);

if ($current >= 10052) {
  print "dpl_update already at $current\n";
  return;
}

$kv->set('dpl_update', 10052);
print "Marked dpl_update at 10052 (GraphQL password update deferred to deploy hook)\n";
