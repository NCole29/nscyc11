<?php

declare(strict_types=1);

namespace Drupal\club\Plugin\WebformHandler;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\user\UserInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * @WebformHandler(
 *   id = "add_user_email",
 *   label = @Translation("Add User Email"),
 *   category = @Translation("Club"),
 *   description = @Translation("Use UID submitted in form to lookup user email address for contact form."),
 * )
 */
class AddUserEmail extends WebformHandlerBase {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(WebformSubmissionInterface $webform_submission): void {
    $username = $webform_submission->getElementData('recipient');
    if (!is_string($username) || trim($username) === '') {
      return;
    }

    $user_storage = $this->entityTypeManager->getStorage('user');
    $uids = $user_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('name', trim($username))
      ->condition('status', 1)
      ->range(0, 1)
      ->execute();

    if (empty($uids)) {
      return;
    }

    $uid = reset($uids);
    $user = $user_storage->load($uid);
    if (!$user instanceof UserInterface || !$user->isActive()) {
      return;
    }

    $email = $user->getEmail();
    if ($email !== NULL && $email !== '') {
      $webform_submission->setElementData('recipient_email', $email);
    }

  }
}
