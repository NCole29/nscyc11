<?php

declare(strict_types=1);

namespace Drupal\club\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;

/**
 * Calendar is very slow with Smart Dates and faster with Drupal dates, but
 *  recurring rides needs smart_date_recur.
 * Solution: insert one record per recurring ride date into Recurring Dates content type 
 *   title          = ride name
 *   field_recurid  = entity reference for recurring ride
 *   field_location = starting location ID 
 *   field_date     = Drupal date (instead of Smart date)
 *   field_cancel   = cancellation indicator is updated by UpdateCancellation.php
 *
 * Recurring ride registrations are "attached" to ride_date nodes, so we can't delete past dates
 */

class UpdateRecurDates {

	public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager
  ) {
  }

	/**
	 * Delete future dates prior to replacing them.
	 */
	public function deleteDates($nid) {

		// Format current time to match Drupal's UTC storage string format.
    $now_utc = (new DrupalDateTime('now', DateTimeItemInterface::STORAGE_TIMEZONE))
      ->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);

		$storage = $this->entityTypeManager->getStorage('node');
		$recur_ids = $storage->getQuery()
			->accessCheck(FALSE)
      ->condition('type', 'recurring_dates')
      ->condition('field_recurid', $nid)
      ->condition('field_date', $now_utc, '>')
      ->execute();

		if (!empty($recur_ids)) {
      $storage->delete($storage->loadMultiple($recur_ids));
    }
	}

	/**
	 * Creates one 'recurring_dates' node (with Drupal date) for each recurring_ride smart date.
	 */
	public function addDates(NodeInterface $node, bool|int $all): void {
     if (!$node->hasField('field_datetime') || $node->get('field_datetime')->isEmpty()) {
      return;
    }

		$storage = $this->entityTypeManager->getStorage('node');
		$min_date = $all ? 0 : $this->time->getRequestTime();

		// Extract static parent values once outside the loop.
    $title = $node->label();
    $nid = $node->id();
    $langcode = $node->language()->getId();
    $location_id = $node->get('field_location')->target_id ?? NULL;

    $site_timezone = $this->configFactory->get('system.date')->get('timezone.default') ?: 'America/New_York';
    $local_tz = new \DateTimeZone($site_timezone);
    $storage_tz = new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE);

    foreach ($node->get('field_datetime') as $date) {
      $timestamp = (int) $date->value;
      if ($timestamp <= $min_date) {
        continue;
      }

      // Compute local day-of-week first, then convert to UTC for storage.
      $dt = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($local_tz);
      $day_of_week = (int) $dt->format('w');
      $formatted_utc = $dt
        ->setTimezone($storage_tz)
        ->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
			
      $storage->create([
        'type' => 'recurring_dates',
        'status' => NodeInterface::PUBLISHED,
        'langcode' => $langcode,
        'title' => $title,
        'field_recurid' => $nid,
        'field_location' => $location_id,
        'field_date' => $formatted_utc,
        'field_dayofweek' => $day_of_week,
      ])->save();
		}
	}
}

