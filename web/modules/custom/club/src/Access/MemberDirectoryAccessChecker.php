<?php

declare(strict_types=1);

namespace Drupal\club\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountInterface;

/**
 * Access checker for views.view.club_member_directory routes.
 */
class MemberDirectoryAccessChecker {

  public function __construct(
    protected Connection $database,
  ) {}

  /**
   * Checks whether the current account can view the member directory.
   */
  public function access(AccountInterface $account): AccessResultInterface {
    if ($account->isAnonymous()) {
      return AccessResult::forbidden('Anonymous users cannot view the member directory.')
        ->cachePerUser();
    }

    $contact_id = (int) $this->database->select('civicrm_uf_match', 'uf')
      ->fields('uf', ['contact_id'])
      ->condition('uf_id', (int) $account->id())
      ->execute()
      ->fetchField();

    if ($contact_id <= 0) {
      return AccessResult::forbidden('No linked CiviCRM contact found.')
        ->cachePerUser()
        ->addCacheTags(['civicrm_contact_list']);
    }

    $flag = $this->database->select('civicrm_value_contacts_6', 'cv')
      ->fields('cv', ['opt_out_of_member_directory_68'])
      ->condition('entity_id', $contact_id)
      ->execute()
      ->fetchField();

    // 1 = opted out; 0 / NULL / FALSE = included.
    //$is_opted_out = ($flag === '1');
    $is_opted_out = ($flag === '1');
 
    return AccessResult::allowedIf(!$is_opted_out)
      ->cachePerUser()
      ->addCacheTags(['club:contact:' . $contact_id]);
  }

}
