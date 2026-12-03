<?php

/**
 * @file
 * Add locale_file.hash before module installs trigger locale checks (locale 11401).
 */

$schema = \Drupal::database()->schema();

if ($schema->tableExists('locale_file') && !$schema->fieldExists('locale_file', 'hash')) {
  $schema->addField('locale_file', 'hash', [
    'type' => 'varchar_ascii',
    'length' => 32,
    'not null' => TRUE,
    'default' => '',
    'description' => 'The hash of the imported file.',
  ]);
  print "locale_file.hash column added\n";
}
else {
  print "locale_file.hash already present\n";
}
