<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the tempFiles option of core's Job.cleanup.
 *
 * This empties the upload directory outright - CRM_Utils_File::cleanDir() has no age check - so it
 * will discard an import file that a user has uploaded but not yet processed.
 */
class TempFiles extends AbstractCleanupTask {

  public static function getName(): string {
    return 'tempFiles';
  }

  public static function getTitle(): string {
    return E::ts('Upload directory');
  }

  public static function getDescription(): string {
    return E::ts("Empties the upload directory. Ports the tempFiles option of core's Job.cleanup. There is no age check, so an import file a user has uploaded but not yet processed is discarded too.");
  }

  public static function getType(): string {
    return 'file';
  }

  public static function getPolicy(): string {
    return 'Truncate';
  }

  public function run(bool $dryRun): array {
    if ($dryRun) {
      return $this->result(0, 0, 'Would empty ' . \CRM_Core_Config::singleton()->uploadDir);
    }
    \CRM_Core_Config::singleton()->cleanup(2, FALSE);
    return $this->result();
  }

}
