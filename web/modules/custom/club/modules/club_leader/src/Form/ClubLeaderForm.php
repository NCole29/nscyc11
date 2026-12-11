<?php

namespace Drupal\club_leader\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for the club_leader entity edit forms.
 *
 * @ingroup club
 */
class ClubLeaderForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    /* @var $entity \Drupal\club_leader\Entity\ClubLeader */
    $form = parent::buildForm($form, $form_state);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    $leader = $form_state->getValue('leader');
    $name = trim((string) ($form_state->getValue(['name', 0, 'value']) ?? ''));

    if (empty($leader[0]['target_id']) && $name === '') {
      $form_state->setErrorByName('leader', $this->t('Either select a Leader user or enter a Name.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $status = parent::save($form, $form_state);
    $entity = $this->getEntity();
    $label = $entity->get('name')->value ?? $entity->label();

    if ($status === SAVED_NEW) {
      $this->messenger()->addStatus($this->t('Created the %label Club leader.', [
        '%label' => $label,
      ]));
    }
    else {
      $this->messenger()->addStatus($this->t('Saved the %label Club leader.', [
        '%label' => $label,
      ]));
    }

    $this->logger('club')->notice('@type: saved %title.', [
      '@type' => $entity->bundle(),
      '%title' => $label,
    ]);

    $form_state->setRedirect('view.club_leaders.edit');
    return $status;
  }
  
}
