<?php

declare(strict_types=1);

namespace Drupal\dpl_library_agency\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\dpl_library_agency\BranchSettings;
use Drupal\dpl_react_apps\Controller\DplReactAppsController;

/**
 * Html and React apps hooks for dpl_library_agency module.
 *
 * Exposes the general settings to the React apps as data attributes on <body>.
 * These were lost in the 2026.50.2 upstream merge (2d7cf388b2).
 */
class HtmlHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected BranchSettings $branchSettings,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * Expose the general settings as data attributes on the body element.
   *
   * @param array<mixed> $variables
   *   The variables for the html template.
   */
  #[Hook('preprocess_html')]
  public function addSettingsAttributes(array &$variables): void {
    $config = $this->configFactory->get('dpl_library_agency.general_settings');

    if ($config->get('use_lms_user_api')) {
      $variables['attributes']['data-lms-user-api-enabled'] = 'true';
    }

    if ($config->get('show_search_branch_selection')) {
      $variables['attributes']['data-show-search-branch-selection'] = 'true';
      $variables['attributes']['data-blacklisted-search-branches-config'] = DplReactAppsController::buildBranchesListProp(
        $this->branchSettings->getExcludedSearchBranches()
      );
    }

    if ($config->get('show_cicero_lms_search_sorting')) {
      $variables['attributes']['data-show-search-sorting'] = 'true';
    }

    if ($config->get('search_lazy_types_loading')) {
      $variables['attributes']['data-search-lazy-types-loading'] = 'true';
    }
  }

  /**
   * Expose the texts used by the branch selection in the search bar.
   *
   * @param array<mixed> $data
   *   Data for the React apps by reference.
   */
  #[Hook('dpl_react_apps_data')]
  public function addTexts(array &$data): void {
    $data['texts'] += [
      'search-in-all-branches' => $this->t('Search in all branches'),
    ];
  }

}
