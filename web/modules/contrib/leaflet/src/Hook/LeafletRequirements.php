<?php

namespace Drupal\leaflet\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Asset\LibraryDiscoveryInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\leaflet\LeafletService;

/**
 * Requirements (status report) hook implementations for leaflet.
 */
class LeafletRequirements {

  use StringTranslationTrait;

  /**
   * Constructs a new LeafletRequirements object.
   *
   * @param \Drupal\Core\Asset\LibraryDiscoveryInterface $libraryDiscovery
   *   The library discovery service.
   * @param \Drupal\leaflet\LeafletService $leafletService
   *   The Leaflet service.
   */
  public function __construct(
    protected LibraryDiscoveryInterface $libraryDiscovery,
    protected LeafletService $leafletService,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array
   *   The runtime requirements, keyed by requirement name.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    $requirements = [];
    $library = $this->libraryDiscovery->getLibraryByName('leaflet', 'leaflet');

    $requirements['leaflet'] = [
      'title' => $this->t('Leaflet library'),
    ];
    $maps_info = $this->t('@maps available.', [
      '@maps' => $this->formatPlural(count($this->leafletService->leafletMapGetInfo()), 'One map', '@count maps'),
    ]);

    // Check the defined type of the leaflet.js file; if it is external then
    // assume that we are using a CDN version.
    if ($library['js'][0]['type'] == 'external') {
      $requirements['leaflet']['value'] = $this->t('Using CDN version @version.', [
        '@version' => $library['version'],
      ]) . ' ' . $maps_info;
    }
    // If leaflet.js is defined to be a local file, check that it exists and
    // show an error if it does not exist.
    elseif (file_exists($library['js'][0]['data'])) {
      $requirements['leaflet']['value'] = $this->t('Leaflet @version library installed at @path.', [
        '@version' => $library['version'] ?? '(undefined / missing version)',
        '@path' => $library['js'][0]['data'],
      ]) . ' ' . $maps_info;
      $requirements['leaflet']['severity'] = DeprecationHelper::backwardsCompatibleCall(
        \Drupal::VERSION,
        '11.2.0',
        fn() => RequirementSeverity::OK,
        // The REQUIREMENT_* constants are removed from Drupal 12.
        // @phpstan-ignore constant.notFound
        fn() => REQUIREMENT_OK,
      );
    }
    else {
      $requirements['leaflet']['value'] = $this->t('Leaflet @version library not found at @path. Please <a href=":download">download</a> it to @directory, or undo your changes to the libraries registry to use the CDN version.', [
        '@version' => $library['version'],
        '@path' => $library['js'][0]['data'],
        '@directory' => dirname($library['js'][0]['data']),
        ':download' => Url::fromUri($library['remote'])->toString(),
      ]);
      $requirements['leaflet']['severity'] = DeprecationHelper::backwardsCompatibleCall(
        \Drupal::VERSION,
        '11.2.0',
        fn() => RequirementSeverity::Error,
        // The REQUIREMENT_* constants are removed from Drupal 12.
        // @phpstan-ignore constant.notFound
        fn() => REQUIREMENT_ERROR,
      );
    }

    return $requirements;
  }

}
