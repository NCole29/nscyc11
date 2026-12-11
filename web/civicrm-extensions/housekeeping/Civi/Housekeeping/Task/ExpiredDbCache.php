<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCoreCacheTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the expiredDbCache option of core's Job.cleanup.
 */
class ExpiredDbCache extends AbstractCoreCacheTask {

  public static function getName(): string {
    return 'expiredDbCache';
  }

  public static function getTitle(): string {
    return E::ts('Expired database cache');
  }

  public static function getDescription(): string {
    return E::ts("Expired database cache entries. Ports the expiredDbCache option of core's Job.cleanup.");
  }

  protected function getFlags(): array {
    return ['expired' => TRUE];
  }

}
