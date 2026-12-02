<?php

namespace Drupal\club\Plugin\WebformHandler;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Drupal\webform\Entity\WebformSubmission;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @WebformHandler(
 *   id = "AddMailboxEmail",
 *   label = @Translation("Add Mailbox Email"),
 *   category = @Translation("Club"),
 *   description = @Translation("Use Taxonomy Term ID submitted in form to lookup mailbox email address."),
 * )
 */
class AddMailboxEmail extends WebformHandlerBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(WebformSubmissionInterface $webform_submission, $update = true) {
    $data = $webform_submission->getData();
    $mid = $data['to'];
    
    // Return if uid is empty.
    if ( empty($mid) ) {
      return;
    }

    // Get mailbox email from taxonomy.
     $term = $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->load($mid);

    if ($term instanceof TermInterface && $term->hasField('field_mailbox') && !$term->get('field_mailbox')->isEmpty()) {
      $email = $term->get('field_mailbox')->value;
      $webform_submission->setElementData('mailbox_email', $email);
    }
  }
}
