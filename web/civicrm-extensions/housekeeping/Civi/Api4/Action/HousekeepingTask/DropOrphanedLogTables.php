<?php

namespace Civi\Api4\Action\HousekeepingTask;

use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use Civi\Housekeeping\Task\DetailedLogging;

/**
 * Drop Detailed Logging tables whose table no longer exists.
 *
 * CiviCRM keeps a log table after its extension is uninstalled or its custom field group deleted.
 * Dropping one destroys that history for good, so back it up first if it may be needed.
 */
class DropOrphanedLogTables extends AbstractAction {

  /**
   * Log tables to drop, eg. ['log_civicrm_value_example_1']. Leave empty to drop every orphaned one.
   *
   * Naming a table that is not an orphaned log table is an error, and nothing is dropped.
   *
   * @var array
   */
  protected array $tables = [];

  public function _run(Result $result) {
    foreach (DetailedLogging::dropOrphanedTables($this->tables) as $table) {
      $result[] = ['table' => $table];
      \Civi::log('housekeeping')->info('Dropped orphaned Detailed Logging table ' . $table);
    }
  }

}
