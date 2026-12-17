<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\eonext_boggenerator\ProfileSearchRunner;
use Drupal\eonext_boggenerator\ProfileCqlMapper;
use Drupal\eonext_boggenerator\MaterialSearchHelper;
use Drupal\eonext_boggenerator\SurpriseSearchRunner;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AJAX endpoint for boggenerator FBI results.
 */
final class SearchController extends ControllerBase {

  public function __construct(
    private readonly ProfileCqlMapper $profileCqlMapper,
    private readonly SurpriseSearchRunner $surpriseSearchRunner,
    private readonly MaterialSearchHelper $materialSearchHelper,
    private readonly ProfileSearchRunner $profileSearchRunner,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(ProfileCqlMapper::class),
      $container->get(SurpriseSearchRunner::class),
      $container->get(MaterialSearchHelper::class),
      $container->get(ProfileSearchRunner::class),
    );
  }

  /**
   * POST JSON: {"selections":["Glad","romaner"]}.
   */
  public function search(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $only_on_shelf = !empty($payload['onlyOnShelf']);
    $limit = isset($payload['limit']) ? (int) $payload['limit'] : 24;

    if (!empty($payload['surprise'])) {
      $result = $this->surpriseSearchRunner->search($payload, $limit, $only_on_shelf);
      return new JsonResponse([
        'hitcount' => $result['hitcount'],
        'works' => $result['works'],
        'cql' => $result['cql'],
        'surpriseProfile' => $result['surpriseProfile'],
        'resultGenres' => $result['resultGenres'] ?? [],
      ]);
    }

    $structured = $this->profileCqlMapper->structuredFromPayload($payload);
    $result = $this->profileSearchRunner->search($payload, $limit);

    $response = [
      'hitcount' => $result['hitcount'],
      'works' => $result['works'],
      'cql' => $result['cql'],
      'relaxed' => $result['relaxed'],
      'relaxedMessage' => $result['relaxedMessage'],
      'appliedProfile' => $result['appliedProfile'],
      'resultGenres' => $result['resultGenres'],
    ];

    if (!empty($payload['materialHints'])) {
      try {
        $response['materialHits'] = $this->materialSearchHelper->hitCountsPerMaterial(
          $structured['or_groups'],
          $structured['and_facets'],
          $only_on_shelf,
        );
      }
      catch (\Throwable $exception) {
        $this->getLogger('eonext_boggenerator')->warning('Material hit hints failed: @message', [
          '@message' => $exception->getMessage(),
        ]);
      }
    }

    return new JsonResponse($response);
  }

}