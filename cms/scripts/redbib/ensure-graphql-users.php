<?php

/**
 * @file
 * Create bnf_graphql and go_graphql users if missing (dpl_update_update_10052).
 */

use Drupal\user\Entity\User;

$names = [
  'bnf_graphql' => 'BNF_GRAPHQL_CONSUMER_USER_PASSWORD',
  'go_graphql' => 'NEXT_PUBLIC_GO_GRAPHQL_CONSUMER_USER_PASSWORD',
];

$storage = \Drupal::entityTypeManager()->getStorage('user');

foreach ($names as $name => $env_key) {
  $existing = $storage->loadByProperties(['name' => $name]);
  if (!empty($existing)) {
    print "$name: already exists\n";
    continue;
  }
  $pass = getenv($env_key);
  if (!$pass) {
    throw new \RuntimeException("Missing password env for $name ($env_key)");
  }
  $user = User::create([
    'name' => $name,
    'pass' => $pass,
    'status' => 1,
    'mail' => "$name@localhost.invalid",
  ]);
  $user->save();
  print "$name: created\n";
}
