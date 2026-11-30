<?php

declare(strict_types=1);

namespace Drupal\eonext_acta_exchange;

use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use function Safe\parse_url;

/**
 * Reads events from the Acta Cultura exchange API.
 *
 * The base URL and token come from settings.php or the environment:
 * - $settings['eonext_acta_exchange.base_url'] (default: test API).
 * - $settings['eonext_acta_exchange.api_key'] or the ACTA_EXCHANGE_API_KEY
 *   environment variable. The token must never be committed.
 */
final class ActaExchangeClient {

  public const DEFAULT_BASE_URL = 'https://apitest.actacultura.dk/exchange/v1';

  /**
   * Maximum image download size (8 MB).
   */
  private const MAX_IMAGE_BYTES = 8388608;

  /**
   * How many image redirects to follow after each hop is checked.
   */
  private const MAX_IMAGE_REDIRECTS = 3;

  public function __construct(
    private readonly ClientInterface $httpClient,
  ) {}

  /**
   * Returns TRUE when a token is configured.
   */
  public function isConfigured(): bool {
    return $this->apiKey() !== '';
  }

  /**
   * Returns all published events, following the paging cursor.
   *
   * @return array<int, array<string, mixed>>
   *   Events as returned by the API.
   *
   * @throws \RuntimeException
   *   When no token is configured or the API call fails.
   */
  public function fetchAllEvents(): array {
    if (!$this->isConfigured()) {
      throw new \RuntimeException('No Acta Cultura API key configured (ACTA_EXCHANGE_API_KEY).');
    }

    $events = [];
    $cursor = NULL;
    do {
      $query = ['limit' => 200];
      if ($cursor !== NULL) {
        $query['cursor'] = $cursor;
      }
      $page = $this->get('/events', $query);
      foreach ($page['data'] ?? [] as $event) {
        if (is_array($event)) {
          $events[] = $event;
        }
      }
      $cursor = $page['paging']['next_cursor'] ?? NULL;
    } while (is_string($cursor) && $cursor !== '');

    return $events;
  }

