<?php

namespace Drupal\club_leader\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * Provides the base Field UI settings landing form for club leaders.
 *
 * @ingroup club
 */
class ClubLeaderSettingsForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'club_leader_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $fields_link = Link::fromTextAndUrl(
      $this->t('Manage fields'),
      Url::fromRoute('entity.club_leader.field_ui_fields')
    )->toString();

    $form_display_link = Link::fromTextAndUrl(
      $this->t('Manage form display'),
      Url::fromRoute('entity.entity_form_display.club_leader.default')
    )->toString();

    $view_display_link = Link::fromTextAndUrl(
      $this->t('Manage display'),
      Url::fromRoute('entity.entity_view_display.club_leader.default')
    )->toString();

    $form['intro'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('Manage fields, form, and display for club leaders.') . '</p>'
      . '<p>' . $this->t('Base fields are not listed on the @fields tab because they cannot be deleted; they are listed on the @form_display and @view_display tabs.', [
        '@fields' => $fields_link,
        '@form_display' => $form_display_link,
        '@view_display' => $view_display_link,
      ]) . '</p>'
      . '<p>' . $this->t('New fields may be added on the @fields tab.', [
        '@fields' => $fields_link,
      ]) . '</p>',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    //   // Field UI base route landing form; no settings submitted here.
  }
}
