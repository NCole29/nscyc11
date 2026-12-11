<?php

use CRM_Housekeeping_ExtensionUtil as E;

return [
  'housekeeping_core_job' => [
    'name' => 'housekeeping_core_job',
    'type' => 'Array',
    'default' => [],
    'is_domain' => 1,
    'is_contact' => 0,
    'title' => E::ts('Disabled core cleanup job'),
    'description' => E::ts('Internal. Records the core "Clean-up Temporary Data and Files" job that this extension disabled, so it can be restored if the extension is disabled.'),
    'html_attributes' => [],
  ],
];
