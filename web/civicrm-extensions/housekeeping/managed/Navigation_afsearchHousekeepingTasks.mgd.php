<?php
use CRM_Housekeeping_ExtensionUtil as E;

return [
  [
    'name' => 'Navigation_afsearchHousekeepingTasks',
    'entity' => 'Navigation',
    'cleanup' => 'always',
    'update' => 'unmodified',
    'params' => [
      'version' => 4,
      'values' => [
        'label' => E::ts('Housekeeping Tasks'),
        'name' => 'afsearchHousekeepingTasks',
        'url' => 'civicrm/housekeeping/tasks',
        'icon' => 'crm-i fa-trash-o',
        'permission' => [
          'administer CiviCRM',
        ],
        'permission_operator' => 'AND',
        'parent_id.name' => 'System Settings',
        'is_active' => TRUE,
        'weight' => 91,
      ],
      'match' => ['name', 'domain_id'],
    ],
  ],
];
