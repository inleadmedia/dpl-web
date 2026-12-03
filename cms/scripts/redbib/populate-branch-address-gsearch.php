<?php

/**
 * @file
 * Sync field_address into field_address_gsearch for branch hero (dk_address).
 */

use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;

/**
 * Build multiline freetext for dk_address (hero uses value when address is empty).
 */
function redbib_branch_address_gsearch_value(array $address): string {
  $country_code = $address['country_code'] ?? '';
  $country_name = '';
  if ($country_code !== '') {
    $list = \Drupal::service('address.country_repository')->getList();
    $country_name = $list[$country_code] ?? $country_code;
  }

  $lines = array_filter([
    $address['address_line1'] ?? '',
    $address['address_line3'] ?? '',
    $address['locality'] ?? '',
    $address['postal_code'] ?? '',
    $country_name,
  ], static fn(string $line): bool => trim($line) !== '');

  return implode("\n", $lines);
}

$storage = \Drupal::entityTypeManager()->getStorage('node');
$nids = $storage->getQuery()
  ->accessCheck(FALSE)
  ->condition('type', 'branch')
  ->execute();

$updated = 0;
foreach (Node::loadMultiple($nids) as $node) {
  if (!$node instanceof NodeInterface) {
    continue;
  }
  if (!$node->hasField('field_address_gsearch') || !$node->hasField('field_address')) {
    continue;
  }
  if ($node->get('field_address')->isEmpty()) {
    continue;
  }

  $address = $node->get('field_address')->first()->getValue();
  $value = redbib_branch_address_gsearch_value($address);
  if ($value === '') {
    continue;
  }

  $current = $node->get('field_address_gsearch')->isEmpty()
    ? []
    : $node->get('field_address_gsearch')->first()->getValue();
  if (($current['value'] ?? '') === $value) {
    continue;
  }

  $node->set('field_address_gsearch', [
    'user_input' => $value,
    'value' => $value,
    'address' => '',
    'postal_code' => '',
    'postal_name' => '',
  ]);
  $node->save();
  $updated++;
}

print "Synced field_address_gsearch on {$updated} branch(es)\n";