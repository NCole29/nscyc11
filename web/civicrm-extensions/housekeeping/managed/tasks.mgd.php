<?php

use Civi\Housekeeping\CoreJob;
use Civi\Housekeeping\Registry;

/**
 * One record per registered cleanup task.
 *
 * The Registry stays the source of truth for which tasks exist; these rows hold the bits an
 * administrator owns - whether the task runs, and how long it keeps things for - plus the result of
 * its last run.
 *
 * update => unmodified so that toggling a task in the UI is not overwritten on the next flush.
 * cleanup => always so that a task removed from the Registry takes its row with it.
 */
// Declare nothing until the table exists. Between this extension's code being deployed and its
// database upgrade running there is nowhere to put these records, and the reconciler would write
// civicrm_managed rows claiming entity ids that were never created - after which it only ever
// issues updates, so the records never appear even once the table is there.
if (!CoreJob::hasTaskTable()) {
  return [];
}

$managed = [];
foreach (Registry::getAll() as $name => $class) {
  $managed[] = [
    'name' => 'housekeeping_task_' . $name,
    'entity' => 'HousekeepingTask',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'name' => $name,
        'title' => $class::getTitle(),
        'description' => $class::getDescription(),
        'type' => $class::getType(),
        'policy' => $class::getPolicy(),
        'is_active' => $class::isEnabledByDefault(),
        'retention' => $class::getDefaultRetention(),
      ],
      'match' => ['name'],
    ],
  ];
}
return $managed;
