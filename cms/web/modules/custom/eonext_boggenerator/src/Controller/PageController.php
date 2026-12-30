<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\eonext_boggenerator\BoggeneratorViewBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Standalone boggenerator page (Herning-style layout).
 */
final class PageController extends ControllerBase {

  public function __construct(
    private readonly BoggeneratorViewBuilder $viewBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(BoggeneratorViewBuilder::class),
    );
  }

  /**
   * Full page with article header and facet accordions only.
   *
   * @param string|null $variant
   *   Optional UI variant (v2, v3, v4, v5) from route defaults.
   */
  public function page(?string $variant = NULL): array {
    $build = $this->viewBuilder->build($variant);
    $attached = $build['#attached'] ?? [];
    unset($build['#attached']);
    $build['#cache'] = ['max-age' => 0];

    if ($this->viewBuilder->usesPrototypeLayout($variant)) {
      return [
        '#type' => 'container',
        '#attributes' => ['class' => ['eonext-boggenerator-root']],
        'content' => $build,
        '#attached' => $attached,
        '#cache' => ['max-age' => 0],
      ];
    }

    return [
      '#theme' => 'eonext_boggenerator_page',
      '#subtitle' => $this->t('Få hjælp til at sammensætte en bog, der passer præcist til dine ønsker.'),
      '#generator' => $build,
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

}