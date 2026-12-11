<?php

declare(strict_types=1);

namespace Drupal\club\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * Listens to the dynamic route events for the club module.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    // Custom access to webform_civicrm submissions.
    $routes = [
      'view.civicrm_contributions.contributions_per_node',
      'entity.node.webform.results_submissions',
    ];

    foreach ($routes as $route_name) {
      if ($route = $collection->get($route_name)) {
        $route->setRequirement('_webform_submissions_access', 'TRUE');
      }
    }

    // Restrict routes generated for views.view.club_member_directory to
    // eligible members who have not opted out.
    foreach ($collection->all() as $route_name => $route) {
      if (str_starts_with($route_name, 'view.club_member_directory.')) {
        $route->setRequirement('_custom_access', 'club.member_directory_access_checker:access');
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events = parent::getSubscribedEvents();
    // Run after Views (priority -175) so View routes exist in $collection.
    $events[RoutingEvents::ALTER] = ['onAlterRoutes', -200];
    return $events;
  }

}
