<?php

namespace Civi\Housekeeping\Task;

use Civi\Housekeeping\AbstractLogDirFileTask;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Delete the trigger SQL that Civi\Core\SqlTriggers writes out.
 *
 * When the logging_no_trigger_permission setting is on, CiviCRM cannot create triggers itself and
 * dumps the statements to a file for an administrator to run by hand. The filename carries a unique
 * request id, so every rebuild leaves another file behind - on a site with detailed logging enabled
 * these get large.
 *
 * A file newer than the retention is kept, since it may hold statements nobody has run yet.
 */
class SqlTriggerFiles extends AbstractLogDirFileTask {

  public static function getName(): string {
    return 'sqlTriggerFiles';
  }

  public static function getTitle(): string {
    return E::ts('Trigger SQL files');
  }

  public static function getDescription(): string {
    return E::ts('Trigger SQL that CiviCRM writes out when it cannot create triggers itself. Every rebuild leaves another file. Anything newer than the retention is kept, in case it holds statements nobody has run yet.');
  }

  /**
   * CiviCRM.trigger<request id><dsn hash>.sql
   */
  protected function getPattern(): string {
    return '/^CiviCRM\.trigger[A-Za-z0-9]+\.sql$/';
  }

}
