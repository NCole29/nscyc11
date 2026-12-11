<?php

/**
 * @file
 * This file declares a managed database record of type "Job".
 */

return [
  [
    'name' => 'Record Email Engagement Job',
    'entity' => 'Job',
    'params' => [
      'version' => 3,
      'name' => 'Record Email Engagement Job',
      'description' => "Record the last opened and last click through mailing for each contact.",
      'run_frequency' => 'Daily',
      'api_entity' => 'Job',
      'api_action' => 'record_email_engagement',
      'parameters' => "max_contacts=1800\nmax_seconds=5000",
      'is_active' => 0,
    ],
    'update' => 'never',
  ],
];
