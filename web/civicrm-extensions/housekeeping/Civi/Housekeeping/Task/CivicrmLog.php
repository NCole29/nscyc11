<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractSqlDeleteTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * The change log behind the contact Change Log tab, in civicrm_log. Off by default because the history is often wanted; it grows quickly on import heavy sites.
 */
class CivicrmLog extends AbstractSqlDeleteTask {

  public static function getName(): string {
    return 'civicrmLog';
  }

  public static function getTitle(): string {
    return E::ts('Contact change log');
  }

  public static function getDescription(): string {
    return E::ts('The change log behind the contact Change Log tab, in civicrm_log. Off by default because the history is often wanted; it grows quickly on import heavy sites.');
  }

  public static function getDefaultRetention(): ?string {
    return '-1 year';
  }

  public static function isEnabledByDefault(): bool {
    return FALSE;
  }

  protected function getTable(): string {
    return 'civicrm_log';
  }

  protected function getDateColumn(): string {
    return 'modified_date';
  }

}
