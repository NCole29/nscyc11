<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the dbCache option of core's Job.cleanup, which defaults to off there too. This is a flush, not a purge - it rebuilds rather than deleting old data.
 */
class DbCache extends AbstractCleanupTask {

  public static function getName(): string {
    return 'dbCache';
  }

  public static function getTitle(): string {
    return E::ts('Database caches');
  }

  public static function getDescription(): string {
    return E::ts("Rebuilds database caches. A flush rather than a purge: nothing is old and deletable, it is discarded and rebuilt. Ports the dbCache option of core's Job.cleanup, which is off there too.");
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
      return $this->result(0, 0, 'Would run Civi::rebuild([tables])');
    }
    \Civi::rebuild(['tables' => TRUE])->execute();
    return $this->result();
  }

}
