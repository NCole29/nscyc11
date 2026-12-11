<?php

namespace Civi\Housekeeping;

use Civi\Api4\Job;

/**
 * Takes over from core's "Clean-up Temporary Data and Files" job (Job.cleanup).
 *
 * Our cleanup action ports every option of that job, so running both just duplicates work. Core
 * creates its job from install SQL rather than as a managed entity, so nothing will re-enable it
 * for us - we have to put it back ourselves if this extension is disabled.
 *
 * The takeover happens on a fresh install, once our job exists, and otherwise on the first run of
 * our own job - never in hook_civicrm_enable. Managed entities are reconciled after the enable hook,
 * and an entity disabled by an extension-disable counts as locally modified afterwards, so a
 * disable/enable cycle can leave our job inactive - doing the takeover at enable time could switch
 * both jobs off.
 */
class CoreJob {

  private const SETTING = 'housekeeping_core_job';

  /**
   * The parameters core ships the job with. Anything else is a deliberate local change.
   */
  private const CORE_DEFAULT_PARAMETERS = "session=0\nrunInNonProductionEnvironment=TRUE";

  /**
   * @return array<array{id: int, parameters: string}>
   */
  public static function get(): array {
    return (array) Job::get(FALSE)
      ->addSelect('id', 'parameters')
      ->addWhere('api_entity', '=', 'Job')
      ->addWhere('api_action', '=', 'cleanup')
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->getArrayCopy();
  }

  /**
   * Disable the core job, remembering what we disabled so restore() can put it back.
   */
  public static function disable(): void {
    $jobs = self::get();
    if (!$jobs) {
      return;
    }
    foreach ($jobs as $job) {
      if (self::hasCustomParameters($job['parameters'] ?? NULL)) {
        // Don't silently drop a local customisation - CRM_Housekeeping_Check surfaces it.
        \Civi::log('housekeeping')->warning('Disabling core Job.cleanup (id ' . $job['id'] . ') which has non-default parameters: ' . $job['parameters']);
      }
    }
    Job::update(FALSE)
      ->addWhere('id', 'IN', array_column($jobs, 'id'))
      ->addValue('is_active', FALSE)
      ->execute();
    \Civi::settings()->set(self::SETTING, $jobs);
  }

  /**
   * Re-enable whatever we disabled, and only that.
   */
  public static function restore(): void {
    $jobs = (array) \Civi::settings()->get(self::SETTING);
    if (!$jobs) {
      return;
    }
    Job::update(FALSE)
      ->addWhere('id', 'IN', array_column($jobs, 'id'))
      ->addValue('is_active', TRUE)
      ->execute();
    \Civi::settings()->revert(self::SETTING);
  }

  /**
   * Has the HousekeepingTask table been created yet?
   *
   * False in the window between this extension's code being deployed and its database upgrade
   * being run, when querying the entity would be a fatal DB error.
   */
  public static function hasTaskTable(): bool {
    return \CRM_Core_DAO::checkTableExists('civicrm_housekeeping_task');
  }

  /**
   * Is our own cleanup job enabled?
   */
  public static function isOurJobActive(): bool {
    return (bool) Job::get(FALSE)
      ->selectRowCount()
      ->addWhere('api_entity', '=', 'HousekeepingTask')
      ->addWhere('api_action', '=', 'run')
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->count();
  }

  /**
   * @return array<array{id: int, parameters: string}> Jobs we disabled that had local changes.
   */
  public static function getDisabledWithCustomParameters(): array {
    $custom = [];
    foreach ((array) \Civi::settings()->get(self::SETTING) as $job) {
      if (self::hasCustomParameters($job['parameters'] ?? NULL)) {
        $custom[] = $job;
      }
    }
    return $custom;
  }

  /**
   * Does this parameter string say anything core's default does not?
   *
   * Compared as parsed key/value pairs so that ordering, whitespace and line endings don't read as
   * a local customisation. Empty parameters carry nothing over, so they are not custom either.
   */
  private static function hasCustomParameters(?string $parameters): bool {
    if (trim((string) $parameters) === '') {
      return FALSE;
    }
    try {
      $actual = \CRM_Core_BAO_Job::parseParameters($parameters);
      $default = \CRM_Core_BAO_Job::parseParameters(self::CORE_DEFAULT_PARAMETERS);
    }
    catch (\CRM_Core_Exception $e) {
      // Unparseable parameters are certainly not core's defaults.
      return TRUE;
    }
    ksort($actual);
    ksort($default);
    return $actual !== $default;
  }

}
