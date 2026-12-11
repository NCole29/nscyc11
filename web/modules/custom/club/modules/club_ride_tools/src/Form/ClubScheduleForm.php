<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for club_schedule entity add and edit forms.
 *
 * @ingroup club_schedule
 */
class ClubScheduleForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildForm($form, $form_state);
    $form['intro_markup'] = [
      '#type' => 'html_tag',
      '#tag' => 'h3',
      '#value' => $this->t('Add ride leader to the schedule.'),
      '#weight' => -10,
    ];

    if (isset($form['field_schedule_date'])) {
      $form['field_schedule_date']['#disabled'] = TRUE;
    }

    if (isset($form['weekday'])) {
      $form['weekday']['#access'] = FALSE;
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $entity = $this->getEntity();
    $status = $entity->save();

    $this->messenger()->addStatus($this->t('Saved schedule date %label.', [
      '%label' => $entity->label(),
    ]));

    return $status;
  }

}
