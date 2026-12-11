<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Rotate a stale live log file.
 */
class LiveLogFile extends AbstractCleanupTask {

  /**
   * CiviCRM.<domainID>.<optional prefix>.<hash>.log - no rotation suffix, so this is the live file.
   */
  private const LIVE_LOG_PATTERN = '/^CiviCRM\.\d+\..*\.log$/';

  public static function getName(): string {
    return 'liveLogFile';
  }

  public static function getTitle(): string {
    return E::ts('Stale live log file');
  }

  public static function getDescription(): string {
    return E::ts('Rotates the log file currently being written to when nothing has been written to it for longer than the retention. Core only rotates on write, so a quiet site can keep the same log file indefinitely. The rotated file is then removed by the rotated log files task once it is old enough.');
  }

  public static function getType(): string {
    return 'logfile';
  }

  public static function getPolicy(): string {
    return 'Rotate';
  }

  public static function getDefaultRetention(): ?string {
    return '-1 month';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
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
      $path = $logDir . $file;
      if (!preg_match(self::LIVE_LOG_PATTERN, $file) || !is_file($path) || filemtime($path) >= $cutoff) {
        continue;
      }
      $size = (int) filesize($path);
      if (!$dryRun) {
        // Same naming as CRM_Core_Error::generateLogFileName(), so the rotated log files task
        // recognises the result.
        if (!is_writable($path) || !@rename($path, $path . '.' . date('YmdHi'))) {
          $errors++;
          \Civi::log('housekeeping')->error('Cleanup: could not rotate log file ' . $path);
          continue;
        }
      }
      $count++;
      $bytes += $size;
      $items[] = $file;
    }

    $note = $errors ? "Could not rotate {$errors} file(s), see log" : '';
    return $this->result($count, $bytes, $note, $items);
  }

}
