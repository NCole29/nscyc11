<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the memCache option of core's Job.cleanup, which defaults to off there too.
 */
class MemCache extends AbstractCleanupTask {

  public static function getName(): string {
    return 'memCache';
  }

  public static function getTitle(): string {
    return E::ts('System (memory) cache');
  }

  public static function getDescription(): string {
    return E::ts("Rebuilds the system cache. Ports the memCache option of core's Job.cleanup, which is off there too.");
  }

  public static function getType(): string {
    return 'cache';
  }

  public static function getPolicy(): string {
    return 'Flush';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
  }

  public function run(bool $dryRun): array {
    if ($dryRun) {
      return $this->result(0, 0, 'Would run Civi::rebuild([system])');
    }
    \Civi::rebuild(['system' => TRUE])->execute();
    return $this->result();
  }

}
