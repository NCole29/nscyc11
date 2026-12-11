<?php
use CRM_Housekeeping_ExtensionUtil as E;

return [
  'type' => 'search',
  'title' => E::ts('Housekeeping Tasks'),
  'icon' => 'fa-trash-o',
  'server_route' => 'civicrm/housekeeping/tasks',
  'permission' => [
    'administer CiviCRM',
  ],
];
