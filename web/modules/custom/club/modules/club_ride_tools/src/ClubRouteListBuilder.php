<?php

namespace Drupal\club_ride_tools;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Routing\UrlGeneratorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a list controller for ClubRoute entities.
 *
 * @ingroup club_ride_tools
 */
class ClubRouteListBuilder extends EntityListBuilder {

  /**
   * The URL generator.
   *
   * @var \Drupal\Core\Routing\UrlGeneratorInterface
   */
  protected UrlGeneratorInterface $urlGenerator;

  /**
   * Constructs a ClubRouteListBuilder instance.
   *
   * @param \Drupal\Core\Entity\EntityTypeInterface $entity_type
   *   The entity type definition.
   * @param \Drupal\Core\Entity\EntityStorageInterface $storage
   *   The entity storage class.
   * @param \Drupal\Core\Routing\UrlGeneratorInterface $url_generator
   *   The URL generator.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    UrlGeneratorInterface $url_generator,
  ) {
    parent::__construct($entity_type, $storage);
    $this->urlGenerator = $url_generator;
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('url_generator')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function render() {
    $build['description'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('Use Operations column to edit/delete route record.') . '</p>',
    ];
    $build['table'] = parent::render();

    return $build;
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header = [
      'rwgps_id' => $this->t('RWGPS route #'),
      'name' => $this->t('Route name'),
      'distance' => $this->t('Distance'),
      'elev_gain' => $this->t('Elevation gain'),
    ];

    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity) {
    $row['rwgps_id'] = $entity->hasField('rwgps_id') && !$entity->get('rwgps_id')->isEmpty()
      ? (string) $entity->get('rwgps_id')->value
      : '';
    $row['name'] = $entity->label();
    $row['distance'] = $entity->hasField('distance') && !$entity->get('distance')->isEmpty()
      ? (string) $entity->get('distance')->value
      : '';
    $row['elev_gain'] = $entity->hasField('elevation_gain') && !$entity->get('elevation_gain')->isEmpty()
      ? (string) $entity->get('elevation_gain')->value
      : '';

    return $row + parent::buildRow($entity);
  }

}
