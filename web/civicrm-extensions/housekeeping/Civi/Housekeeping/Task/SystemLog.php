<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractSqlDeleteTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Every incoming payment notification and other system events, recorded in civicrm_system_log. Nothing in core ever removes them.
 */
class SystemLog extends AbstractSqlDeleteTask {

  public static function getName(): string {
    return 'systemLog';
  }

  public static function getTitle(): string {
    return E::ts('System log');
  }

  public static function getDescription(): string {
    return E::ts('Every incoming payment notification and other system events, recorded in civicrm_system_log. Nothing in core ever removes them.');
  }

  public static function getDefaultRetention(): ?string {
    return '-1 year';
  }

  public static function isEnabledByDefault(): bool {
    return TRUE;
  }

  protected function getTable(): string {
    return 'civicrm_system_log';
  }

  protected function getDateColumn(): string {
    return 'timestamp';
  }

}
