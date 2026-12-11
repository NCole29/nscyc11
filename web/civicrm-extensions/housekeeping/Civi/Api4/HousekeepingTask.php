<?php
declare(strict_types = 1);

namespace Civi\Api4;

/**
 * HousekeepingTask entity.
 *
 * Provided by the housekeeping extension.
 *
 * @package Civi\Api4
 */
class HousekeepingTask extends Generic\DAOEntity {

  /**
   * Run the housekeeping tasks.
   *
   * @param bool $checkPermissions
   * @return Action\HousekeepingTask\Run
   */
  public static function run($checkPermissions = TRUE) {
    return (new Action\HousekeepingTask\Run(__CLASS__, __FUNCTION__))
      ->setCheckPermissions($checkPermissions);
  }

  /**
   * Drop Detailed Logging tables whose table no longer exists.
   *
   * @param bool $checkPermissions
   * @return Action\HousekeepingTask\DropOrphanedLogTables
   */
  public static function dropOrphanedLogTables($checkPermissions = TRUE) {
    return (new Action\HousekeepingTask\DropOrphanedLogTables(__CLASS__, __FUNCTION__))
      ->setCheckPermissions($checkPermissions);
  }

  public static function permissions() {
    return ['dropOrphanedLogTables' => ['administer CiviCRM']] + parent::permissions();
  }

}
