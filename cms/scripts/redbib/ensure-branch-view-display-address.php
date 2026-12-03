<?php

/**
 * @file
 * Ensure branch default view display exposes field_address_gsearch (novel hero).
 */

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Entity\Entity\EntityViewDisplay;

$display = EntityViewDisplay::load('node.branch.default');
if (!$display) {
  throw new \RuntimeException('Missing entity view display node.branch.default');
}

$sync = new FileStorage(DRUPAL_ROOT . '/../config/sync');
$config_name = 'core.entity_view_display.node.branch.default';
if (!$sync->exists($config_name)) {
  throw new \RuntimeException("Missing sync config: {$config_name}");
}

$data = $sync->read($config_name);
$component = $data['content']['field_address_gsearch'] ?? NULL;
if (!$component) {
  throw new \RuntimeException('Sync display has no field_address_gsearch component');
}

$display->setComponent('field_address_gsearch', $component);
$display->save();

print "Updated node.branch.default to render field_address_gsearch\n";