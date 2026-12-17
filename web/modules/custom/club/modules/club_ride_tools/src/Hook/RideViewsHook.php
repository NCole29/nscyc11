<?php

declare(strict_types=1);

namespace Drupal\club_ride_tools\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

/**
 * Views hook implementations for club_ride_tools.
 */
class RideViewsHook {
  /**
   * Implements hook_views_query_alter().
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if ($view->id() !== 'club_ride_dates') {
      return;
    }

    $allowed_displays = ['all_next_leaders', 'all_past_leaders'];
    if (!in_array($view->current_display, $allowed_displays, TRUE)) {
      return;
    }

    if (!$query instanceof Sql || empty($query->where[0]['conditions'])) {
      return;
    }

    $leader_conditions = [];

    foreach ($query->where[0]['conditions'] as $key => $condition) {
      // Match the two field_ride_leader conditions (direct + via field_recurid relationship).
      if (is_string($condition['field']) && str_contains($condition['field'], 'field_ride_leader_target_id')) {
        $leader_conditions[] = $condition;
        unset($query->where[0]['conditions'][$key]);
      }
    }

    if (count($leader_conditions) === 2) {
      $or_group = $query->setWhereGroup('OR');
      foreach ($leader_conditions as $condition) {
        $query->addWhere(
          $or_group,
          $condition['field'],
          $condition['value'] ?? NULL,
          $condition['operator'] ?? '='
        );
      }
    }
  }

}
