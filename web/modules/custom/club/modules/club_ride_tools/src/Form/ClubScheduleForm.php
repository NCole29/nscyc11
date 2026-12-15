<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form for assigning a ride leader to a club_schedule entity.
 *
 * @ingroup club_schedule
 */
class ClubScheduleForm extends FormBase {

  use AutowireTrait;

  /**
   * Constructs a ClubScheduleForm instance.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'schedule_date_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $sid = $this->getRequest()->query->get('sid');

    $form['intro_markup'] = [
      '#type' => 'html_tag',
      '#tag' => 'h3',
      '#value' => $this->t('Add ride leader to the schedule.'),
      '#weight' => -10,
    ];

    $form['schedule_id'] = [
      '#type' => 'hidden',
      '#value' => $sid,
    ];

    // If ride_leader is an entity reference (for example to user), adjust
    // #type and #target_type to match your field definition.
    $form['ride_leader'] = [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Ride leader'),
      '#target_type' => 'user',
      '#required' => FALSE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save schedule'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    $sid = $form_state->getValue('schedule_id');
    if (empty($sid)) {
      $form_state->setErrorByName('schedule_id', $this->t('No schedule date ID was provided in the URL.'));
      return;
    }

    if (!$this->entityTypeManager->getStorage('club_schedule')->load($sid)) {
      $form_state->setErrorByName('schedule_id', $this->t('The selected schedule date does not exist.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $storage = $this->entityTypeManager->getStorage('club_schedule');
    $sid = $form_state->getValue('schedule_id');

    if (empty($sid)) {
      $this->messenger()->addError($this->t('No date was selected.'));
      return;
    }

    $schedule_date = $storage->load($sid);
  
    if (!$schedule_date) {
      $this->messenger()->addError($this->t('The selected schedule date could not be loaded.'));
      return;
    }

    $leader = $form_state->getValue('ride_leader');
    if (is_array($leader) && isset($leader[0]['target_id'])) {
      $leader = $leader[0]['target_id'];
    }
    $schedule_date->set('ride_leader', $leader ?: NULL);

    if ($schedule_date->hasField('status') && $schedule_date->get('status')->isEmpty()) {
      $schedule_date->set('status', 1);
    }

    $schedule_date->save();

    $this->messenger()->addStatus($this->t('Saved schedule date %label.', [
      '%label' => $schedule_date->label() ?? (string) $schedule_date->id(),
    ]));

    $form_state->setRedirect('view.club_ride_schedule.ride_schedule');
  }

}
