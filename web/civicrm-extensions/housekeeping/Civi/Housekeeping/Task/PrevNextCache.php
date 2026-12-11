<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractCoreCacheTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Ports the prevNext option of core's Job.cleanup.
 */
class PrevNextCache extends AbstractCoreCacheTask {

  public static function getName(): string {
    return 'prevNextCache';
  }

  public static function getTitle(): string {
    return E::ts('Search (prevnext) cache');
  }

  public static function getDescription(): string {
    return E::ts("The search (prevnext) cache. Ports the prevNext option of core's Job.cleanup.");
  }

  protected function getFlags(): array {
    return ['prevNext' => TRUE];
  }

}
