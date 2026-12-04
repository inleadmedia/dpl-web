<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eonext_boggenerator\BoggeneratorViewBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the boggenerator facet UI.
 */
#[Block(
  id: 'eonext_boggenerator',
  admin_label: new TranslatableMarkup('Boggenerator'),
  category: new TranslatableMarkup('EO next'),
)]
final class BoggeneratorBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly BoggeneratorViewBuilder $viewBuilder,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(BoggeneratorViewBuilder::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return $this->viewBuilder->build();
  }

}