<?php

/**
 * @file
 * Skip dpl_update 10064 when the removed address_dawa module is not on disk.
 */

$extension_list = \Drupal::service('extension.list.module');
if ($extension_list->exists('address_dawa')) {
  print "address_dawa present; leaving update 10064 to updb\n";
  return;
}

$kv = \Drupal::keyValue('system.schema');
$current = (int) ($kv->get('dpl_update') ?? 0);

if ($current < 10064) {
  $kv->set('dpl_update', 10064);
  print "Marked dpl_update schema at 10064 (address_dawa install skipped)\n";
}
else {
  print "dpl_update already at $current\n";
}
