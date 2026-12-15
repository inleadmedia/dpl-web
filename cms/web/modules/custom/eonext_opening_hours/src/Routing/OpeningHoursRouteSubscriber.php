<?php

declare(strict_types=1);

namespace Drupal\eonext_opening_hours\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Adjusts opening hours REST routes for public read + React library Bearer.
 */
final class OpeningHoursRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $routes): void {
    $patterns = [
      'rest.dpl_opening_hours_list',
      'rest.dpl_opening_hours_legacy_list',
    ];
    foreach ($routes as $name => $route) {
      foreach ($patterns as $prefix) {
        if (str_starts_with($name, $prefix)) {
          $route->setOption('_oauth_skip_auth', TRUE);
        }
      }
    }
  }

}