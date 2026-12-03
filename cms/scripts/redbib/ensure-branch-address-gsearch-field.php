<?php

/**
 * @file
 * Install field_address_gsearch on branches when missing (novel hero uses it).
 */

use Drupal\Core\Config\FileStorage;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;

if (!\Drupal::moduleHandler()->moduleExists('dk_address')) {
  \Drupal::service('module_installer')->install(['dk_address']);
  print "Enabled dk_address\n";
}

if (!FieldStorageConfig::load('node.field_address_gsearch')) {
  $sync = new FileStorage(DRUPAL_ROOT . '/../config/sync');
  $config_names = [
    'field.storage.node.field_address_gsearch',
    'field.field.node.branch.field_address_gsearch',
  ];

  foreach ($config_names as $config_name) {
    if (!$sync->exists($config_name)) {
      throw new \RuntimeException("Missing sync config: {$config_name}");
    }
    $data = $sync->read($config_name);
    if (str_starts_with($config_name, 'field.storage.')) {
      FieldStorageConfig::create($data)->save();
    }
    else {
      FieldConfig::create($data)->save();
    }
  }

  print "Installed field_address_gsearch for branch nodes\n";
}
else {
  print "field_address_gsearch already present\n";
}