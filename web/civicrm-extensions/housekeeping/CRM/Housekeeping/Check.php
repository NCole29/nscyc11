<?php

use Civi\Api4\Job;
use Civi\Api4\HousekeepingTask;
use Civi\Housekeeping\CoreJob;
use Civi\Housekeeping\OverlappingJob;
use Civi\Housekeeping\Task\DetailedLogging;
use CRM_Housekeeping_ExtensionUtil as E;

class CRM_Housekeeping_Check {

  public function check(&$messages) {
    $activeCoreJobs = CoreJob::get();

    if (!empty($activeCoreJobs)) {
      $message = new CRM_Utils_Check_Message(
        'housekeeping_corejob_active',
        E::ts('The core scheduled job "Clean-up Temporary Data and Files" is enabled alongside "Housekeeping", which does the same work.'),
        E::ts('Housekeeping'),
        \Psr\Log\LogLevel::WARNING,
        'fa-clock-o'
      );
      $message->addAction(
        E::ts('Disable Core Job'),
        E::ts('Disable the core "Clean-up Temporary Data and Files" job?'),
        'api4',
        ['Job', 'update', ['where' => [['api_entity', '=', 'Job'], ['api_action', '=', 'cleanup']], 'values' => ['is_active' => FALSE]]],
        'fa-ban'
      );
      $messages[] = $message;
    }

    if (empty($activeCoreJobs) && !CoreJob::isOurJobActive()) {
      $message = new CRM_Utils_Check_Message(
        'housekeeping_nojob',
        E::ts('Neither the "Housekeeping" job nor the core "Clean-up Temporary Data and Files" job is enabled, so no housekeeping is running. Enable one of them.'),
        E::ts('Housekeeping'),
        \Psr\Log\LogLevel::WARNING,
        'fa-clock-o'
      );
      $message->addAction(
        E::ts('Enable Housekeeping Job'),
        E::ts('Enable the "Housekeeping" job?'),
        'api4',
        ['Job', 'update', ['where' => [['api_entity', '=', 'HousekeepingTask'], ['api_action', '=', 'run']], 'values' => ['is_active' => TRUE]]],
        'fa-check'
      );
      $message->addAction(
        E::ts('Enable Core Job'),
        E::ts('Enable the core "Clean-up Temporary Data and Files" job?'),
        'api4',
        ['Job', 'update', ['where' => [['api_entity', '=', 'Job'], ['api_action', '=', 'cleanup']], 'values' => ['is_active' => TRUE]]],
        'fa-check'
      );
      $messages[] = $message;
    }

    $this->checkStaleTasks($messages);
    $this->checkOverlappingJobs($messages);
    $this->checkArchiveMailing($messages);
    $this->checkDetailedLoggingEngine($messages);
    $this->checkOrphanedLogTables($messages);

    foreach (CoreJob::getDisabledWithCustomParameters() as $job) {
      $messages[] = new CRM_Utils_Check_Message(
        'housekeeping_corejob_parameters_' . $job['id'],
        E::ts('The core cleanup job that "Housekeeping" replaced had non-default parameters: <code>%1</code>. Check whether they need applying to the Housekeeping job.', [1 => htmlspecialchars($job['parameters'] ?? '')]),
        E::ts('Housekeeping'),
        \Psr\Log\LogLevel::NOTICE,
        'fa-clock-o'
      );
    }
  }

  /**
   * Another extension's job purging the same thing as one of ours. This only points it out - see
   * OverlappingJob for why neither side is disabled automatically.
   */
  private function checkOverlappingJobs(&$messages): void {
    foreach (OverlappingJob::getActive() as $overlap) {
      $params = [
        1 => htmlspecialchars($overlap['job']),
        2 => htmlspecialchars($overlap['task']),
        3 => $overlap['advice'],
      ];
      $messages[] = new CRM_Utils_Check_Message(
        'housekeeping_overlapping_job_' . $overlap['key'],
        $overlap['preferred']
          ? E::ts('The scheduled job "%1" purges the same things as the Housekeeping task "%2", which does it in smaller batches. Disable that job and make sure the task is enabled, with the same retention. %3', $params)
          : E::ts('The scheduled job "%1" and the Housekeeping task "%2" both remove the same things. Turn one of them off. %3', $params),
        E::ts('Housekeeping'),
        $overlap['preferred'] ? \Psr\Log\LogLevel::WARNING : \Psr\Log\LogLevel::NOTICE,
        'fa-clock-o'
      );
    }
  }

