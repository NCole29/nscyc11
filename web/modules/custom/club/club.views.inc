<?php

declare(strict_types=1);

/**
 * Implements hook_views_data().
 */
function club_views_data() {
  $data = [];
  $data['unique_rides']['table']['group'] = t('Ride');
  
  $data['unique_rides']['table']['base'] = [
    'field' => 'nid', // Primary key equivalent 
    'title' => t('Unique rides'),
    'help' => t('Exposes data from the custom MySQL view.'),
  ];

  $data['unique_rides']['nid'] = [
    'title' => t('Node ID'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['type'] = [
    'title' => t('Content type'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['status'] = [
    'title' => t('Status'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['title'] = [
    'title' => t('Ride name'),
    'field' => [
      'id' => 'standard', 
    ],
    'filter' => [
      'id' => 'string',
    ],
  ];
  $data['unique_rides']['created'] = [
    'title' => t('Created date'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['field_date_value'] = [
    'title' => t('Ride date'),
    'field' => [
      'id' => 'standard', 
    ],
        'sort' => [
      'id' => 'datetime', 
    ],
    'filter' => [
      'id' => 'datetime', 
    ],
    'argument' => [
      'id' => 'date', 
    ],
  ];
  $data['unique_rides']['location_id'] = [
    'title' => t('Location ID'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['activity_id'] = [
    'title' => t('Activity ID'),
    'field' => [
      'id' => 'standard', 
    ],
    'sort' => [
      'id' => 'standard',
    ],
    'filter' => [
      'id' => 'numeric',
    ], 
  ];
  $data['unique_rides']['place'] = [
    'title' => t('Place name'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['street'] = [
    'title' => t('Street'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['city'] = [
    'title' => t('City'),
    'field' => [
      'id' => 'standard', 
    ],
    'filter' => [
      'id' => 'string',
    ],
  ];
  $data['unique_rides']['state'] = [
    'title' => t('State'),
    'field' => [
      'id' => 'standard', 
    ],
  ];
  $data['unique_rides']['rn'] = [
    'title' => t('Record #'),
    'field' => [
      'id' => 'standard', 
    ],
  ];

  return $data;
}

/**
 * Implements hook_views_data_alter().
 */
function club_views_data_alter(array &$data): void {
  // Provide Month filter for club_schedule date.
  if (isset($data['club_schedule__field_schedule_date']['field_schedule_date_value'])) {
    $data['club_schedule__field_schedule_date']['schedule_date_month'] = [
      'title' => t('Schedule date month'),
      'help' => t('Filter content by the calendar month (01–12) of Schedule Date.'),
      'group' => t('Club schedule'), 
      'filter' => [
        'id' => 'month_filter',
        'field' => 'field_schedule_date_value',
        'table' => 'club_schedule__field_schedule_date',
      ],
    ];
  }

  // Provide Month filter for field_date in nodes.
  if (isset($data['node__field_date']['field_date_value'])) {
    $data['node__field_date']['month'] = [
      'title' => t('Date month'),
      'help' => t('Filter content by the calendar month (01–12) of Date.'),
      'group' => t('Content'),
      'filter' => [
        'id' => 'month_filter',
        'field' => 'field_date_value',
        'table' => 'node__field_date',
      ],
    ];
  }

  // Identify leader as entity reference so View can use 'contact_person' formatter.
  $field_name = 'leader';                 
  $table = 'club_leader__' . $field_name; 
  $column = $field_name . '_target_id';

  if (isset($data[$table][$column])) {
    $data[$table][$column]['filter']['id'] = 'entity_reference';
  }
}
