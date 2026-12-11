<?php

namespace Drupal\club_ride_tools;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Access controller for the club_schedule entity.
 */
class ClubScheduleAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account) {
    $admin_permission = $this->entityType->getAdminPermission();
    if (is_string($admin_permission) && $admin_permission !== '' && $account->hasPermission($admin_permission)) {
      return AccessResult::allowed()->cachePerPermissions();
    } 

    return match ($operation) {
      'view' => AccessResult::allowedIfHasPermission($account, 'view club_schedule entity'),
      'update' => AccessResult::allowedIfHasPermission($account, 'edit club_schedule entity'),
      'delete' => AccessResult::allowedIfHasPermission($account, 'delete club_schedule entity'),
      default => AccessResult::neutral(),
    };
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL) {
    $admin_permission = $this->entityType->getAdminPermission();
    if (is_string($admin_permission) && $admin_permission !== '' && $account->hasPermission($admin_permission)) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    return AccessResult::allowedIfHasPermission($account, 'add club_schedule entity');
  }

}
