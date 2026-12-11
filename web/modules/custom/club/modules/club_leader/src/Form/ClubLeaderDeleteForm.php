<?php

namespace Drupal\club_leader\Form;

use Drupal\Core\Entity\ContentEntityConfirmFormBase;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a form for deleting a club_leader entity.
 *
 * @ingroup club
 */
class ClubLeaderDeleteForm extends ContentEntityConfirmFormBase {

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a ClubLeaderDeleteForm object.
   *
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $entity_type_bundle_info
   *   The entity type bundle service.
   * @param \Drupal\Component\Datetime\TimeInterface|null $time
   *   The time service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager service.
   */
  public function __construct(
    EntityRepositoryInterface $entity_repository,
    EntityTypeBundleInfoInterface $entity_type_bundle_info,
    $time,
    EntityTypeManagerInterface $entity_type_manager,
  ) {
    parent::__construct($entity_repository, $entity_type_bundle_info, $time);
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity.repository'),
      $container->get('entity_type.bundle.info'),
      $container->has('datetime.time') ? $container->get('datetime.time') : NULL,
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    $name = $this->entity->get('name')->value ?? $this->entity->label();
    return $this->t('Are you sure you want to delete entity %name?', ['%name' => $name]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return new Url('entity.club_leader.collection');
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
    /** @var \Drupal\club_leader\ClubLeaderInterface $entity */
    $entity = $this->getEntity();
    $label = $entity->get('name')->value ?? $entity->label();

    $leader_id = $entity->get('leader')->target_id;
    $position_id = $entity->get('position')->target_id;

    if (!empty($leader_id) && !empty($position_id)) {
      $user = $this->entityTypeManager->getStorage('user')->load($leader_id);
      $position = $this->entityTypeManager->getStorage('taxonomy_term')->load($position_id);

    if (
        $user instanceof UserInterface
        && $position instanceof TermInterface
        && $position->hasField('field_website_role')
        && !$position->get('field_website_role')->isEmpty()
      ) {
        $position_role = $position->get('field_website_role')->target_id;
        if (!empty($position_role) && $user->hasRole($position_role)) {
          $user->removeRole($position_role);
          $user->save();
        }
      }
    }

    $entity->delete();

    $this->messenger()->addStatus($this->t('The Club leader %label has been deleted.', [
      '%label' => $label,
    ]));

    $this->logger('club')->notice('@type: deleted %title.', [
        '@type' => $entity->bundle(),
        '%title' => $label,
      ]);

    $form_state->setRedirect('view.club_leaders.edit');
  }
}
