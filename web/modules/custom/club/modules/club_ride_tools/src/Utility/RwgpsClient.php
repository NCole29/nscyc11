<?php

namespace Drupal\club_ride_tools\Utility;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Http\ClientFactory;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\geofield\WktGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Provides a service to retrieve RWGPS route data and sync club_route entities.
 */
class RwgpsClient {

  use StringTranslationTrait;

  /**
   * Constructs an RWGPSClient instance.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ClientFactory $httpClientFactory,
    protected MessengerInterface $messenger,
    #[Autowire(service: 'geofield.wkt_generator')]
    protected WktGenerator $wktGenerator,
    #[Autowire(service: 'logger.channel.club_ride_tools')]
    protected LoggerInterface $logger,
  ) {}

  /**
   * Fetches RWGPS route details and creates or updates a club_route entity.
   *
   * @param int|string $routeId
   *   The RWGPS route ID.
   * @param int|string|null $ride_start
   *   Optional target node ID for the ride_start entity reference field.
   */
  public function getRouteInfo($routeId, $ride_start = NULL): void {
    $route_id = trim((string) $routeId);
    if ($route_id === '') {
      return;
    }

    $rwgps_key = trim((string) $this->configFactory->get('club.adminsettings')->get('rwgps_api'));
    if ($rwgps_key === '') {
      $this->logger->warning('RWGPS API key is not configured.');
      $this->messenger->addError($this->t('RWGPS API key is not configured.'));
      return;
    }

    $client = $this->httpClientFactory->fromOptions([
      'base_uri' => 'https://ridewithgps.com/routes/',
      'headers' => [
        'apikey' => $rwgps_key,
      ],
    ]);

    $storage = $this->entityTypeManager->getStorage('club_route');

    try {
      $response = $client->request('GET', $route_id . '.json');
      if ($response->getStatusCode() !== 200) {
        $this->messenger->addError($this->t('Route #@id could not be retrieved from RideWithGPS (HTTP @code).', [
          '@id' => $route_id,
          '@code' => $response->getStatusCode(),
        ]));
        return;
      }

      $payload = json_decode((string) $response->getBody(), TRUE);
      if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
        throw new \RuntimeException('Invalid JSON response from RideWithGPS for route ' . $route_id);
      }

      $route_info = $payload['route'] ?? $payload;
      $values = $this->buildRouteValues($route_info, $route_id, $ride_start);

      /** @var \Drupal\club_ride_tools\Entity\ClubRoute|null $existing */
      $existing = $storage->load($route_id);

      if ($existing) {
        foreach ($values as $field_name => $value) {
          if ($existing->hasField($field_name)) {
            $existing->set($field_name, $value);
          }
        }
        $existing->save();
      }
      else {
        $entity = $storage->create($values);
        $entity->save();
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error fetching RWGPS route @id: @message', [
        '@id' => $route_id,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger->addError($this->t('Route #@id not found at RideWithGPS.', [
        '@id' => $route_id,
      ]));
    }
  }

  /**
   * Maps decoded RWGPS route data into club_route field values.
   *
   * @param array $route_info
   *   Decoded RWGPS route array.
   * @param string $route_id
   *   Fallback route ID string.
   * @param int|string|null $ride_start
   *   Optional Location node ID.
   *
   * @return array
   *   Field values keyed by club_route base field name.
   */
  protected function buildRouteValues(array $route_info, string $route_id, $ride_start): array {
    $values = [
      'rwgps_id' => (string) ($route_info['id'] ?? $route_id),
      'name' => (string) ($route_info['name'] ?? $route_id),
      'distance' => isset($route_info['distance']) ? (int) round(((float) $route_info['distance']) / 1609) : 0,
      'elevation_gain' => isset($route_info['elevation_gain']) ? (int) round(((float) $route_info['elevation_gain']) * 3.281) : 0,
      'unpaved' => isset($route_info['unpaved_pct']) ? (int) $route_info['unpaved_pct'] : 0,
      'terrain' => (string) ($route_info['terrain'] ?? ''),
      'surface' => (string) ($route_info['surface'] ?? ''),
      'locality' => (string) ($route_info['locality'] ?? ''),
      'state' => (string) ($route_info['administrative_area'] ?? ''),
      'created_at' => $this->normalizeTimestamp($route_info['created_at'] ?? NULL),
      'updated_at' => $this->normalizeTimestamp($route_info['updated_at'] ?? NULL),
    ];

    if (!empty($ride_start)) {
      $values['ride_start'] = $ride_start;
    }

    if (isset($route_info['first_lng'], $route_info['first_lat']) && is_numeric($route_info['first_lng']) && is_numeric($route_info['first_lat'])) {
      $wkt = $this->wktGenerator->wktBuildPoint([
        (float) $route_info['first_lng'],
        (float) $route_info['first_lat'],
      ]);
      $values['geofield'] = [
        ['value' => $wkt],
      ];
    }

    return $values;
  }

  /**
   * Normalizes an RWGPS date value into a Unix timestamp.
   *
   * @param mixed $value
   *   Timestamp integer/numeric string or date string.
   *
   * @return int|null
   *   Unix timestamp, or NULL when unavailable.
   */
  protected function normalizeTimestamp($value): ?int {
    if ($value === NULL || $value === '') {
      return NULL;
    }
    if (is_numeric($value)) {
      return (int) $value;
    }
    $parsed = strtotime((string) $value);
    return $parsed !== FALSE ? $parsed : NULL;
  }

}
