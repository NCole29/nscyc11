<?php

namespace Civi\Housekeeping;

use Civi\Api4\HousekeepingTask;
use CRM_Housekeeping_ExtensionUtil as E;
use Civi\Housekeeping\Task\CivicrmLog;
use Civi\Housekeeping\Task\DbCache;
use Civi\Housekeeping\Task\DetailedLogging;
use Civi\Housekeeping\Task\ExpiredDbCache;
use Civi\Housekeeping\Task\JobLog;
use Civi\Housekeeping\Task\LiveLogFile;
use Civi\Housekeeping\Task\LogFiles;
use Civi\Housekeeping\Task\MailingEvents;
use Civi\Housekeeping\Task\MailingSpool;
use Civi\Housekeeping\Task\MemCache;
use Civi\Housekeeping\Task\PrevNextCache;
use Civi\Housekeeping\Task\QueueItems;
use Civi\Housekeeping\Task\Sessions;
use Civi\Housekeeping\Task\SqlTriggerFiles;
use Civi\Housekeeping\Task\SystemLog;
use Civi\Housekeeping\Task\TempFiles;
use Civi\Housekeeping\Task\TempTables;
use Civi\Housekeeping\Task\TplCache;
use Civi\Housekeeping\Task\TrashedContacts;
use Civi\Housekeeping\Task\WordReplacements;

class Registry {

  /**
   * Everything from Sessions down is a port of an option of core's Job.cleanup, so that enabling
   * the Housekeeping job can replace it rather than run alongside it.
   *
   * @var array<class-string<CleanupTaskInterface>>
   */
  private const TASKS = [
    LogFiles::class,
    SqlTriggerFiles::class,
    LiveLogFile::class,
    SystemLog::class,
    CivicrmLog::class,
    MailingSpool::class,
    MailingEvents::class,
    DetailedLogging::class,
    TrashedContacts::class,
    QueueItems::class,
    Sessions::class,
    TempTables::class,
    PrevNextCache::class,
    ExpiredDbCache::class,
    JobLog::class,
    TempFiles::class,
    TplCache::class,
    DbCache::class,
    MemCache::class,
    WordReplacements::class,
  ];

  /**
   * @return array<string, class-string<CleanupTaskInterface>> name => class
   */
  public static function getAll(): array {
    $tasks = [];
    foreach (self::TASKS as $class) {
      $tasks[$class::getName()] = $class;
    }
    return $tasks;
  }

  /**
   * @return array<string> Names of the tasks that run when none are specified.
   */
  public static function getDefaultNames(): array {
    $names = [];
    foreach (self::getAll() as $name => $class) {
      if ($class::isEnabledByDefault()) {
        $names[] = $name;
      }
    }
    return $names;
  }

  /**
   * Option list for the type field. Derived from the registered tasks, so a task introducing a new
   * type does not need this list updating.
   *
   * @return array<string, string>
   */
  public static function getTypes(): array {
    $labels = [
      'cache' => E::ts('Cache'),
      'table' => E::ts('Table'),
      'logfile' => E::ts('Log file'),
      'file' => E::ts('File'),
    ];
    $types = [];
    foreach (self::getAll() as $class) {
      $types[$class::getType()] = $labels[$class::getType()] ?? $class::getType();
    }
    return $types;
  }

  /**
   * Option list for the policy field.
   *
   * @return array<string, string>
   */
  public static function getPolicies(): array {
    $labels = [
      'DeleteOld' => E::ts('Delete old'),
      'Truncate' => E::ts('Truncate'),
      'Rotate' => E::ts('Rotate'),
      'Flush' => E::ts('Flush'),
    ];
    $policies = [];
    foreach (self::getAll() as $class) {
      $policies[$class::getPolicy()] = $labels[$class::getPolicy()] ?? $class::getPolicy();
    }
    return $policies;
  }

  /**
   * Refresh the fields the code owns on existing records.
   *
   * Managed entities stop updating a record once someone has changed it, and toggling a task in
   * the admin screen counts - so without this, editing a task's description in code would never
   * reach a site where anyone had used that screen. Only writes when something actually differs,
   * so a site with no code changes is left alone.
   */
  public static function syncDefinitions(): void {
    if (!CoreJob::hasTaskTable()) {
      return;
    }
    $codeOwned = ['title', 'description', 'type', 'policy'];
    $records = HousekeepingTask::get(FALSE)
      ->addSelect('id', 'name', ...$codeOwned)
      ->execute();
    $tasks = self::getAll();
    foreach ($records as $record) {
      $class = $tasks[$record['name']] ?? NULL;
      if (!$class) {
        continue;
      }
      $values = [
        'title' => $class::getTitle(),
        'description' => $class::getDescription(),
        'type' => $class::getType(),
        'policy' => $class::getPolicy(),
      ];
      foreach ($codeOwned as $field) {
        if (($record[$field] ?? NULL) !== $values[$field]) {
          HousekeepingTask::update(FALSE)
            ->addWhere('id', '=', $record['id'])
            ->setValues($values)
            ->execute();
          break;
        }
      }
    }
  }

  /**
   * @throws \CRM_Core_Exception
   */
  public static function getTask(string $name, ?string $retention = NULL): CleanupTaskInterface {
    $class = self::getAll()[$name] ?? NULL;
    if (!$class) {
      throw new \CRM_Core_Exception('Unknown cleanup task: ' . $name . '. Known tasks: ' . implode(', ', array_keys(self::getAll())));
    }
    return new $class($retention);
  }

}