  /**
   * Performs a GET request against the exchange API.
   *
   * Redirects are not followed. Guzzle would forward X-API-Key to the
   * Location host.
   *
   * @param string $path
   *   Path relative to the base URL, starting with a slash.
   * @param array<string, scalar> $query
   *   Query parameters.
   *
   * @return array<string, mixed>
   *   Decoded JSON object.
   */
  private function get(string $path, array $query): array {
    try {
      $response = $this->httpClient->request('GET', $this->baseUrl() . $path, [
        'headers' => [
          'X-API-Key' => $this->apiKey(),
          'Accept' => 'application/json',
        ],
        'query' => $query,
        'timeout' => 30,
        'http_errors' => FALSE,
        'allow_redirects' => FALSE,
      ]);
    }
    catch (GuzzleException $e) {
      throw new \RuntimeException("Acta API request failed for {$path}: " . $e->getMessage(), 0, $e);
    }

    $this->assertHttpStatus($response->getStatusCode(), $path);

    try {
      $decoded = json_decode((string) $response->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      throw new \RuntimeException("Acta API returned invalid JSON for {$path}.", 0, $e);
    }
    if (!is_array($decoded) || array_is_list($decoded)) {
      throw new \RuntimeException("Acta API returned invalid JSON for {$path}.");
    }

    return $decoded;
  }

  /**
   * Throws when the API status is not a success.
   *
   * The message includes the status code, including 401, 403, and 429.
   *
   * @throws \RuntimeException
   *   When the status is not 2xx.
   */
  private function assertHttpStatus(int $status, string $path): void {
    if ($status < 200 || $status >= 300) {
      throw new \RuntimeException("Acta API returned HTTP {$status} for {$path}.");
    }
  }

  /**
   * Returns the configured API base URL without a trailing slash.
   */
  public function baseUrl(): string {
    return rtrim((string) Settings::get('eonext_acta_exchange.base_url', self::DEFAULT_BASE_URL), '/');
  }

  /**
   * Returns the configured API token.
   */
  private function apiKey(): string {
    $key = (string) Settings::get('eonext_acta_exchange.api_key', '');
    if ($key === '') {
      $key = (string) getenv('ACTA_EXCHANGE_API_KEY');
    }
    return trim($key);
  }

  /**
   * Downloads a public file (for example an event image).
   *
   * A few redirects are followed. Each Location is checked with the same
   * public-https rules as the original URL. The body is capped at 8 MB.
   *
   * @return string
   *   Raw file contents.
   *
   * @throws \RuntimeException
   *   When the URL is not a public https URL, the download fails, or the
   *   body is larger than 8 MB.
   */
  public function download(string $url): string {
    for ($redirects = 0;; $redirects++) {
      $this->assertPublicHttps($url);
      try {
        $response = $this->httpClient->request('GET', $url, [
          'timeout' => 30,
          'http_errors' => FALSE,
          'allow_redirects' => FALSE,
          'stream' => TRUE,
        ]);
      }
      catch (GuzzleException $e) {
        throw new \RuntimeException('Image download failed: ' . $e->getMessage(), 0, $e);
      }

      $status = $response->getStatusCode();
      if (in_array($status, [301, 302, 303, 307, 308], TRUE)) {
        if ($redirects >= self::MAX_IMAGE_REDIRECTS) {
          throw new \RuntimeException('Image download followed too many redirects.');
        }
        $location = $response->getHeaderLine('Location');
        if ($location === '') {
          throw new \RuntimeException('Image redirect is missing a Location header.');
        }
        $url = $this->resolveRedirect($url, $location);
        continue;
      }

      if ($status < 200 || $status >= 300) {
        throw new \RuntimeException("Image download returned HTTP {$status}.");
      }

      return $this->readLimitedBody($response);
    }
  }

  /**
   * Reads a response body up to the image size cap.
   *
   * @throws \RuntimeException
   *   When Content-Length or the streamed body exceeds 8 MB.
   */
  private function readLimitedBody(ResponseInterface $response): string {
    $length = $response->getHeaderLine('Content-Length');
    if ($length !== '' && (int) $length > self::MAX_IMAGE_BYTES) {
      throw new \RuntimeException('Image exceeds the 8 MB download limit.');
    }

    $body = $response->getBody();
    $contents = '';
    while (!$body->eof()) {
      $chunk = $body->read(8192);
      if ($chunk === '') {
        break;
      }
      $contents .= $chunk;
      if (strlen($contents) > self::MAX_IMAGE_BYTES) {
        throw new \RuntimeException('Image exceeds the 8 MB download limit.');
      }
    }
    return $contents;
  }

  /**
   * Resolves a redirect Location against the current URL.
   */
  private function resolveRedirect(string $current, string $location): string {
    if (str_starts_with($location, '//')) {
      return 'https:' . $location;
    }
    if (str_starts_with($location, 'https://') || str_starts_with($location, 'http://')) {
      return $location;
    }

    $parts = parse_url($current);
    $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
    if (isset($parts['port'])) {
      $origin .= ':' . $parts['port'];
    }
    if (str_starts_with($location, '/')) {
      return $origin . $location;
    }

    $path = (string) ($parts['path'] ?? '/');
    $directory = str_replace('\\', '/', dirname($path));
    return $origin . rtrim($directory, '/') . '/' . $location;
  }

  /**
   * Ensures a URL points at a public https host.
   *
   * This guards against a compromised payload making the site request
   * internal services. Image redirects are checked the same way.
   *
   * @throws \RuntimeException
   *   When the URL is not https or resolves to a private or reserved address.
   */
  private function assertPublicHttps(string $url): void {
    $parts = parse_url($url);
    $host = (string) ($parts['host'] ?? '');
    if (($parts['scheme'] ?? '') !== 'https' || $host === '') {
      throw new \RuntimeException('Refusing to download a non-https image URL.');
    }

    $addresses = gethostbynamel($host) ?: [];
    if ($addresses === []) {
      throw new \RuntimeException('Image host could not be resolved.');
    }
    foreach ($addresses as $address) {
      if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === FALSE) {
        throw new \RuntimeException('Refusing to download an image from a private address.');
      }
    }
  }

}
