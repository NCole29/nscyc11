<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCleanupTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the tplCache option of core's Job.cleanup, which defaults to off there too.
 */
class TplCache extends AbstractCleanupTask {

  public static function getName(): string {
    return 'tplCache';
  }

  public static function getTitle(): string {
    return E::ts('Compiled templates (templates_c)');
  }

  public static function getDescription(): string {
    return E::ts("Empties templates_c. Every compiled template is rebuilt on the next page load, so this is worth running occasionally rather than daily. Ports the tplCache option of core's Job.cleanup, which is off there too.");
  }

  public static function getType(): string {
    return 'file';
  }

  public static function getPolicy(): string {
    return 'Truncate';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
  }

  public function run(bool $dryRun): array {
    if ($dryRun) {
      return $this->result(0, 0, 'Would empty ' . \CRM_Core_Config::singleton()->templateCompileDir);
    }
    \CRM_Core_Config::singleton()->cleanup(1, FALSE);
    return $this->result();
  }

}
