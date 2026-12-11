<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * Provides a settings landing form for club_route Field UI tabs.
 *
 * @ingroup club_ride_tools
 */
class ClubRouteSettingsForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'club_ride_tools_route_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $fields_link = Link::fromTextAndUrl(
      $this->t('Manage fields'),
      Url::fromUserInput('/admin/structure/club_route/fields')
    )->toString();

    $form_display_link = Link::fromTextAndUrl(
      $this->t('Manage form display'),
      Url::fromUserInput('/admin/structure/club_route/form-display')
    )->toString();

    $display_link = Link::fromTextAndUrl(
      $this->t('Manage display'),
      Url::fromUserInput('/admin/structure/club_route/display')
    )->toString();

    $form['route_settings'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t(
        'Manage fields, form, and display for club routes. Base fields are not listed on the @fields_tab tab because they cannot be deleted; they are listed on the @form_display_tab and @display_tab tabs. New fields may be added on the @fields_tab tab.',
        [
          '@fields_tab' => $fields_link,
          '@form_display_tab' => $form_display_link,
          '@display_tab' => $display_link,
        ]
      ) . '</p>',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // No settings are saved on this landing form.
  }

}
