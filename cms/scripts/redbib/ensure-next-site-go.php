<?php

/**
 * @file
 * Stub next_site "go" for dpl_update 10053 and 10058 on sites without GO.
 */

use Drupal\next\Entity\NextSite;

$installer = \Drupal::service('module_installer');
$module_handler = \Drupal::moduleHandler();

if (!$module_handler->moduleExists('next')) {
  $installer->install(['next']);
  print "next module installed\n";
}

$storage = \Drupal::entityTypeManager()->getStorage('next_site');
$existing = $storage->load('go');
if ($existing instanceof NextSite) {
  print "next_site go: already exists\n";
  return;
}

$revalidate_secret = getenv('DRUPAL_REVALIDATE_SECRET');
if (!$revalidate_secret) {
  throw new \RuntimeException('DRUPAL_REVALIDATE_SECRET is not set');
}

$site = $storage->create([
  'id' => 'go',
  'label' => 'GO (local stub)',
  'base_url' => 'http://127.0.0.1:3000',
  'preview_url' => 'http://127.0.0.1:3000',
  'preview_secret' => 'local-stub',
  'revalidate_url' => 'http://127.0.0.1:3000/api/revalidate',
  'revalidate_secret' => $revalidate_secret,
]);
$site->save();
print "next_site go: created\n";
