<?php

namespace Drupal\club_leader\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Url;
use Drupal\user\EntityOwnerTrait;
use Drupal\user\UserInterface;
use Drupal\club_leader\ClubLeaderInterface;
use Drupal\club_leader\Utility\ClubLeaderCleanup;

/**
 * Defines the 'club_leader' entity.
 *
 * @ContentEntityType(
 *   id = "club_leader",
 *   label = @Translation("Club Leaders - Officers, Coordinators, Directors"),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "views_data" = "Drupal\club_leader\ClubLeaderViews",
 *     "form" = {
 *       "default" = "Drupal\club_leader\Form\ClubLeaderForm",
 *       "delete" = "Drupal\club_leader\Form\ClubLeaderDeleteForm",
 *     },
 *     "access" = "Drupal\club_leader\ClubLeaderAccessControlHandler",
 *   },
 *   base_table = "club_leader",
 *   admin_permission = "administer club leader",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *     "published" = "published",
 *   },
 *   links = {
 *     "edit-form" = "/admin/structure/club_leader/{club_leader}/edit",
 *     "delete-form" = "/admin/structure/club_leader/{club_leader}/delete",
 *   },
 *   field_ui_base_route = "club_leader.leader_settings",
 * )
 */
class ClubLeader extends ContentEntityBase implements ClubLeaderInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;
  use EntityPublishedTrait;

  /**
   * Temporary entity data.
   *
   * @var array
   */
  protected array $data = [];

  /**
   * Temporary original entity data.
   *
   * @var array
   */
  protected array $originalData = [];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['fid'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Feed ID'))
      ->setDescription(t('Unique ID for feeds import.'))
      ->setDisplayConfigurable('view', FALSE)
      ->setDisplayConfigurable('form', FALSE);

    // Leader - entity reference field with autocomplete form.
    $fields['leader'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Leader'))
       ->setDescription(t("Enter name and select from list.<br>By default, selection is limited to persons with roles in addition to 'authenticated user'. To limit to specific roles (e.g., members) edit the <a href=':url'>Club eligible leaders</a> view.", [
        ':url' => Url::fromRoute('entity.view.collection')->toString(),
      ]))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'views')
      ->setSetting('handler_settings', [
        'view' => [
          'view_name' => 'club_leaders_eligible',
          'display_name' => 'entity_reference',
          'arguments' => [],
        ],
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'settings' => [
          'match_operator' => 'CONTAINS',
          'match_limit' => 10,
          'size' => 60,
          'placeholder' => '',
        ],
        'weight' => -4,
      ])
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'entity_reference_label',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Leader name, saved or uploaded (via feed) as text.
    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Uploaded or edited name'))
      ->setDescription(t('Name: uploaded or autofilled.'))
      ->setSettings([
        'max_length' => 50,
      ])
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -3,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Club position taxonomy term.
    $fields['position'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Club position'))
      ->setDescription(t('Officer or coordinator position.'))
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler', 'views')
      ->setSetting('handler_settings', [
        'view' => [
          'view_name' => 'club_taxonomies',
          'display_name' => 'not_eliminated',
          'arguments' => [],
        ],
      ])
      ->setRequired(TRUE)
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'entity_reference_label',
        'weight' => 1,
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('view', TRUE)
      ->setDisplayConfigurable('form', TRUE);

    $fields['year'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Year'))
      ->setDescription(t('Year of start date.'))
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_integer',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('view', TRUE)
      ->setDisplayConfigurable('form', TRUE);

    // Owner field of the entity.
    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Submitted by'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'entity_reference_label',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', FALSE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));

    $fields += static::publishedBaseFieldDefinitions($entity_type);

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function getData() {
    return $this->data;
  }

  /**
   * {@inheritdoc}
   */
  public function setData(array $data) {
    $this->data = $data;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOriginalData() {
    return $this->originalData;
	}

  /**
   * {@inheritdoc}
   */
  public function setOriginalData(array $data) {
    $this->originalData = $data;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getRole($position) {
    if (empty($position)) {
      return NULL;
    }
    $term = $this->entityTypeManager()->getStorage('taxonomy_term')->load($position);
    if (!$term || !$term->hasField('field_website_role') || $term->get('field_website_role')->isEmpty()) {
      return NULL;
    }
    return $term->get('field_website_role')->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage) {
    parent::preSave($storage);

    // Fill Year from Start date.
    if ($this->hasField('field_start_date') && !$this->get('field_start_date')->isEmpty()) {
      $start_date = $this->get('field_start_date')->date;
      if ($start_date) {
        $this->set('year', (int) $start_date->format('Y'));
      }
    }

    // Auto fill name from the referenced Drupal user if name is empty.
    if (!$this->get('leader')->isEmpty() && $this->get('name')->isEmpty()) {
      $leader_entity = $this->get('leader')->entity;
      if ($leader_entity) {
        $this->set('name', mb_substr((string) $leader_entity->label(), 0, 50));
      }
    }

    // When editing an existing record and position changes, remove the old role
    // if it differs from the new role.
    if ($this->original) {
      $old_pos_id = $this->original->get('position')->target_id;
      $new_pos_id = $this->get('position')->target_id;
      $old_leader_id = $this->original->get('leader')->target_id;

      if ($old_pos_id !== $new_pos_id && !empty($old_leader_id)) {
        $orig_user = $this->entityTypeManager()->getStorage('user')->load($old_leader_id);
        $orig_role = $this->getRole($old_pos_id);
        $new_role = $this->getRole($new_pos_id);
																							  
        if ($orig_user instanceof UserInterface && !empty($orig_role) && $orig_role !== $new_role && $orig_user->hasRole($orig_role)) {
          $orig_user->removeRole($orig_role);
          $orig_user->save();
        }
      }
    }
  }

  
  /**
   * {@inheritdoc}
   */
  public function save() {
    $result = parent::save();

    $leader_id = $this->get('leader')->target_id;
    $position_id = $this->get('position')->target_id;

    if (!empty($leader_id) && !empty($position_id)) {
      $position_role = $this->getRole($position_id);
      $user = $this->entityTypeManager()->getStorage('user')->load($leader_id);

      if ($user instanceof UserInterface && !empty($position_role)) {
        $is_current = FALSE;
        if ($this->hasField('field_end_date') && !$this->get('field_end_date')->isEmpty()) {
          $end_date = $this->get('field_end_date')->date;
          if ($end_date) {
            $is_current = ($end_date->getTimestamp() >= strtotime('today midnight'));
          }
        }

        $role_changed = FALSE;
        if ($is_current && !$user->hasRole($position_role)) {
          $user->addRole($position_role);
          $role_changed = TRUE;
        }
        elseif (!$is_current && $user->hasRole($position_role)) {
          $user->removeRole($position_role);
          $role_changed = TRUE;
        }

        if ($role_changed) {
          $user->save();
        }
      }
    }

    return $result;
  }

}