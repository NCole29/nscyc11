<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractLogDirFileTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Delete rotated CiviCRM log files.
 *
 * CRM_Core_Error::generateLogFileName() renames the log when it passes CIVICRM_LOG_ROTATESIZE or
 * rolls into a new month, but nothing ever deletes the renamed files.
 */
class LogFiles extends AbstractLogDirFileTask {

  public static function getName(): string {
    return 'logFiles';
  }

  public static function getTitle(): string {
    return E::ts('Rotated log files');
  }

  public static function getDescription(): string {
    return E::ts('Rotated CiviCRM log files. Core renames the log when it passes CIVICRM_LOG_ROTATESIZE or rolls into a new month, but never deletes the renamed files. The live log is never touched.');
  }

  public static function getType(): string {
    return 'logfile';
  }

  /**
   * CiviCRM.<domainID>.<optional prefix>.<hash>.log.<YmdHi>
   *
   * The live log has no numeric suffix so it can never match.
   */
  protected function getPattern(): string {
    return '/^CiviCRM\.\d+\..*\.log\.\d{12}$/';
  }

}
