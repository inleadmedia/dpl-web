<?php

/**
 * @file
 * Ensure the router.alias column exists (Drupal core 11.2+ / system_update_11201).
 *
 * Older staging dumps lack this column; enabling modules before `drush updb`
 * (e.g. varnish_purger in drupal:upgrade) rebuilds routes and fails otherwise.
 */

$schema = \Drupal::database()->schema();

if ($schema->tableExists('router') && !$schema->fieldExists('router', 'alias')) {
  $spec = [
    'description' => 'The alias of the route, if applicable.',
    'type' => 'varchar_ascii',
    'length' => 255,
  ];
  $schema->addField('router', 'alias', $spec);
  $schema->addIndex('router', 'alias', ['alias'], [
    'fields' => [
      'alias' => $spec,
    ],
  ]);
  print "router.alias column added\n";
}
else {
  print "router.alias already present\n";
}
