<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCoreCacheTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the session option of core's Job.cleanup.
 */
class Sessions extends AbstractCoreCacheTask {

  public static function getName(): string {
    return 'sessions';
  }

  public static function getTitle(): string {
    return E::ts('Expired sessions');
  }

  public static function getDescription(): string {
    return E::ts("Expired sessions. Ports the session option of core's Job.cleanup.");
  }

  protected function getFlags(): array {
    return ['session' => TRUE];
  }

}
