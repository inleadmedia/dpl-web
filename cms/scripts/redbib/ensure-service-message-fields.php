<?php

/**
 * @file
 * Install dpl_service_message fields from sync when absent on old library dumps.
 *
 * These configs stay on the config_ignore import list so cim does not overwrite
 * library data, but the runtime code queries field_svcmsg_placement on every
 * page load.
 */

use Drupal\Core\Config\FileStorage;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;

if (FieldStorageConfig::load('node.field_svcmsg_placement') instanceof FieldStorageConfig) {
  print "Service message fields already present\n";
  return;
}

$sync = new FileStorage(DRUPAL_ROOT . '/../config/sync');

if (!\Drupal::moduleHandler()->moduleExists('dpl_service_message')) {
  \Drupal::service('module_installer')->install(['dpl_service_message']);
  print "Enabled dpl_service_message\n";
}

if (!NodeType::load('service_message')) {
  if (!$sync->exists('node.type.service_message')) {
    throw new \RuntimeException('Missing sync config node.type.service_message');
  }
  NodeType::create($sync->read('node.type.service_message'))->save();
  print "Created node type service_message\n";
}

$normalize_list_string = static function (array $data): array {
  if (($data['type'] ?? '') !== 'list_string') {
    return $data;
  }
  $allowed = $data['settings']['allowed_values'] ?? [];
  if ($allowed === [] || !isset($allowed[0]['value'])) {
    return $data;
  }
  $data['settings']['allowed_values'] = [];
  foreach ($allowed as $item) {
    $data['settings']['allowed_values'][$item['value']] = $item['label'];
  }
  return $data;
};

$count = 0;

foreach ($sync->listAll('field.storage.node.field_svcmsg') as $config_name) {
  if (!$sync->exists($config_name)) {
    continue;
  }
  $id = substr($config_name, strlen('field.storage.'));
  if (FieldStorageConfig::load($id)) {
    continue;
  }
  $data = $normalize_list_string($sync->read($config_name));
  FieldStorageConfig::create($data)->save();
  $count++;
}

foreach ($sync->listAll('field.field.node.service_message.field_svcmsg') as $config_name) {
  if (!$sync->exists($config_name)) {
    continue;
  }
  $id = substr($config_name, strlen('field.field.'));
  if (FieldConfig::load($id)) {
    continue;
  }
  FieldConfig::create($sync->read($config_name))->save();
  $count++;
}

print "Installed $count service message field config(s)\n";
