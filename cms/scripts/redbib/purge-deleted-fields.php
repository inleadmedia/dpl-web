<?php

/**
 * @file
 * Purge fields deleted by uninstalling the unused modules.
 *
 * Uninstalling bnf deletes the node bnf_state base field, whose stored
 * definition contains a BnfStateEnum value. bnf is no longer autoloaded at
 * that point, so load the enum from the codebase or the definitions cannot be
 * unserialized and the purge (and status report) breaks.
 */

$bnf_enum = DRUPAL_ROOT . '/modules/custom/bnf/src/BnfStateEnum.php';
if (!enum_exists('Drupal\bnf\BnfStateEnum', FALSE) && is_readable($bnf_enum)) {
  require_once $bnf_enum;
}

$state = \Drupal::state();
$state->resetCache();
for ($i = 0; $i < 100 && ($state->get('field.field.deleted') || $state->get('field.storage.deleted')); $i++) {
  field_purge_batch(1000);
  $state->resetCache();
}

$pending = count($state->get('field.storage.deleted') ?: []);
print "Purged deleted fields ({$pending} storages still pending)\n";
