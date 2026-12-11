<?php

declare(strict_types=1);

namespace Drupal\club_leader\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\Core\Utility\Error;

/**
 * Hook implementations for club_leader.
 */
class LeaderHelp {

  use StringTranslationTrait;

  public function __construct(
    protected RouteProviderInterface $routeProvider,
  ) {}

  #[Hook('help')]
  public function leaderHelp(string $route_name, RouteMatchInterface $route_match) {
    if ($route_name !== 'help.page.club_leader') {
      return NULL;
    }

    $positions_url = $this->safeRouteUrl('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => 'positions']);
    $leaders_edit_url = $this->safeRouteUrl('view.club_leaders.edit');
    $eligible_url = $this->safeRouteUrl('entity.view.edit_form', ['view' => 'club_leaders_eligible']);
    $current_leaders_url = $this->safeRouteUrl('view.club_leaders.current_leaders');

    $output = '';
    $output .= '<h2>' . $this->t('About') . '</h2>';
    $output .= '<p>' . $this->t("The <strong>Club Leader module</strong> tracks a club's leadership history and assigns Drupal roles to current leaders for the duration of their terms.") . '</p>';

    $output .= '<h2>' . $this->t('Uses') . '</h2>';
    $output .= '<dl>';

    $output .= '<dt>' . $this->t('Club positions taxonomy') . '</dt>';
    $output .= '<dd>';
    $output .= '<p>' . $this->t('Use the <a href=":positions">Club positions</a> taxonomy to define, categorize, and organize club positions. Leaders appear on web pages in the order of positions in the taxonomy; drag and drop terms to change display order.', [
      ':positions' => $positions_url,
    ]) . '</p>';
    $output .= '<p>' . $this->t('Check the <strong>Disabled</strong> box to prevent a position from being assigned in the future. Do not delete positions that have been used previously, as deleting them removes those positions from past leader displays.') . '</p>';
    $output .= '</dd>';

    $output .= '<dt>' . $this->t('Add Club leaders') . '</dt>';
    $output .= '<dd>';
    $output .= '<p>' . $this->t('Add club leaders by going to <a href=":leaders">People &gt; Club leaders</a> and selecting <strong>Add leader</strong>.', [
      ':leaders' => $leaders_edit_url,
    ]) . '</p>';
    $output .= '<p>' . $this->t('Fields:') . '</p>';
    $output .= '<ul>';
    $output .= '<li>' . $this->t('<strong>Name (Autocomplete field):</strong> Searches existing Drupal user accounts. Selection is restricted via the <a href=":eligible">Club leaders eligible</a> view so only eligible accounts are chosen when adding a leader.', [
      ':eligible' => $eligible_url,
    ]) . '</li>';
    $output .= '<li>' . $this->t('<strong>Edited name (Text field):</strong> Available when editing a leader record to standardize the displayed name (such as formal names or capitalization). When populated, this value takes precedence for display and supports historical or imported records (such as via Feeds).') . '</li>';
    $output .= '<li>' . $this->t("<strong>Start and end dates:</strong> Define each leadership term's window, distinguishing current from past leaders and controlling role assignment. Create a new record for each term when a leader is re-elected rather than extending the end date.") . '</li>';
    $output .= '</ul>';
    $output .= '</dd>';

    $output .= '<dt>' . $this->t('View Club leaders') . '</dt>';
    $output .= '<dd>' . $this->t('The <a href=":viewcl">Club Leaders</a> view provides public leader listings (such as <code>/club-leaders</code> with current and past tabs); add a menu link if needed.', [
      ':viewcl' => $current_leaders_url,
    ]) . '</dd>';

    $output .= '</dl>';

    $output .= '<h3>' . $this->t('This module includes') . '</h3>';
    $output .= '<ul>';
    $output .= '<li>' . $this->t('The <strong>ClubLeader</strong> custom entity.') . '</li>';
    $output .= '<li>' . $this->t('Form alterations to customize the <em>Club positions</em> taxonomy overview and hide the edited name field when creating a new record.') . '</li>';
    $output .= '<li>' . $this->t('Save and delete handlers that assign or remove Drupal roles based on position configuration and term dates.') . '</li>';
    $output .= '</ul>';

    return $output;
  }

  /**
   * Safely generates a URL string for a route if it exists.
   */
  protected function safeRouteUrl(string $route_name, array $route_parameters = [], array $options = []): string {
    try {
      // Verify the route exists before generating the URL.
      $this->routeProvider->getRouteByName($route_name);
      return Url::fromRoute($route_name, $route_parameters, $options)->toString();
    }
    catch (RouteNotFoundException) {
      return '#';
    }
  }
}
