<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\club\Service\RenameImages;
use Drupal\club\Service\UpdateRecurDates;
use Drupal\club_ride_tools\Utility\RwgpsClient;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

class ClubNodes {
  
 use StringTranslationTrait;

/**
 * Constructor for Hooks.
 */
 public function __construct(
    protected ConfigFactoryInterface $config,
    protected DateFormatterInterface $dateFormatter,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected MessengerInterface $messenger,
    protected RenameImages $renameImages,
    protected RwgpsClient $rwgpsClient,
    protected UpdateRecurDates $updateRecurDates
  ) {
  }
  
  /**
   * Implements hook_NODE_presave().
   */
  #[Hook('node_presave')]
  public function nodePresave(NodeInterface $node): void {
    if (!$node instanceof NodeInterface) {
      return;
    }

    $node_type = $node->bundle();
  
    switch ($node_type) {
      case 'banner':
        $this->fixImage($node);
        break;

      case 'announcement':
        if (isset($node->field_image->target_id)) {
          $this->renameImages->fixOneImage($node->field_image->target_id, 'Announcement');
        }
        $this->fixImage($node);
        $this->clearContact($node);
        break;

      case 'page':
        $this->fixImage($node);
        $this->clearContact($node);
        break;

      case 'event':
        if (isset($node->field_image->target_id)) {
          $this->renameImages->fixOneImage($node->field_image->target_id, 'Event');
        }
        $this->fixImage($node);
        $this->clearContact($node);

        // 0 = none, 1 = webform, 2 = external link.
        $regType = (int) $node->get('field_registration_type')->value;
        if ($regType !== 1) {
          $node->set('field_webform', NULL);
        }
        if ($regType !== 2) {
          $node->set('field_registration_link', NULL);
        }
        $this->clearWebformFields($node);
        break;

      case 'faqs':
        $this->clearContact($node);
        break;
        
      case 'location':
        $googleAPI = $this->config->get('geocoder.geocoder_provider.googlemaps')->get('configuration.apiKey');
        
        if (!$googleAPI) {
          $link = Url::fromRoute('entity.geocoder_provider.collection')->toString();
          $this->messenger->addWarning($this->t(
            'A Google Maps link will be displayed for this address. But addresses must be geocoded for display on maps on the website.
            Please configure a <u><a href="@link">geocoder provider</a></u>.', 
            ['@link' => $link]
          ));
        }
        break;

      case 'ride':
        if (!$node->get('field_date')->isEmpty() && $node->get('field_date')->date) {
          // Fill day-of-week for displaying weekend vs weekday rides.
          $node->set('field_dayofweek', DateHelper::dayOfWeek($node->field_date->value));

          // Fill schedule date (entity reference field).
          $date = $this->dateFormatter->format($node->get('field_date')->date->getTimestamp(), 'custom', 'Y-m-d');

          $ids = $this->entityTypeManager->getStorage('club_schedule')->getQuery()
            ->accessCheck(FALSE)
            ->condition('field_schedule_date', $date, '=')
            ->execute();
          $id = reset($ids);

          if ($id) {
            $node->field_schedule_date->target_id = $id;
          }
        }
        $this->updateRideFields($node);
        break;

      case 'recurring_ride':
        $date_time = (int) $node->field_datetime->value;
        $node->set('field_dayofweek', date('w', $date_time));
        $this->updateRideFields($node);

        // New nodes get initial dates created after save (in hook_entity_insert()) so $node->id() exists.
        if ($node->isNew() || !$node->hasField('field_datetime')) {
          break;
        }

       $original = $node->original ?? NULL;
        if (!$original instanceof NodeInterface || !$original->hasField('field_datetime')) {
          $this->updateRecurDates->addDates($node, 1);
        }

        $datetime_changed = !$node->get('field_datetime')->equals($original->get('field_datetime'));

        if (!$datetime_changed) {
          // Skip deleteDates() / addDates() when field_datetime is unchanged.
          break;
        }

        if ($datetime_changed) {
          $nid = (int) $node->id();
          $this->updateRecurDates->deleteDates($nid);
          // Do not update ALL, only future dates.
          $this->updateRecurDates->addDates($node, 0); 
        }
        break;

      case 'webform':
        $this->fixImage($node);
        $this->clearContact($node);
        $this->clearWebformFields($node);
        break;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() for node.
   */
  #[Hook('node_insert')]
  public function nodeInsert(NodeInterface $node): void {
    if ($node->bundle() === 'recurring_ride') {
      $this->updateRecurDates->addDates($node, 1);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_delete() for node.
   */
  #[Hook('node_delete')]
  public function nodeDelete(NodeInterface $node): void {
    // Delete recurring dates when recurring ride is deleted.
    if ($node->bundle() === 'recurring_ride') {
      $node_storage = $this->entityTypeManager->getStorage('node');
      $ids = $node_storage->getQuery()
        ->condition('field_recurid', $node->id())
        ->accessCheck(FALSE)
        ->execute();
      if (!empty($ids)) {
        $entities = $node_storage->loadMultiple($ids);
        $node_storage->delete($entities);
      }
    }
  }

  /**
   * Set image name/category.
   */
  public function fixImage(NodeInterface $node): void {
    if ($node->hasField('field_text') && !$node->get('field_text')->isEmpty()) {
      $this->renameImages->fixMedia($node);
    }
    if ($node->hasField('field_components') && isset($node->field_components->target_id)) {
      $this->renameImages->fixPmedia($node);
    }
    if ($node->hasField('banner_image') && !$node->get('banner_image')->isEmpty()) {
      $this->renameImages->fixBanners($node);
    }
  }

  /**
   * Clear personal contact field if contact form not Personal.
   */
  public function clearContact(NodeInterface $node): void {
    if (!$node->hasField('field_contact_us') || !$node->hasField('field_contact_person')) {
      return;
    }

    $target_id = (int) $node->get('field_contact_us')->target_id;
    if ($target_id !== 56) {
      $node->set('field_contact_person', NULL);
    }
  }

  /**
   * Update ride fields.
   */
  public function updateRideFields(NodeInterface $node): void {
    // Set image name & category.
    if (isset($node->field_ride_picture->target_id)) {
      $this->renameImages->fixOneImage($node->field_ride_picture->target_id, 'Ride');
    }

    // Clear Times if multiple time is unchecked.
    if (isset($node->field_time) && (int) $node->field_multiple_times->value === 0) {
      $node->set('field_time', NULL);
    }
    if ($node->hasField('field_time') && (int) $node->field_multiple_times->value === 0) {
      $node->set('field_time', NULL);
    }

    // Clear lunch location if same as ride start.
    if (isset($node->field_lunch_same) && (int) $node->field_lunch_same->value === 0) {
      $node->set('field_lunch_place', NULL);
    }

    // Clear the registration fields upon update.
    if (isset($node->field_webform) && (int) $node->field_registration_required->value === 0) {
      $node->set('field_webform', NULL);
    }
    $this->clearWebformFields($node);

    // Store routes when node is published, else only route_ids are saved.
   if ($node->hasField('field_rwgps_routes') && !$node->get('field_rwgps_routes')->isEmpty()) {
      if ($node->isPublished()) {
        $ride_start = $node->field_location->target_id ?? NULL;

        foreach ($node->field_rwgps_routes as $routeId) {
          if (!empty($routeId->target_id) && !is_int($routeId->target_id)) {
            if (preg_match('/[^0-9()]/', (string) $routeId->target_id)) {
              $this->messenger->addStatus($this->t('A RWGPS route number has non-numeric characters and was not saved.'));
              //unset($routeId->target_id);
              $routeId->target_id = NULL;
            }
            elseif (is_numeric($routeId->target_id)) {
              $this->rwgpsClient->getRouteInfo($routeId->target_id, $ride_start);
            }
          }
        }
      }
      else {
        $this->messenger->addStatus($this->t('If provided, RWGPS route IDs are saved. Route details will be fetched from RWGPS when the ride is published.'));
      }
    }
  }

  /**
   * Clear webform fields.
   */
  public function clearWebformFields(NodeInterface $node): void {
    if (empty($node->field_webform->target_id)) {
      $node->set('field_webform_limit', NULL);
      $node->set('field_webform_closing', NULL);
    }
    elseif ($node->field_webform->status !== 'scheduled' || empty($node->field_webform->close)) {
      $node->set('field_webform_closing', NULL);
    }
    elseif ($node->field_webform->status === 'scheduled') { 
      $node->field_webform_closing = $this->convertWebformDate($node->field_webform->close);
    }
  }
  
  /**
   * Convert webform date stored in site's default timezone to Drupal date (UTC).
   */
  public function convertWebformDate(string $webformDate): string {
    $timezone = $this->config->get('system.date')->get('timezone.default');
    $datetime = new DrupalDateTime($webformDate, $timezone);
    $datetime->setTimezone(new \DateTimeZone('UTC'));
    return $datetime->format('Y-m-d\TH:i:s');
  }
}