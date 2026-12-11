<?php

namespace Civi\Api4\Action\HousekeepingTask;

use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use Civi\Api4\HousekeepingTask;
use Civi\Housekeeping\CoreJob;
use Civi\Housekeeping\Registry;

/**
 * Run housekeeping tasks: purge old logs, caches and temporary data.
 */
class Run extends AbstractAction {

  /**
   * Should this job run in non-production environments?
   *
   * Declared here rather than by extending Civi\Api4\Generic\AbstractScheduledJob, which only
   * exists from CiviCRM 6.17 - this extension supports older versions. The scheduler reads the
   * parameter itself; the base class does nothing except declare it.
   *
   * @var bool
   */
  protected bool $runInNonProductionEnvironment = FALSE;

  /**
   * Tasks to run. Leave empty to run every task enabled in Administer > MJW > Cleanup Tasks.
   *
   * Naming a task here runs it whether or not it is enabled there, for one-off runs.
   *
   * @var array
   */
  protected array $tasks = [];

  /**
   * Retention interval in strtotime format, eg. '-3 month'.
   *
   * Overrides the configured retention of every task in this run only.
   *
   * @var string|null
   */
  protected ?string $retention = NULL;

  /**
   * Report what would be purged without purging anything.
   *
   * @var bool
   */
  protected bool $dryRun = FALSE;

  public function _run(Result $result) {
    if (!$this->dryRun) {
      Registry::syncDefinitions();
    }

    $records = $this->getTaskRecords();
    foreach ($records as $record) {
      $taskName = $record['name'];
      $task = Registry::getTask($taskName, $this->retention ?? $record['retention']);
      $row = [
        'task' => $taskName,
        'type' => $task::getType(),
        'policy' => $task::getPolicy(),
        'retention' => $task->getRetention(),
        'count' => 0,
        'bytes' => 0,
        'note' => '',
      ];
      try {
        $row = array_merge($row, $task->run($this->dryRun));
      }
      catch (\Throwable $e) {
        // One misconfigured task must not stop the rest of the housekeeping from running.
        $row['note'] = 'Error: ' . $e->getMessage();
        \Civi::log('housekeeping')->error('Cleanup task ' . $taskName . ' failed: ' . $e->getMessage());
      }
      if (!$this->dryRun) {
        unset($row['items']);
        $this->recordRun($record['id'] ?? NULL, $row);
      }
      $result[] = $row;
      \Civi::log('housekeeping')->info('Cleanup: ' . $taskName . ' removed ' . $row['count'] . ' item(s), ' . $row['bytes'] . ' bytes. ' . $row['note']);
    }

    // For sites that did not get the takeover at install: upgrades and re-enables. Only once we
    // have actually done the work, so a run that failed outright leaves core's job running.
    // @see CoreJob
    if (!$this->dryRun && $records) {
      CoreJob::disable();
    }
  }

  /**
   * The tasks to run, as [id, name, retention].
   *
   * An explicit task list bypasses is_active but still picks up each task's stored retention. A
   * task named explicitly that has no record yet (the Registry has it, managed entities have not
   * caught up) still runs, on its default retention.
   *
   * @return array
   * @throws \CRM_Core_Exception
   */
  private function getTaskRecords(): array {
    if (!CoreJob::hasTaskTable()) {
      throw new \CRM_Core_Exception('The MJW Management database upgrade has not been run, so there are no cleanup tasks to run yet. Run "cv upgrade:db" or visit Administer > System Settings > Extensions.');
    }
    $query = HousekeepingTask::get(FALSE)
      ->addSelect('id', 'name', 'retention')
      ->addOrderBy('id');
    if ($this->tasks) {
      $query->addWhere('name', 'IN', $this->tasks);
    }
    else {
      $query->addWhere('is_active', '=', TRUE);
    }
    $records = (array) $query->execute()->getArrayCopy();

    foreach (array_diff($this->tasks, array_column($records, 'name')) as $missing) {
      // Validates the name, so an unknown task is still an error rather than a silent no-op.
      Registry::getTask($missing);
      $records[] = ['id' => NULL, 'name' => $missing, 'retention' => NULL];
    }
    return $records;
  }

  private function recordRun(?int $id, array $row): void {
    if (!$id) {
      return;
    }
    HousekeepingTask::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('last_run_date', 'now')
      ->addValue('last_count', $row['count'])
      // int unsigned tops out at ~4GB, which no single run should reach; clamp rather than fail.
      ->addValue('last_bytes', min($row['bytes'], 4294967295))
      ->addValue('last_note', substr($row['note'], 0, 255))
      ->execute();
  }

}
