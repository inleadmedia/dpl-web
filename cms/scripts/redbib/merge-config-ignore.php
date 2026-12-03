<?php

/**
 * @file
 * One-off helper: merge Redbridge config_ignore import entries into sync YAML.
 *
 * Used during development; run from host: ddev drush php:script …/merge-config-ignore.php.
 */

use Symfony\Component\Yaml\Yaml;

$sync_path = DRUPAL_ROOT . '/../config/sync/config_ignore.settings.yml';
$candidates_path = '/tmp/redbib-ignore-candidates.txt';

if (!is_readable($sync_path)) {
  throw new \RuntimeException('Missing config_ignore.settings.yml');
}

$data = Yaml::parseFile($sync_path);
$import_list = $data['ignored_config_entities']['import'] ?? [];

$candidates = [];
if (is_readable($candidates_path)) {
  $candidates = file($candidates_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
}

$extras = array_merge($candidates, [
  'evac.settings',
  'purge_processor_lateruntime.settings',
  'purge_queuer_coretags.settings',
  'admin_toolbar.settings',
  'content_lock.settings',
  'cookieinformation.settings',
  'config_ignore.settings',
  'config_ignore_auto.settings',
  'core.entity_form_display.eventinstance.*',
  'core.entity_view_display.eventinstance.*',
  'core.entity_form_display.eventseries.*',
  'core.entity_view_display.eventseries.*',
  'core.entity_form_display.node.*',
  'core.entity_view_display.node.*',
  'core.entity_form_display.paragraph.*',
  'core.entity_view_display.paragraph.*',
  'field.field.node.*',
  'field.field.paragraph.*',
  'field.field.eventinstance.*',
  'field.field.eventseries.*',
  'field.storage.node.*',
  'field.storage.paragraph.*',
  'facets.facet.*',
  'field_inheritance.field_inheritance.*',
  'block.block.novel_*',
  'views.view.service_messages',
  'field.storage.node.field_svcmsg_*',
  'field.field.node.service_message.field_svcmsg_*',
  'core.entity_form_display.node.service_message.*',
  'core.entity_view_display.node.service_message.*',
  'core.base_field_override.node.service_message.*',
  'simple_oauth.oauth2_scope.go_graphql_client',
  'simple_oauth.oauth2_scope.bnf_graphql_client',
  'varnish_purger.settings.*',
  'purge.plugins',
  'dpl_biblio.settings',
  'dpl_fbi.settings',
  'admin_user_language.settings',
  'administerusersbyrole.settings',
  'node.type.e_resource',
  'field.field.node.e_resource.*',
  'field.storage.node.field_e_resource*',
  'taxonomy.vocabulary.e_resource*',
  'core.entity_form_display.taxonomy_term.e_resource*',
  'core.entity_view_display.taxonomy_term.e_resource*',
  'core.base_field_override.node.e_resource.*',
  'user.role.go_graphql_client',
  'user.role.graphql_consumer',
  'system.action.user_add_role_action.go_graphql_client',
  'system.action.user_remove_role_action.go_graphql_client',
  'system.action.user_add_role_action.graphql_consumer',
  'system.action.user_remove_role_action.graphql_consumer',
  'core.date_format.date_full_month',
]);

$data['ignored_config_entities']['import'] = array_values(array_unique(array_merge($import_list, $extras)));
file_put_contents($sync_path, Yaml::dump($data, 4, 2));

print count($data['ignored_config_entities']['import']) . " import entries written\n";
