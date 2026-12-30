<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Interactive FBI discovery filters for a work page.
 */
#[Block(
  id: 'eonext_work_discover',
  admin_label: new TranslatableMarkup('Hvis du kunne lide dette'),
  category: new TranslatableMarkup('EO next'),
)]
final class WorkDiscoverBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $wid = (string) (\Drupal::routeMatch()->getParameter('wid') ?? '');

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['eonext-work-discover'],
        'data-eonext-work-discover' => 'true',
        'data-wid' => $wid,
        'hidden' => 'hidden',
      ],
      'header' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['eonext-work-discover__header']],
        'title' => [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#attributes' => ['class' => ['eonext-work-discover__title']],
          '#value' => $this->t('Hvis du kunne lide dette'),
        ],
        'filters' => [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#attributes' => [
            'class' => ['eonext-work-discover__filters'],
            'role' => 'tablist',
            'aria-label' => $this->t('Udforsk materialet'),
            'data-eonext-work-filters' => 'true',
          ],
        ],
      ],
      'places' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['eonext-work-discover__places'],
          'data-eonext-work-places' => 'true',
          'hidden' => 'hidden',
        ],
      ],
      'note' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => [
          'class' => ['eonext-work-discover__note'],
          'data-eonext-work-note' => 'true',
          'hidden' => 'hidden',
        ],
      ],
      'status' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => [
          'class' => ['eonext-work-discover__status'],
          'data-eonext-work-status' => 'true',
          'role' => 'status',
        ],
        '#value' => $this->t('Henter forslag …'),
      ],
      'grid' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => ['material-grid'],
        ],
        'items' => [
          '#type' => 'html_tag',
          '#tag' => 'ul',
          '#attributes' => [
            'class' => ['material-grid__items'],
            'data-eonext-work-grid' => 'true',
          ],
        ],
      ],
      '#attached' => [
        'library' => ['eonext_boggenerator/work_discover'],
        'drupalSettings' => [
          'eonextWorkDiscover' => [
            'wid' => $wid,
            'exploreUrl' => Url::fromRoute('eonext_boggenerator.explore')->toString(),
            'browseUrl' => Url::fromRoute('eonext_boggenerator.browse')->toString(),
          ],
        ],
      ],
      '#cache' => [
        'contexts' => ['url.path', 'languages:language_interface'],
        'max-age' => 0,
      ],
    ];
  }

}
