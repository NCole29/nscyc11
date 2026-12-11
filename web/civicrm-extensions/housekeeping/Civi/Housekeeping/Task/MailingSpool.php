<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractSqlDeleteTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Copies of outbound mail retained in civicrm_mailing_spool by sites that spool their mail. Nothing in core removes them.
 */
class MailingSpool extends AbstractSqlDeleteTask {

  public static function getName(): string {
    return 'mailingSpool';
  }

  public static function getTitle(): string {
    return E::ts('Mailing spool');
  }

  public static function getDescription(): string {
    return E::ts('Copies of outbound mail retained in civicrm_mailing_spool by sites that spool their mail. Nothing in core removes them.');
  }

  public static function getDefaultRetention(): ?string {
    return '-1 month';
  }

  public static function isEnabledByDefault(): bool {
    return TRUE;
  }

  protected function getTable(): string {
    return 'civicrm_mailing_spool';
  }

  protected function getDateColumn(): string {
    return 'added_at';
  }

}
