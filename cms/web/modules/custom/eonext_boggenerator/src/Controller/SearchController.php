<?php

declare(strict_types=1);

namespace Drupal\eonext_boggenerator\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\eonext_boggenerator\CqlBuilder;
use Drupal\eonext_boggenerator\FbiSearchClient;
use Drupal\eonext_boggenerator\ProfileCqlMapper;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AJAX endpoint for boggenerator FBI results.
 */
final class SearchController extends ControllerBase {

  public function __construct(
    private readonly CqlBuilder $cqlBuilder,
    private readonly FbiSearchClient $searchClient,
    private readonly ProfileCqlMapper $profileCqlMapper,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get(CqlBuilder::class),
      $container->get(FbiSearchClient::class),
      $container->get(ProfileCqlMapper::class),
    );
  }

  /**
   * POST JSON: {"selections":["Glad","romaner"]}.
   */
  public function search(Request $request): Response {
    $payload = Json::decode($request->getContent() ?? '') ?? [];
    $structured = $this->profileCqlMapper->structuredFromPayload($payload);
    $only_on_shelf = !empty($payload['onlyOnShelf']);

    $cql = $this->cqlBuilder->buildStructured(
      $structured['or_groups'],
      $structured['and_facets'],
      $structured['materials'],
    );
    if ($cql === '' && !empty($payload['allowEmpty'])) {
      $cql = "dk5='sk' AND term.childrenoradults = 'til voksne'";
    }
    if ($cql === '') {
      return new JsonResponse([
        'hitcount' => 0,
        'works' => [],
        'cql' => '',
      ]);
    }

    $limit = isset($payload['limit']) ? (int) $payload['limit'] : 24;
    $result = $this->searchClient->search($cql, $limit, $only_on_shelf);

    return new JsonResponse([
      'hitcount' => $result['hitcount'],
      'works' => $result['works'],
      'cql' => $cql,
    ]);
  }

}