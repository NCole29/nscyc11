<?php

declare(strict_types=1);

namespace Drupal\club\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the 'club_registration' entity type.
 *
 * @ContentEntityType(
 *   id = "club_registration",
 *   label = @Translation("Club Free-event Registrations"),
 *   description = @Translation("Storage for Webform registrations not stored in CiviCRM."),
 *   base_table = "club_registration",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "owner" = "submitted_by",
 *   },
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "views_data" = "Drupal\club\ClubRegistrationViews",
 *   },
 * )
 */
class ClubRegistration extends ContentEntityBase implements EntityOwnerInterface, EntityChangedInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    // Provides 'id' and 'uuid' from entity_keys.
    $fields = parent::baseFieldDefinitions($entity_type);

    // Provides 'submitted_by' based on the 'owner' entity_key,
    // defaulting to the current user on creation.
    $fields += static::ownerBaseFieldDefinitions($entity_type);
    $fields['submitted_by']
      ->setLabel(new TranslatableMarkup('Submitted by'))
      ->setDescription(new TranslatableMarkup('The user who submitted the registration.'));

    $fields['first_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('First name'))
      ->setSettings([
        'max_length' => 255,
        'text_processing' => 0,
      ]);

    $fields['last_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Last name'))
      ->setSettings([
        'max_length' => 255,
        'text_processing' => 0,
      ]);

    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Email'));

    $fields['nid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Node ID'))
      ->setDescription(new TranslatableMarkup('The source node where the webform was submitted.'))
      ->setSetting('target_type', 'node');

    $fields['event'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Event'))
      ->setSettings([
        'max_length' => 255,
        'text_processing' => 0,
      ]);

    // Event Date (ISO 8601 storage format: Y-m-d\TH:i:s).
    $fields['event_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Event Date'))
      ->setDescription(new TranslatableMarkup('The date and time of the event.'))
      ->setSetting('datetime_type', 'datetime');

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'))
      ->setDescription(new TranslatableMarkup('The time that the registration was recorded.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'))
      ->setDescription(new TranslatableMarkup('The time that the registration was last updated.'));

    return $fields;
  }

}
