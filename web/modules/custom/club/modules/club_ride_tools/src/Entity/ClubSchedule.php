<?php

namespace Drupal\club_ride_tools\Entity;

use Drupal\club_ride_tools\ClubInterface;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityPublishedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\user\EntityOwnerTrait;


/**
 * Defines the 'club_schedule' entity type.
 * The schedule date is managed via configurable field storage rather than a
 * base field so Views date/year filtering works as expected.
 *
 * @ContentEntityType(
 *   id = "club_schedule",
 *   label = "Club Schedule dates",
 *   base_table = "club_schedule",
 *   entity_keys = {
 *     "id" = "schedule_id",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *     "published" = "published",
 *   },
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\club_ride_tools\ClubScheduleListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "form" = {
 *       "default" = "Drupal\club_ride_tools\Form\ClubScheduleForm",
 *     },
 *     "access" = "Drupal\club_ride_tools\ClubScheduleAccessControlHandler",
 *   },
 *   admin_permission = "administer Club ride schedule",
 *   links = {
 *     "canonical" = "/admin/structure/club_schedule/{club_schedule}",
 *     "edit-form" = "/admin/structure/club_schedule/{club_schedule}/edit",
 *     "collection" = "/admin/structure/club_schedule/list"
 *   },
 *   field_ui_base_route = "club_ride_tools.schedule_settings",
 * )
  */
class ClubSchedule extends ContentEntityBase implements ClubInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;
  use EntityPublishedTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['schedule_id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('ID'))
      ->setDescription(t('The ID of the schedule date entity.'))
      ->setReadOnly(TRUE);

    // Standard field, unique.
    $fields['uuid'] = BaseFieldDefinition::create('uuid')
      ->setLabel(t('UUID'))
      ->setDescription(t('The UUID of the schedule entity.'))
      ->setReadOnly(TRUE);

    $fields['weekday'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Weekday'))
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => 3,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ride_leader'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Ride leader'))
      ->setDescription(t('Enter name and select from list of ride leaders.'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setSetting('handler_settings', [
        'include_anonymous' => FALSE,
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

    $fields['langcode'] = BaseFieldDefinition::create('language')
      ->setLabel(t('Language code'))
      ->setDescription(t('The language code.'));
    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));

    $fields += static::ownerBaseFieldDefinitions($entity_type);
    //$fields += static::publishedBaseFieldDefinitions($entity_type);

    $fields['published'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Published'))
      ->setDefaultValue(TRUE);

    return $fields;
  }

}
