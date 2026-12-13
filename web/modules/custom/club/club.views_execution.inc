<?php

use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\ViewExecutable;

/**
 * Implements hook_views_query_alter().
 */
function club_views_query_alter(ViewExecutable $view, QueryPluginBase $query): void {
  // Target only the specific View (and optionally a specific display).
  if ($view->id() !== 'civicrm_mail') {
    return;
  }

  // Only alter SQL queries (skip Search API or other non-SQL query plugins).
  if (!$query instanceof \Drupal\views\Plugin\views\query\Sql) {
    return;
  }

  $current_members_group_id = 12;

  // Determine the base table/field alias for the Mailing ID on the View.
  // Verify your View's actual base table and ID column if it differs from civicrm_mailing.id.
  $base_table = $view->storage->get('base_table') ?: 'civicrm_mailing';
  $id_field = $base_table === 'civicrm_mailing' ? 'id' : 'mailing_id';

  $configuration = [
    'type' => 'INNER',
    'table' => 'civicrm_mailing_group',
    'field' => 'mailing_id',
    'left_table' => $base_table,
    'left_field' => $id_field,
    'operator' => '=',
    'extra' => [
      [
        'field' => 'entity_table',
        'value' => 'civicrm_group',
        'numeric' => FALSE,
      ],
      [
        'field' => 'entity_id',
        'value' => $current_members_group_id,
        'numeric' => TRUE,
      ],
    ],
    'extra_type' => 'AND',
  ];

  /** @var \Drupal\views\Plugin\views\join\Sql $join */
  $join = \Drupal\views\Views::pluginManager('join')
    ->createInstance('standard', $configuration);

  $alias = $query->addRelationship('civicrm_mailing_group', $join, $base_table);
  if ($alias) {
    $query->addWhere(0, "$alias.entity_table", 'civicrm_group', '=');
    $query->addWhere(0, "$alias.entity_id", $current_members_group_id, '=');
  }

  // Prevent duplicate rows if a mailing matches multiple join rows.
  $query->distinct = TRUE;
}
