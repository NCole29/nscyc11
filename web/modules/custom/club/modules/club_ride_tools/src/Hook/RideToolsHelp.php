<?php

namespace Drupal\club_ride_tools\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for club_ride_tools.
 */
class RideToolsHelp {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function rideHelp($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.club_ride_tools':
        $output = '';
        $output .= '<h2>' . $this->t('About') . '</h2>';
        $output .= '<p>' . $this->t('The <strong>Club Ride Tools module</strong> provides integration with RideWithGPS plus features to manage rides (available from "Ride tools" on the Administration menu).') . '</p>';

        $output .= '<h2>' . $this->t('Uses') . '</h2>';
        $output .= '<dl>';

        $output .= '<dt>' . $this->t('<strong>RWGPS Integration</strong>') . '</dt>';
        $output .= '<dd>';
        $output .= '<p>' . $this->t('The rides content types (<strong>Ride</strong> and <strong>Recurring Ride</strong>) include a field for entering one or more RWGPS route numbers. When a ride is saved, custom code retrieves RWGPS information (route name, distance, elevation, creation and change dates) via a RWGPS API call. These data are saved to a "club route" table in the Drupal database and displayed on ride pages.') . '</p>';
        $output .= '<p>' . $this->t('This requires a <a href="https://ridewithgps.com/api">RWGPS API key</a> which can be entered into site configuration using the RWGPS API key link below.') . '</p>';
        $output .= '</dd>';

        $output .= '<dt>' . $this->t('<strong>Ride Tools</strong>') . '</dt>';
        $output .= '<dd>';
        $output .= '<p>' . $this->t('<strong>Cancel ride</strong> adds a cancellation notice to the top of the home page, the calendar, and the list of rides on the home page.') . '</p>';
        $output .= '<p>' . $this->t('<strong>Nonmember waiver</strong> opens a webform to collect nonmember names and emails, if a paper waiver form is used at ride starts. Submitting this form automatically sends a follow-up email to the nonmember. To customize this automated email, go to Structure &gt; Webforms &gt; Nonmembers &gt; Settings &gt; Email/Handlers.') . '</p>';
        $output .= '<p>' . $this->t('<strong>View ride schedule</strong> provides a list of all calendar dates linked with scheduled rides, enabling users to quickly identify available dates. This tool can be used for advance planning by assigning ride leaders to dates before a full ride page is created.') . '</p>';
        $output .= '</dd>';

        $output .= '</dl>';

        $output .= '<h3>' . $this->t('This module includes') . '</h3>';
        $output .= '<p>' . $this->t('Two custom entities mostly operate "behind the scenes":') . '</p>';
        $output .= '<ul>';
        $output .= '<li>' . $this->t('<strong>Club route</strong> stores data retrieved from RWGPS.') . '</li>';
        $output .= '<li>' . $this->t('<strong>Club schedule</strong> stores calendar dates. The data table is initially populated with three years of calendar dates. Over time, additional dates can be added with the <em>Add schedule dates</em> link below. The "Ride Schedule" View joins calendar dates with nonrecurring ride dates.') . '</li>';
        $output .= '</ul>';

        return $output;
    }

    return NULL;
  }

}
