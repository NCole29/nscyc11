<?php

namespace Drupal\club\Plugin\WebformHandler;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\node\NodeInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @WebformHandler(
 *   id = "save_club_registration",
 *   label = @Translation("Save Free event registration"),
 *   category = @Translation("Club"),
 *   description = @Translation("Save free event registrations (no CiviCRM data) to a custom registration entity."),
 * )
 */
class SaveClubRegistration extends WebformHandlerBase {

  protected EntityTypeManagerInterface $registrationEntityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->registrationEntityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE): void {
    // Avoid duplicate records on edits and ignore incomplete drafts.
    if ($webform_submission->isDraft()) { 
      return;
    }

    $storage = $this->registrationEntityTypeManager->getStorage('club_registration');
    $data = $webform_submission->getData();
    $source_entity = $webform_submission->getSourceEntity();

    $nid = NULL;
    $node_title = '';
    $event_date = NULL;
    $storage_tz = new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE);

    if ($source_entity instanceof NodeInterface) {
      $nid = $source_entity->id();
      $node_title = $source_entity->getTitle();

      if ($source_entity->hasField('field_date') && !$source_entity->get('field_date')->isEmpty()) {
        $field_item = $source_entity->get('field_date')->first();
        $raw_value = $field_item->get('value')?->getValue();

        if ($raw_value !== NULL && $raw_value !== '') {
          if (is_numeric($raw_value)) {
            $date = DrupalDateTime::createFromTimestamp((int) $raw_value, $storage_tz);
            $event_date = $date->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
          }
          else {
            $event_date = (string) $raw_value;
          }
        }
      }
    }

    // Fallback: Check if 'event_date' was submitted directly in the Webform.
    if (empty($event_date) && !empty($data['event_date'])) {
      try {
        $date = new DrupalDateTime($data['event_date']);
        $date->setTimezone($storage_tz);
        $event_date = $date->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
      }
      catch (\Exception $e) {
        $this->getLogger('club')->warning('Invalid event_date "@date" in submission @sid.', [
          '@date' => $data['event_date'],
          '@sid' => $webform_submission->id(),
        ]);
      }
    }

    // Match registrant email to a user account (may differ from submitted_by).
    $registrant_uid = NULL;
    $email = trim((string) ($data['email'] ?? ''));
    $owner = $webform_submission->getOwner();

    if ($email !== '') {
      if ($owner && strcasecmp($email, (string) $owner->getEmail()) === 0) {
        $registrant_uid = $owner->id();
      }
      else {
        // Get user_id for registrant.
        $users = $this->registrationEntityTypeManager->getStorage('user')->loadByProperties(['mail' => $email]);
        if ($users) {
          $registrant_uid = reset($users)->id();
        }
      }
    }

    // Create and save the custom entity record.
    try {
      $record = $storage->create([
        'submitted_by' => $webform_submission->getOwnerId(),
        'uid' => $registrant_uid,
        'first_name' => trim((string) ($data['first_name'] ?? '')),
        'last_name' => trim((string) ($data['last_name'] ?? '')),
        'email' => $email,
        'email' => $email,
        'nid' => $nid,
        'event' => $node_title,
        'event_date' => $event_date,
      ]);
      $record->save();
     }
    catch (\Throwable $e) {
      $this->getLogger('club')->error('Failed saving club_registration for submission @sid: @message', [
        '@sid' => $webform_submission->id(),
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }  
  }

}
