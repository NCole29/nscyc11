<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractSqlDeleteTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Orphaned queue items.
 */
class QueueItems extends AbstractSqlDeleteTask {

  public static function getName(): string {
    return 'queueItems';
  }

  public static function getTitle(): string {
    return E::ts('Orphaned queue items');
  }

  public static function getDescription(): string {
    return E::ts('Items left in civicrm_queue_item by queues that no longer exist, so nothing can ever run them. Items belonging to a queue that still exists are never touched, however old.');
  }

  public static function getDefaultRetention(): ?string {
    return '-3 month';
  }

  protected function getTable(): string {
    return 'civicrm_queue_item';
  }

  protected function getDateColumn(): string {
    return 'submit_time';
  }

  /**
   * Only items whose queue has gone. A live queue's backlog is pending work, not rubbish, and some
   * queues are created ad hoc without a civicrm_queue row - hence the age condition as well.
   */
  protected function getExtraWhere(): string {
    return ' AND queue_name NOT IN (SELECT name FROM civicrm_queue)';
  }

}
