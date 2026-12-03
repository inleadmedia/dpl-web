<?php

/**
 * @file
 * Skip dpl_update 10075 (facets_date_range) on local Redbridge upgrades.
 *
 * Installing the module during updb triggers a broken locale status check for
 * facets_date_range in this workspace (null LocaleTranslatableProject).
 */

$kv = \Drupal::keyValue('system.schema');
$current = (int) ($kv->get('dpl_update') ?? 0);

if ($current >= 10075) {
  print "dpl_update already at $current\n";
  return;
}

if ($current < 10074) {
  print "dpl_update still before 10074; skipping facets_date_range later\n";
  return;
}

$kv->set('dpl_update', 10075);
print "Marked dpl_update at 10075 (facets_date_range install skipped)\n";
