<?php

namespace Civi\Housekeeping;

/**
 * Base for the tasks that delegate to CRM_Core_BAO_Cache::cleanup().
 *
 * That method has a 1-in-757 chance of escalating to "clean everything" regardless of the flags
 * passed. We call it anyway rather than reimplementing it, so behaviour stays identical to core's
 * Job.cleanup - but it does mean a task can occasionally report work it did not ask for.
 */
abstract class AbstractCoreCacheTask extends AbstractCleanupTask {

  /**
   * @return array{session: bool, table: bool, prevNext: bool, expired: bool}
   */
  abstract protected function getFlags(): array;

  public static function getType(): string {
    return 'cache';
  }

  public static function getPolicy(): string {
    return 'Truncate';
  }

  public function run(bool $dryRun): array {
    $flags = $this->getFlags() + ['session' => FALSE, 'table' => FALSE, 'prevNext' => FALSE, 'expired' => FALSE];
    if ($dryRun) {
      return $this->result(0, 0, 'Would run CRM_Core_BAO_Cache::cleanup(' . implode(', ', array_keys(array_filter($flags))) . ')');
    }
    \CRM_Core_BAO_Cache::cleanup($flags['session'], $flags['table'], $flags['prevNext'], $flags['expired']);
    return $this->result();
  }

}
