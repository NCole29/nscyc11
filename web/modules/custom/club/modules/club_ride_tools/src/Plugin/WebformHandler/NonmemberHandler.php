<?php

namespace Drupal\club_ride_tools\Plugin\WebformHandler;

use Civi\Api4\Activity;
use Civi\Api4\EntityTag;
use Civi\Api4\Contact;
use Civi\Api4\Email;
use Civi\Api4\Tag;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates a CiviCRM Activity for each row in a repeatable composite field.
 *
 * @WebformHandler(
 *   id = "nonmember_handler",
 *   label = @Translation("Nonmember Composite Processor"),
 *   category = @Translation("CiviCRM"),
 *   description = @Translation("Creates CiviCRM Activities for each nonmember, and a Contact if needed."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 * )
 */
class NonmemberHandler extends WebformHandlerBase {

  /**
   * The CiviCRM service.
   *
   * @var \Drupal\civicrm\Civicrm
   */
  protected $civicrm;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->civicrm = $container->get('civicrm');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE) {
    // Only process new submissions to avoid duplicate activities on edits.
    if ($update) {
      return;
    }

    $this->civicrm->initialize();
    $data = $webform_submission->getData();

    $riders = $data['riders'] ?? [];
    $ride_name = trim((string) ($data['ride'] ?? ''));
    $ride_date = trim((string) ($data['date'] ?? ''));

    if (empty($riders) || !is_array($riders)) {
      return;
    }

    $owner_id = (int) $webform_submission->getOwnerId();
    $submitted_by = $owner_id > 0
      ? (int) \CRM_Core_BAO_UFMatch::getContactId($owner_id)
      : 0;

    $timestamp = $ride_date !== '' ? strtotime($ride_date) : FALSE;
    $activity_date_time = date('Y-m-d H:i:s', $timestamp ?: time());

    $tag_id = $this->getTagId('Nonmember rider');

    foreach ($riders as $rider) {
      if (!is_array($rider)) {
        continue;
      }

      $first_name = trim((string) ($rider['first_name'] ?? ''));
      $last_name = trim((string) ($rider['last_name'] ?? ''));
      $email = trim((string) ($rider['email'] ?? ''));

      if ($email === '' && $first_name === '' && $last_name === '') {
        continue;
      }

      // Find existing contact by email or create a new Individual.
      $contact_id = $this->findOrCreateContact($first_name, $last_name, $email);
      if (!$contact_id) {
        continue;
      }

      if ($tag_id) {
        $this->ensureContactTagged($contact_id, $tag_id);
      }

      // Ensure source_contact_id is always a valid existing Contact ID.
      $source_contact_id = $submitted_by > 0 ? $submitted_by : $contact_id;

      // Create the CiviCRM Activity for this rider.
      Activity::create(FALSE)
        ->addValue('activity_type_id:name', 'Attended ride as non-member') 
        ->addValue('subject', $ride_name)
        ->addValue('activity_date_time', $activity_date_time)
        ->addValue('status_id:name', 'Completed')
        ->addValue('target_contact_id', [$contact_id])
        ->addValue('source_contact_id', $source_contact_id)
        ->execute();
    }
  }

  /**
   * Looks up a contact by email or creates a new Individual contact.
   */
  protected function findOrCreateContact(string $first_name, string $last_name, string $email): ?int {
    if ($email !== '') {
      $existing_email = Email::get(FALSE)
        ->addSelect('contact_id')
        ->addWhere('email', '=', $email)
        ->addWhere('contact_id.is_deleted', '=', FALSE)
        ->setLimit(1)
        ->execute()
        ->first();

      if (!empty($existing_email['contact_id'])) {
        return (int) $existing_email['contact_id'];
      }
    }

    $created = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', $first_name)
      ->addValue('last_name', $last_name)
      ->execute()
      ->first();

    $contact_id = !empty($created['id']) ? (int) $created['id'] : NULL;

    if ($contact_id && $email !== '') {
      Email::create(FALSE)
        ->addValue('contact_id', $contact_id)
        ->addValue('email', $email)
        ->addValue('is_primary', TRUE)
        ->execute();
    }

    return $contact_id;
  }

  /**
   * Gets a CiviCRM Tag ID by name.
   */
  public function getTagId(string $tag_name): ?int {
    $tag = Tag::get(FALSE)
      ->addSelect('id')
      ->addWhere('name', '=', $tag_name)
      ->setLimit(1)
      ->execute()
      ->first();

    return !empty($tag['id']) ? (int) $tag['id'] : NULL;
  }

   /**
   * Tags a contact if the tag is not already present.
   */
  protected function ensureContactTagged(int $contact_id, int $tag_id): void {
    $existing = EntityTag::get(FALSE)
      ->addSelect('id')
      ->addWhere('entity_table', '=', 'civicrm_contact')
      ->addWhere('entity_id', '=', $contact_id)
      ->addWhere('tag_id', '=', $tag_id)
      ->setLimit(1)
      ->execute()
      ->first();

    if (!empty($existing['id'])) {
      return;
    }

    EntityTag::create(FALSE)
      ->addValue('entity_table', 'civicrm_contact')
      ->addValue('entity_id', $contact_id)
      ->addValue('tag_id', $tag_id)
      ->execute();
  }

}
