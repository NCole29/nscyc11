<?php

declare(strict_types=1);

/**
 * Implements hook_views_data().
 */
function club_views_data() {
  $data = [];

  // Expose the `unique_rides` MySQL view as a Views base table.
  $data['unique_rides']['table']['group'] = t('Unique rides');
  $data['unique_rides']['table']['provider'] = 'club';
  $data['unique_rides']['table']['base'] = [
    'field' => 'nid',
    'title' => t('Club - Unique rides'),
    'help' => t('Records from the unique_rides MySQL database view.'),
  ];

  $data['unique_rides']['nid'] = [
    'title' => t('Node ID'),
    'help' => t('Ride node ID.'),
    'field' => ['id' => 'numeric'],
    'sort' => ['id' => 'standard'],
    'filter' => ['id' => 'numeric'],
    'argument' => ['id' => 'numeric'],
    'relationship' => [
      'base' => 'node_field_data',
      'base field' => 'nid',
      'id' => 'standard',
      'label' => t('Ride content'),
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
    'field' => ['id' => 'string'],
    'sort' => ['id' => 'standard'],
    'filter' => ['id' => 'standard'],
    'argument' => ['id' => 'standard'],
  ];

  $data['unique_rides']['created'] = [
    'title' => t('Created'),
    'help' => t('Creation timestamp.'),
    'field' => ['id' => 'date'],
    'sort' => ['id' => 'date'],
    'filter' => ['id' => 'date'],
  ];
  $data['unique_rides']['field_date_value'] = [
    'title' => t('Ride date'),
    'field' => ['id' => 'standard'],
    'sort' => ['id' => 'datetime'],
    'filter' => ['id' => 'datetime'],
    'argument' => ['id' => 'date'],
  ];
  $data['unique_rides']['location_id'] = [
    'title' => t('Location ID'),
    'field' => ['id' => 'standard'],
  ];

  $data['unique_rides']['activity_id'] = [
    'title' => t('Activity ID'),
    'field' => ['id' => 'standard'],
    'sort' => ['id' => 'standard'],
    'filter' => ['id' => 'numeric'], 
  ];

  $data['unique_rides']['place'] = [
    'title' => t('Place name'),
    'field' => ['id' => 'standard'],
  ];

  $data['unique_rides']['street'] = [
    'title' => t('Street'),
    'field' => ['id' => 'standard'],
  ];

  $data['unique_rides']['city'] = [
    'title' => t('City'),
    'field' => ['id' => 'standard'],
    'filter' => ['id' => 'string'],
  ];

  $data['unique_rides']['state'] = [
    'title' => t('State'),
    'field' => ['id' => 'standard'],
  ];

  $data['unique_rides']['rn'] = [
    'title' => t('Record #'),
    'field' => ['id' => 'standard'],
  ];

// Expose the 'mailing_stats' MySQL view as a Views base table.
  $data['mailing_stats']['table']['group'] = t('Mailings');
  $data['mailing_stats']['table']['provider'] = 'club';
  $data['mailing_stats']['table']['base'] = [
    'field' => 'id',
    'title' => t('Club - Mailing Stats'),
    'help' => t('Records from the mailing_stats MySQL database view.'),
  ];

  // Numeric columns.
  $numeric_fields = [
    'id' => t('ID'),
    'mailing_id' => t('Mailing ID'),
    'recipients' => t('Recipients'),
    'deliveries' => t('Delivered'),
    'opens' => t('Opened'),
  ];
  foreach ($numeric_fields as $column => $label) {
     $data['mailing_stats'][$column] = [
      'title' => $label,
      'help' => t('@label from mailing_stats.', ['@label' => $label]),
      'field' => [
        'id' => 'numeric',
        'click sortable' => TRUE,
      ],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => 'numeric'],
      'argument' => ['id' => 'numeric'],
    ];
  }

  // Boolean / completion flag.
  $data['mailing_stats']['is_completed'] = [
    'title' => t('Completed'),
    'help' => t('Whether the mailing is completed.'),
    'field' => [
      'id' => 'boolean',
      'click sortable' => TRUE,
    ],
    'sort' => ['id' => 'standard'],
    'filter' => ['id' => 'boolean'],
    'argument' => ['id' => 'numeric'],
  ];

  // String columns.
  $string_fields = [
    'name' => t('Name'),
    'from_name' => t('From name'),
    'from_email' => t('From email'),
    'subject' => t('Subject'),
    'status' => t('Status'),
  ];
  foreach ($string_fields as $column => $label) {
    $data['mailing_stats'][$column] = [
      'title' => $label,
      'help' => t('@label from mailing_stats.', ['@label' => $label]),
      'field' => [
        'id' => 'standard',
        'click sortable' => TRUE,
      ],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => 'string'],
      'argument' => ['id' => 'string'],
    ];
  }

  $data['mailing_stats']['scheduled_date'] = [
    'title' => t('Scheduled date'),
    'field' => [
      'id' => 'standard',
      'click sortable' => TRUE,
    ],
    'sort' => ['id' => 'standard'],
    'filter' => ['id' => 'string'],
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
