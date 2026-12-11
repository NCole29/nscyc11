<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCoreCacheTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the tempTables option of core's Job.cleanup. Drops civicrm_tmp_* tables older than 2 days.
 */
class TempTables extends AbstractCoreCacheTask {

  public static function getName(): string {
    return 'tempTables';
  }

  public static function getTitle(): string {
    return E::ts('Temporary tables');
  }

  public static function getDescription(): string {
    return E::ts("Temporary tables older than 2 days. Ports the tempTables option of core's Job.cleanup.");
  }

  protected function getFlags(): array {
    return ['table' => TRUE];
  }

}