  /**
   * The archivemailing extension alongside an enabled mailingEvents task.
   *
   * Not an overlap in the OverlappingJob sense - archivemailing compiles per-mailing statistics
   * into its own table before deleting the same rows, and this task does not, so whichever runs
   * first decides whether those statistics survive. Archiving a mailing whose event rows are
   * already gone records zeros, permanently.
   */
  private function checkArchiveMailing(&$messages): void {
    if (!\CRM_Extension_System::singleton()->getManager()->isEnabled('archivemailing')) {
      return;
    }
    if (!CoreJob::hasTaskTable() || !CoreJob::isOurJobActive()) {
      return;
    }
    $active = HousekeepingTask::get(FALSE)
      ->selectRowCount()
      ->addWhere('name', '=', 'mailingEvents')
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->count();
    if (!$active) {
      return;
    }
    $messages[] = new CRM_Utils_Check_Message(
      'housekeeping_archivemailing',
      E::ts('The "Archive Mailings" extension records the statistics of a mailing before deleting its event rows. The Housekeeping task "Mailing event history" deletes them without recording anything, so any mailing it reaches first is archived showing zero recipients, deliveries and opens. Turn this task off and let archivemailing purge those tables instead.'),
      E::ts('Housekeeping'),
      \Psr\Log\LogLevel::WARNING,
      'fa-envelope-o'
    );
  }

  /**
   * The detailedLogging task requires a table storage engine that supports row deletion (eg. InnoDB).
   * ARCHIVE engine tables do not support DELETE statements.
   */
  private function checkDetailedLoggingEngine(&$messages): void {
    if (!CoreJob::hasTaskTable() || !CoreJob::isOurJobActive()) {
      return;
    }
    $active = HousekeepingTask::get(FALSE)
      ->selectRowCount()
      ->addWhere('name', '=', 'detailedLogging')
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->count();
    if (!$active) {
      return;
    }
    $schema = new \CRM_Logging_Schema();
    if (!$schema->isEnabled()) {
      return;
    }
    $archive = DetailedLogging::getArchiveTables($schema);
    if (!$archive) {
      return;
    }
    // No button to convert the tables: an ALTER of every log table does not fit in a web request.
    $message = new CRM_Utils_Check_Message(
      'housekeeping_detailed_logging_archive_engine',
      E::ts('The Housekeeping task "Detailed logging history" is enabled, but %1 logging table(s) use the ARCHIVE storage engine, which cannot delete rows, so the task skips them. Convert them to InnoDB from the command line with <code>cv api3 System.updatelogtables forceEngineMigration=1</code>, after checking there is room: InnoDB takes considerably more disk space than ARCHIVE, and converting a large table takes a long time. Or disable the task.', [1 => count($archive)]),
      E::ts('Housekeeping'),
      \Psr\Log\LogLevel::WARNING,
      'fa-database'
    );
    $message->addAction(
      E::ts('Disable Task'),
      E::ts('Disable the "Detailed logging history" cleanup task?'),
      'api4',
      ['HousekeepingTask', 'update', ['where' => [['name', '=', 'detailedLogging']], 'values' => ['is_active' => FALSE]]],
      'fa-ban'
    );
    $messages[] = $message;
  }

  /**
   * Information only, with no button: an orphaned log table may be the only record left of that
   * data, so dropping it is the site's call, made deliberately through the API.
   */
  private function checkOrphanedLogTables(&$messages): void {
    $orphans = DetailedLogging::getOrphanedTables(new \CRM_Logging_Schema());
    if (!$orphans) {
      return;
    }
    $messages[] = new CRM_Utils_Check_Message(
      'housekeeping_detailed_logging_orphans',
      E::ts('These Detailed Logging tables belong to tables that no longer exist, for example because an extension was uninstalled or a custom field group deleted:')
        . '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $orphans)) . '</li></ul>'
        . E::ts('CiviCRM never removes them. If their history is no longer needed, back them up, then drop them with the APIv4 action <code>HousekeepingTask.dropOrphanedLogTables</code>. It drops all of them unless its <code>tables</code> parameter lists the ones to drop.'),
      E::ts('Housekeeping'),
      \Psr\Log\LogLevel::INFO,
      'fa-database'
    );
  }

