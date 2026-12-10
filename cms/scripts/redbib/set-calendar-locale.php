<?php

/**
 * @file
 * Set the English calendar/date locale used by the opening hours apps.
 *
 * Redbridge used `drupal_translation_oh_locale`, which current code ignores;
 * without `custom_locale_config_en` the React apps fall back to Danish.
 */

$config = \Drupal::configFactory()->getEditable('eonext_translation.settings');
$config->set('custom_locale_config_en', file_get_contents(__DIR__ . '/calendar-locale-en.js'));
$config->clear('drupal_translation_oh_locale');
$config->save();

print "Set eonext_translation custom_locale_config_en\n";
