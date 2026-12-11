<?php
use CRM_Housekeeping_ExtensionUtil as E;

return [
  'name' => 'HousekeepingTask',
  'table' => 'civicrm_housekeeping_task',
  'class' => 'CRM_Housekeeping_DAO_HousekeepingTask',
  'getInfo' => fn() => [
    'title' => E::ts('Cleanup Task'),
    'title_plural' => E::ts('Cleanup Tasks'),
    'description' => E::ts('One housekeeping policy: what gets purged, whether it is enabled, and how it went last time.'),
    // Housekeeping settings are not worth duplicating into the detailed logging tables.
    'log' => FALSE,
  ],
  'getFields' => fn() => [
    'id' => [
      'title' => E::ts('ID'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'required' => TRUE,
      'description' => E::ts('Unique Cleanup Task ID'),
      'primary_key' => TRUE,
      'auto_increment' => TRUE,
    ],
    'name' => [
      'title' => E::ts('Name'),
      'sql_type' => 'varchar(64)',
      'input_type' => 'Text',
      'required' => TRUE,
      'description' => E::ts('Machine name of the task, as registered in Civi\Housekeeping\Registry'),
      'readonly' => TRUE,
    ],
    'title' => [
      'title' => E::ts('Task'),
      'sql_type' => 'varchar(128)',
      'input_type' => 'Text',
      'description' => E::ts('Human readable name of the task'),
    ],
    'description' => [
      'title' => E::ts('Description'),
      'sql_type' => 'text',
      'input_type' => 'TextArea',
      'description' => E::ts('What this task removes'),
    ],
    'type' => [
      'title' => E::ts('Type'),
      'sql_type' => 'varchar(32)',
      'input_type' => 'Select',
      'description' => E::ts('What is being purged'),
      'pseudoconstant' => [
        'callback' => ['Civi\Housekeeping\Registry', 'getTypes'],
      ],
    ],
    'policy' => [
      'title' => E::ts('Policy'),
      'sql_type' => 'varchar(32)',
      'input_type' => 'Select',
      'description' => E::ts('How it is purged'),
      'pseudoconstant' => [
        'callback' => ['Civi\Housekeeping\Registry', 'getPolicies'],
      ],
    ],
    'is_active' => [
      'title' => E::ts('Enabled'),
      'sql_type' => 'boolean',
      'input_type' => 'CheckBox',
      'required' => TRUE,
      'default' => TRUE,
      'description' => E::ts('Run this task when the Housekeeping job runs?'),
    ],
    'retention' => [
      'title' => E::ts('Retention'),
      'sql_type' => 'varchar(32)',
      'input_type' => 'Text',
      'description' => E::ts('How long to keep things, as a strtotime interval in the past, eg. "-3 month". Empty for tasks with no age component.'),
    ],
    'last_run_date' => [
      'title' => E::ts('Last Run'),
      'sql_type' => 'timestamp',
      'input_type' => 'Select Date',
      'readonly' => TRUE,
      'description' => E::ts('When this task last ran'),
    ],
    'last_count' => [
      'title' => E::ts('Last Removed'),
      'sql_type' => 'int',
      'input_type' => 'Number',
      'readonly' => TRUE,
      'description' => E::ts('How many items the task removed on its last run'),
    ],
    'last_bytes' => [
      'title' => E::ts('Last Reclaimed'),
      'sql_type' => 'int unsigned',
      'input_type' => 'Number',
      'readonly' => TRUE,
      'description' => E::ts('How many bytes the task reclaimed on its last run'),
    ],
    'last_note' => [
      'title' => E::ts('Last Result'),
      'sql_type' => 'varchar(255)',
      'input_type' => 'Text',
      'readonly' => TRUE,
      'description' => E::ts('What happened on the last run, if anything needed saying'),
    ],
  ],
  'getIndices' => fn() => [
    'UI_name' => [
      'fields' => ['name' => TRUE],
      'unique' => TRUE,
    ],
  ],
  'getPaths' => fn() => [],
];
