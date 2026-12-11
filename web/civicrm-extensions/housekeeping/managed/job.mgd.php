<?php

use CRM_Housekeeping_ExtensionUtil as E;

return [
  [
    'name' => 'housekeeping_run',
    'entity' => 'Job',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => 'Housekeeping',
        'description' => E::ts('Purge rotated log files, caches, temporary data and other things CiviCRM never removes. Replaces the core "Clean-up Temporary Data and Files" job.'),
        'run_frequency' => 'Daily',
        'api_entity' => 'HousekeepingTask',
        'api_action' => 'run',
        // The scheduler dispatches through civicrm_api(), so an APIv4 action needs version=4, and
        // checkPermissions=0 because cron has no logged-in user to hold "administer CiviCRM".
        // runInNonProductionEnvironment matches core's Job.cleanup, so that housekeeping still runs
        // on dev and staging copies.
        'parameters' => "version=4\ncheckPermissions=0\nrunInNonProductionEnvironment=TRUE",
      ],
      'match' => ['name'],
    ],
  ],
];
