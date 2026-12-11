<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\Entity\ContentEntityConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Provides a form for deleting a club_route entity.
 *
 * @ingroup club_ride_tools
 */
class ClubRouteDeleteForm extends ContentEntityConfirmFormBase {

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('Are you sure you want to delete route %name?', [
      '%name' => $this->getEntity()->label(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('view.club_routes.admin');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Delete');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $entity = $this->getEntity();
    $entity->delete();

    $this->logger('club_ride_tools')->notice('@type: deleted %title.', [
      '@type' => $entity->getEntityTypeId(),
      '%title' => $entity->label(),
    ]);

    $form_state->setRedirect('view.club_routes.admin');
    parent::submitForm($form, $form_state);
  }

}
