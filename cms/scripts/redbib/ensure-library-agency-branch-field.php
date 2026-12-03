<?php

/**
 * @file
 * Install branch ISIL field when missing (required by opening hours REST API).
 */

use Drupal\Core\Config\FileStorage;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;

if (FieldStorageConfig::load('node.field_agency_branch_id')) {
  print "field_agency_branch_id already present\n";
  return;
}

$sync = new FileStorage(DRUPAL_ROOT . '/../config/sync');
$config_names = [
  'field.storage.node.field_agency_branch_id',
  'field.field.node.branch.field_agency_branch_id',
];

foreach ($config_names as $config_name) {
  if (!$sync->exists($config_name)) {
    continue;
  }
  $data = $sync->read($config_name);
  if (str_starts_with($config_name, 'field.storage.')) {
    FieldStorageConfig::create($data)->save();
  }
  else {
    FieldConfig::create($data)->save();
  }
}

print "Installed field_agency_branch_id for branch nodes\n";
