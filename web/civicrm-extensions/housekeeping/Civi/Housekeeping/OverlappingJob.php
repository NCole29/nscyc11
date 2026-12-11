<?php

namespace Civi\Housekeeping;

use Civi\Api4\HousekeepingTask;
use Civi\Api4\Job;
use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Scheduled jobs from other extensions that purge the same things a Housekeeping task does.
 *
 * Only the job is reported, never the extension itself: each of these also does something
 * Housekeeping has no equivalent for, so uninstalling one to stop the duplication would lose that.
 * Nothing is disabled automatically - unlike core's Job.cleanup, which Housekeeping fully replaces.
 */
class OverlappingJob {

  /**
   * Extension key => the job it ships, the task it duplicates, and what to do about it.
   *
   * A preferred task is reported whenever the other job is active, even with the task off, since
   * the fix is to move the purge here. Otherwise it is reported only when both are running.
   *
   * @return array<string, array{api_entity: string, api_action: string, task: string, preferred: bool, advice: string}>
   */
  private static function getDefinitions(): array {
    return [
      'triggerlogreduce' => [
        'api_entity' => 'TriggerLogReduce',
        'api_action' => 'Purge',
        'task' => 'detailedLogging',
        // Their purge is one unbounded DELETE per log table with foreign key checks off; ours batches.
        'preferred' => TRUE,
        'advice' => E::ts('Keep the extension installed: its setting for excluding tables from logging altogether has no equivalent here.'),
      ],
      'purgelogs' => [
        'api_entity' => 'purgelogs',
        'api_action' => 'purge',
        'task' => 'logFiles',
        'preferred' => FALSE,
        'advice' => E::ts('Purge Logs can be pointed at files this task leaves alone, including the live log, so check what it is configured to delete before turning it off.'),
      ],
    ];
  }

  /**
   * @return array<array{key: string, job: string, task: string, preferred: bool, advice: string}>
   */
  public static function getActive(): array {
    if (!CoreJob::hasTaskTable() || !CoreJob::isOurJobActive()) {
      // Nothing of ours is running, so nothing of theirs is duplicated.
      return [];
    }
    $manager = \CRM_Extension_System::singleton()->getManager();
    $tasks = Registry::getAll();
    $found = [];

    foreach (self::getDefinitions() as $key => $definition) {
      if (!$manager->isEnabled($key)) {
        continue;
      }
      $job = Job::get(FALSE)
        ->addSelect('name')
        ->addWhere('api_entity', '=', $definition['api_entity'])
        ->addWhere('api_action', '=', $definition['api_action'])
        ->addWhere('is_active', '=', TRUE)
        ->execute()
        ->first();
      if (!$job) {
        continue;
      }
      $ourTask = HousekeepingTask::get(FALSE)
        ->selectRowCount()
        ->addWhere('name', '=', $definition['task'])
        ->addWhere('is_active', '=', TRUE)
        ->execute()
        ->count();
      if (!$ourTask && !$definition['preferred']) {
        continue;
      }
      $found[] = [
        'key' => $key,
        'job' => $job['name'],
        'task' => $tasks[$definition['task']]::getTitle(),
        'preferred' => $definition['preferred'],
        'advice' => $definition['advice'],
      ];
    }

    return $found;
  }

}
