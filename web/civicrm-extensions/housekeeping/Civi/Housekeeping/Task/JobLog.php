<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the jobLog option of core's Job.cleanup.
 *
 * Retention is not configurable here: CRM_Core_BAO_Job::cleanup() hardcodes "keep the most recent
 * 1000 rows and anything from the last 30 days".
 */
class JobLog extends AbstractCleanupTask {

  public static function getName(): string {
    return 'jobLog';
  }

  public static function getTitle(): string {
    return E::ts('Scheduled job log');
  }

  public static function getDescription(): string {
    return E::ts("Scheduled job log, keeping the newest 1000 rows plus the last 30 days. Ports the jobLog option of core's Job.cleanup.");
  }

  public static function getType(): string {
    return 'table';
  }

  public static function getPolicy(): string {
    return 'DeleteOld';
  }

  public function run(bool $dryRun): array {
    $count = (int) \CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_job_log');
    if ($dryRun) {
      return $this->result(0, 0, "civicrm_job_log holds {$count} rows; core keeps the newest 1000 plus the last 30 days");
    }
    \CRM_Core_BAO_Job::cleanup();
    $remaining = (int) \CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_job_log');
    return $this->result(max(0, $count - $remaining));
  }

}
