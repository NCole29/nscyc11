<?php

declare(strict_types=1);

namespace Drupal\club\Plugin\WebformHandler;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @WebformHandler(
 *   id = "submission_limit",
 *   label = @Translation("Submission limit"),
 *   category = @Translation("Club"),
 *   description = @Translation("Set limit in node field. Webform status is changed to 'closed' on node."),
 * )
 */
class SubmissionLimit extends WebformHandlerBase {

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
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE): void {
    // Skip if this is an edit to an existing submission or a saved draft.
    if ($update || $webform_submission->isDraft()) {
      return;
    }

    $source_entity = $webform_submission->getSourceEntity();

    // Ensure the submission came from a node with the required fields.
    if (!$source_entity instanceof NodeInterface
      || !$source_entity->hasField('field_webform_limit')
      || !$source_entity->hasField('field_webform')
    ) {
      return;
    }

    $limit = (int) $source_entity->get('field_webform_limit')->value;
    if ($limit <= 0) {
      return;
    }
   
    // Count completed submissions for this webform and node.
     $count = $this->entityTypeManager
      ->getStorage('webform_submission')
      ->getQuery()
      ->condition('webform_id', $webform_submission->getWebform()->id())
      ->condition('entity_type', 'node')
      ->condition('entity_id', $source_entity->id())
      ->condition('in_draft', 0)
      ->accessCheck(FALSE)
      ->count()
      ->execute();

    // Close the form on the node if the limit is reached and it isn't already closed.
    if ($count >= $limit && $source_entity->get('field_webform')->status !== 'closed') {
      $source_entity->get('field_webform')->status = 'closed';
      $source_entity->save();
    }
  }
}
