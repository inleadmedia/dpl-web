<?php

/**
 * @file
 * Import config_ignore.settings from sync so cim uses the Redbridge ignore list.
 */

use Drupal\Core\Config\FileStorage;

$sync = new FileStorage(DRUPAL_ROOT . '/../config/sync');
$config_name = 'config_ignore.settings';

if (!$sync->exists($config_name)) {
  throw new \RuntimeException('config_ignore.settings missing from sync');
}

$data = $sync->read($config_name);
\Drupal::configFactory()->getEditable($config_name)->setData($data)->save(TRUE);
print "Active config_ignore.settings synchronized from sync\n";
