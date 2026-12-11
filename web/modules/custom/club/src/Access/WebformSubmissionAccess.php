<?php

declare(strict_types=1);

namespace Drupal\club\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Checks access to Webform submissions and CiviCRM contributions per node.
 */
class WebformSubmissionAccess implements AccessInterface {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Grants access based on permission or user reference fields on the node.
   *
   * Maps `view.civicrm_contributions.contributions_per_node` to
   * `field_webform_results` and `entity.node.webform.results_submissions` to
   * `field_ride_leader`.
   *
   *  @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account being checked for access.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function access(RouteMatchInterface $route_match, AccountInterface $account): AccessResultInterface {
    $route = $route_match->getRouteName();

    $submissions = [
      'entity.node.webform.results_submissions',
      'view.civicrm_contributions.contributions_per_node',
    ];

    if (!in_array($route, $submissions, TRUE)) {
      return AccessResult::neutral()->addCacheContexts(['route']);
    }

    $node = $route_match->getParameter('node');
    if (is_numeric($node)) {
      $node = $this->entityTypeManager->getStorage('node')->load($node);
    }

    if (!$node instanceof NodeInterface) {
      return AccessResult::forbidden()->addCacheContexts(['route']);
    }

    $permission_access = AccessResult::allowedIfHasPermission($account, 'View webform submissions for any node');
    if ($permission_access->isAllowed()) {
      return $permission_access;
    }

    $field_name = match ($route) {
      'view.civicrm_contributions.contributions_per_node' => 'field_webform_results',
      'entity.node.webform.results_submissions' => 'field_ride_leader',
      default => NULL,
    };

    if (!$field_name || !$node->hasField($field_name) || $account->isAnonymous()) {
      return AccessResult::forbidden()
        ->cachePerUser()
        ->addCacheContexts(['route'])
        ->addCacheableDependency($node)
        ->orIf($permission_access);
    }

    $allowed_users = array_column($node->get($field_name)->getValue(), 'target_id');
    $is_allowed = in_array((int) $account->id(), array_map('intval', $allowed_users), TRUE);

    return AccessResult::allowedIf($is_allowed)
      ->cachePerUser()
      ->addCacheContexts(['route'])
      ->addCacheableDependency($node)
      ->orIf($permission_access);
  }
  
}