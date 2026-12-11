<?php

namespace Civi\Housekeeping;

/**
 * Base for tasks that delete files CiviCRM writes into the log directory and never removes.
 */
abstract class AbstractLogDirFileTask extends AbstractCleanupTask {

  /**
   * Regex matching the filenames this task owns. It must not match the live log file, the
   * .htaccess, or files belonging to another task.
   */
  abstract protected function getPattern(): string;

  public static function getType(): string {
    return 'file';
  }

  public static function getPolicy(): string {
    return 'DeleteOld';
  }

  /**
   * Seeds the task's retention when its record is first created. After that the record owns it.
   */
  public static function getDefaultRetention(): ?string {
    return '-3 month';
  }

  public function run(bool $dryRun): array {
    if ($this->isDisabled()) {
      return $this->result(0, 0, 'Disabled');
    }
    $cutoff = $this->getCutoffTimestamp();
    $logDir = \Civi::paths()->getPath('[civicrm.log]/');
    if (!is_dir($logDir)) {
      return $this->result(0, 0, 'Log directory not found: ' . $logDir);
    }

    $count = $bytes = $errors = 0;
    $items = [];
    foreach (scandir($logDir) ?: [] as $file) {
      if (!preg_match($this->getPattern(), $file)) {
        continue;
      }
      $path = $logDir . $file;
      if (!is_file($path) || filemtime($path) >= $cutoff) {
        continue;
      }
      $size = (int) filesize($path);
      if (!$dryRun) {
        if (!is_writable($path) || !@unlink($path)) {
          $errors++;
          \Civi::log('housekeeping')->error('Cleanup: could not delete ' . $path);
          continue;
        }
      }
      $count++;
      $bytes += $size;
      $items[] = $file;
    }

    $note = $errors ? "Could not delete {$errors} file(s), see log" : '';
    return $this->result($count, $bytes, $note, $items);
  }

}
