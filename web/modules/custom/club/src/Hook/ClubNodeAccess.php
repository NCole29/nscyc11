<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for node access control.
 */
class ClubNodeAccess {

  /**
   * Implements hook_ENTITY_TYPE_access() for node entities.
   */
  #[Hook('node_access')]
  public function nodeAccess(NodeInterface $node, string $operation, AccountInterface $account): AccessResultInterface {
    // Only evaluate update and delete operations.
    if (!in_array($operation, ['update', 'delete'], TRUE)) {
      return AccessResult::neutral();
    }

    // Only apply to content types that have the ride leader field.
    if (!$node->hasField('field_ride_leader')) {
      return AccessResult::neutral();
    }

    // Cast target IDs to integers so strict comparison with $account->id() works.
    $raw_ids = array_column($node->get('field_ride_leader')->getValue(), 'target_id');
    $leader_ids = array_map('intval', $raw_ids);

    $is_ride_leader = AccessResult::allowedIf(in_array((int) $account->id(), $leader_ids, TRUE))
      ->cachePerUser()
      ->addCacheableDependency($node);

    $bundle = $node->bundle();

    return match ($operation) {
      'update' => AccessResult::allowedIfHasPermission($account, "edit own {$bundle} content")
        ->andIf($is_ride_leader),
      'delete' => AccessResult::allowedIfHasPermission($account, "delete own {$bundle} content")
        ->andIf($is_ride_leader),
    };
  }

}