  /**
   * An enabled task that has stopped running is invisible otherwise - it just quietly stops
   * purging. Allow two job intervals before complaining, so a single missed cron is not a warning.
   */
  private function checkStaleTasks(&$messages): void {
    if (!CoreJob::hasTaskTable()) {
      // Code deployed but the extension upgrade has not run yet. Core's own "Extension Upgrades
      // Pending" check covers that; this one has nothing to report until the table exists.
      return;
    }
    $job = Job::get(FALSE)
      ->addSelect('run_frequency', 'last_run')
      ->addWhere('api_entity', '=', 'HousekeepingTask')
      ->addWhere('api_action', '=', 'run')
      ->addWhere('is_active', '=', TRUE)
      ->execute()
      ->first();
    if (!$job) {
      // No job, so nothing is expected to have run. checkCleanupCoreJob() covers that case.
      return;
    }

    $intervals = [
      'Always' => '2 hours',
      'Hourly' => '2 hours',
      'Daily' => '2 days',
      'Weekly' => '2 weeks',
      'Monthly' => '2 months',
      'Yearly' => '2 years',
    ];
    $interval = $intervals[$job['run_frequency']] ?? '2 days';
    $now = CRM_Utils_Time::time();
    $cutoffTimestamp = strtotime('-' . $interval, $now);
    $cutoff = date('Y-m-d H:i:s', $cutoffTimestamp);

    // If the job has never run yet, allow a grace period of two intervals from when the
    // extension was first seen before complaining, so a fresh install is not an immediate warning.
    if (empty($job['last_run'])) {
      $statusPref = new CRM_Core_DAO_StatusPreference();
      $statusPref->domain_id = CRM_Core_Config::domainID();
      $statusPref->name = 'housekeeping_job_first_seen';
      if ($statusPref->find(TRUE) && !empty($statusPref->check_info)) {
        if ($statusPref->check_info > $cutoffTimestamp) {
          return;
        }
      }
      else {
        CRM_Core_BAO_StatusPreference::create([
          'domain_id' => CRM_Core_Config::domainID(),
          'name' => 'housekeeping_job_first_seen',
          'check_info' => $now,
        ]);
        return;
      }
    }

    $jobLastRunTime = !empty($job['last_run']) ? strtotime($job['last_run']) : NULL;
    $isJobRunningOnSchedule = $jobLastRunTime && $jobLastRunTime >= $cutoffTimestamp;

    $query = HousekeepingTask::get(FALSE)
      ->addSelect('name', 'last_run_date')
      ->addWhere('is_active', '=', TRUE);

    if ($isJobRunningOnSchedule) {
      // The scheduled job ran recently. Tasks with last_run_date IS NULL were enabled since
      // that run and are awaiting their first scheduled execution, so they are not stale.
      $query->addWhere('last_run_date', '<', $cutoff);
    }
    else {
      // The job itself is stale or has never run past the grace period.
      $query->addClause('OR', ['last_run_date', 'IS NULL'], ['last_run_date', '<', $cutoff]);
    }

    $stale = $query->execute();
    if (!$stale->count()) {
      return;
    }

    $list = [];
    foreach ($stale as $task) {
      $list[] = $task['name'] . ' (' . ($task['last_run_date'] ?: E::ts('never')) . ')';
    }
    $messages[] = new CRM_Utils_Check_Message(
      'housekeeping_stale_tasks',
      E::ts('These cleanup tasks are enabled but have not run since %1:', [1 => $cutoff])
        . '<ul><li>' . implode('</li><li>', $list) . '</li></ul>',
      E::ts('Housekeeping'),
      \Psr\Log\LogLevel::WARNING,
      'fa-clock-o'
    );
  }

}
