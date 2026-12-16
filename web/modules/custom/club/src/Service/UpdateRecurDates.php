<?php

declare(strict_types=1);

namespace Drupal\club\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\node\NodeInterface;

/**
 * Creates one 'recurring_dates' node per recurring ride occurrence.
 *
 * Fields on 'recurring_dates':
 * - title: ride name
 * - field_recurid: entity reference to recurring ride node
 * - field_location: starting location ID
 * - field_date: Drupal datetime stored in UTC
 * - field_dayofweek: local day of week (0-6)
 * - field_cancel: cancellation flag (updated by UpdateCancellation.php)
 */
class UpdateRecurDates {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected TimeInterface $time,
    protected ConfigFactoryInterface $configFactory,
  ) {}

	/**
   * Deletes future 'recurring_dates' nodes for a given recurring ride ID.
	 */
	public function deleteDates(int|string $nid): void {
    $now_utc = DrupalDateTime::createFromTimestamp($this->time->getRequestTime())
      ->setTimezone(new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE))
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
	 * Creates one 'recurring_date' node for each recurring ride occurrence.
	 */
	public function addDates(NodeInterface $node, bool|int $all): void {
     if (!$node->hasField('field_datetime') || $node->get('field_datetime')->isEmpty()) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('node');
    $min_date = $all ? 0 : $this->time->getRequestTime();

    $title = $node->label();
    $nid = $node->id();
    $langcode = $node->language()->getId();
    $location_id = ($node->hasField('field_location') && !$node->get('field_location')->isEmpty())
      ? $node->get('field_location')->target_id
      : NULL;

    $site_timezone = $this->configFactory->get('system.date')->get('timezone.default') ?: 'America/New_York';
    $local_tz = new \DateTimeZone($site_timezone);
    $storage_tz = new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE);

    foreach ($node->get('field_datetime') as $date) {
      $timestamp = (int) $date->value;
      if ($timestamp <= $min_date) {
        continue;
      }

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
