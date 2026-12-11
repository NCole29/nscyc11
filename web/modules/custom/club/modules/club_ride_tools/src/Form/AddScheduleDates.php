<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for generating club_schedule entities in 3-year blocks.
 */
class AddScheduleDates extends FormBase {

  /**
   * The club_schedule entity storage.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected EntityStorageInterface $scheduleStorage;

  /**
   * The date formatter service.
   *
   * @var \Drupal\Core\Datetime\DateFormatterInterface
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Constructs an AddScheduleDates form.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $date_formatter
   *   The date formatter service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   */
  public function __construct(DateFormatterInterface $date_formatter, EntityTypeManagerInterface $entity_type_manager) {
    $this->dateFormatter = $date_formatter;
    $this->entityTypeManager = $entity_type_manager;
    $this->scheduleStorage = $entity_type_manager->getStorage('club_schedule');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('date.formatter'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'add_schedule_dates';
  }

  /**
   * Retrieves the minimum and maximum dates in the club_schedule table.
   *
   * @return array
   *   Aggregate query results containing MIN and MAX values.
   */
  public function getDates(): array {
    $query = $this->scheduleStorage->getAggregateQuery();
    return $query
      ->accessCheck(FALSE)
      ->aggregate('field_schedule_date', 'MIN', NULL)
      ->aggregate('field_schedule_date', 'MAX', NULL)
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $minmax = $this->getDates();
    $has_dates = !empty($minmax[0]['field_schedule_date_min']) && !empty($minmax[0]['field_schedule_date_max']);
    $form_state->set('is_initial_load', !$has_dates);

    if ($has_dates) {
      $min_datetime = new DrupalDateTime($minmax[0]['field_schedule_date_min'], 'UTC');
      $max_datetime = new DrupalDateTime($minmax[0]['field_schedule_date_max'], 'UTC');

      $min_date = $this->dateFormatter->format($min_datetime->getTimestamp(), 'custom', 'm-d-Y');
      $max_date = $this->dateFormatter->format($max_datetime->getTimestamp(), 'custom', 'm-d-Y');

      $form['instructions'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t(
          'The database contains Schedule dates from <strong>@min</strong> to <strong>@max</strong>.<br>Click the button below to add an additional 3 years of dates to the database.',
          [
            '@min' => $min_date,
            '@max' => $max_date,
          ]
        ) . '</p>',
      ];
    }
    else {
      $form['instructions'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t('Click the button below to add 3 years of dates to the database.') . '</p>',
      ];
    }

    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add dates'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * Adds daily records to the club_schedule table for 3 years.
   *
   * @param int $load
   *   0 for initial load starting this year, 1 for subsequent loads after max year.
   */
  public function loadSchedule(int $load): void {
    $now = \Drupal::time()->getRequestTime();
    $tz = new \DateTimeZone('UTC');

    if ($load === 0) {
      $start_year = (int) (new \DateTimeImmutable('now', $tz))->format('Y');
    }
    else {
      $max_result = $this->scheduleStorage->getAggregateQuery()
        ->accessCheck(FALSE)
        ->aggregate('field_schedule_date', 'MAX', NULL)
        ->execute();

      if (!empty($max_result[0]['field_schedule_date_max'])) {
        $max_year = (int) substr((string) $max_result[0]['field_schedule_date_max'], 0, 4);
        $start_year = $max_year + 1;
      }
      else {
        $start_year = (int) (new \DateTimeImmutable('now', $tz))->format('Y');
      }
    }

    $end_year = $start_year + 3;
    for ($year = $start_year; $year < $end_year; $year++) {
      $current = new \DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year), $tz);
      $next_year = new \DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year + 1), $tz);

      while ($current < $next_year) {
        $entity = $this->scheduleStorage->create([
          'weekday' => $current->format('l'),
          'field_schedule_date' => $current->format('Y-m-d'),
          'created' => $now,
          'changed' => $now,
          'langcode' => 'en',
        ]);
        $entity->save();

        $current = $current->modify('+1 day');
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $is_initial_load = (bool) $form_state->get('is_initial_load');
    $this->loadSchedule($is_initial_load ? 0 : 1);
    $this->messenger()->addStatus($this->t('Three years of dates have been added.'));
  }

}
