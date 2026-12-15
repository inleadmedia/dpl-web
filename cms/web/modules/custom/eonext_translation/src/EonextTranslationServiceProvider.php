<?php

declare(strict_types=1);

namespace Drupal\eonext_translation;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;

/**
 * Adjusts services when optional dependencies are absent.
 */
class EonextTranslationServiceProvider implements ServiceModifierInterface {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    $subscriber_id = 'eonext_translation.go_redirect_cleaner_subscriber';
    if (!$container->hasDefinition('dpl_go.go_site') && $container->hasDefinition($subscriber_id)) {
      $container->removeDefinition($subscriber_id);
    }
  }

}