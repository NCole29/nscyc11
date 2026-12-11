<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Form for cancelling or un-cancelling scheduled rides.
 */
class RideCancellationForm extends FormBase {

  use AutowireTrait;

  /**
   * Constructs a RideCancellationForm instance.
   */
  public function __construct(
    protected AccountInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'cancel_ride_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['instructions'] = [
      '#type' => 'markup',
      '#markup' => '<h4>' . $this->t('Rides scheduled within the <u>next</u> two weeks may be cancelled.') . '</h4>'
      . '<p>' . $this->t('<strong>** Cancelled **</strong> immediately appears on calendar displays. The cancellation notice (top of the home page) displays until 4 hours after the ride start, and no earlier than 4 days before the ride start.') . '</p>'
      . '<p>' . $this->t('To <strong>undo</strong> a cancellation, select the ride and uncheck the cancel box.') . '</p>',
    ];

    $form['layout'] = [
      '#type' => 'fieldset',
    ];

    $has_selector = FALSE;

    if ($this->currentUser->hasPermission('cancel any ride')) {
      $has_selector = TRUE;
      $form['layout']['ride'] = [
        '#type' => 'entity_autocomplete',
        '#title' => $this->t('Ride name'),
        '#description' => $this->t('Enter part of the ride name and select from list.'),
        '#target_type' => 'node',
        '#required' => TRUE,
        '#selection_handler' => 'views',
        '#selection_settings' => [
          'view' => [
            'view_name' => 'club_ride_dates',
            'display_name' => 'all_next_rides',
            'arguments' => [],
          ],
        ],
      ];
    }
    elseif ($this->currentUser->hasPermission('cancel own ride')) {
      $has_selector = TRUE;
      $form['layout']['select_one'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t('Select one ride. Separate fields are needed due to how recurring dates are stored.') . '</p>',
      ];
      $form['layout']['ride'] = [
        '#type' => 'entity_autocomplete',
        '#title' => $this->t('Non-recurring ride'),
        '#description' => $this->t('Enter part of the ride name and select from list.'),
        '#target_type' => 'node',
        '#required' => FALSE,
        '#selection_handler' => 'views',
        '#selection_settings' => [
          'view' => [
            'view_name' => 'club_ride_dates',
            'display_name' => 'own_next_rides',
            'arguments' => [],
          ],
        ],
      ];
      $form['layout']['recur_ride'] = [
        '#type' => 'entity_autocomplete',
        '#title' => $this->t('Recurring ride'),
        '#description' => $this->t('Enter part of the ride name and select from list.'),
        '#target_type' => 'node',
        '#required' => FALSE,
        '#selection_handler' => 'views',
        '#selection_settings' => [
          'view' => [
            'view_name' => 'club_ride_dates',
            'display_name' => 'own_next_recurring',
            'arguments' => [],
          ],
        ],
      ];
    }

    if (!$has_selector) {
      $form['layout']['no_access'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t('You do not have permission to cancel rides.') . '</p>',
      ];
      return $form;
    }

    $form['layout']['cancel'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Cancel'),
      '#default_value' => 1,
    ];

    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Submit'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    // When both ride_leader fields are present, enforce selecting one only.
    if (isset($form['layout']['ride']) && isset($form['layout']['recur_ride'])) {
      $ride = $form_state->getValue('ride');
      $recur_ride = $form_state->getValue('recur_ride');

      if (empty($ride) && empty($recur_ride)) {
        $form_state->setErrorByName('ride', $this->t('Select either a non-recurring ride or a recurring ride.'));
      }
      elseif (!empty($ride) && !empty($recur_ride)) {
        $form_state->setErrorByName('recur_ride', $this->t('Select only one ride across the non-recurring and recurring fields.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $node_storage = $this->entityTypeManager->getStorage('node');
    $nid = $form_state->getValue('ride') ?: $form_state->getValue('recur_ride');

    if (empty($nid)) {
      $this->messenger()->addError($this->t('No ride was selected.'));
      return;
    }

    /** @var \Drupal\node\NodeInterface|null $node */
    $node = $node_storage->load($nid);
    if (!$node) {
      $this->messenger()->addError($this->t('The selected ride could not be loaded.'));
      return;
    }

    if (!$node->hasField('field_cancel')) {
      $this->messenger()->addError($this->t('The selected ride does not support cancellation status.'));
      return;
    }

    $cancel = (int) (bool) $form_state->getValue('cancel');
    $node->set('field_cancel', $cancel);
    $node->save();

    $ride_name = $node->getTitle();

    if ($cancel === 1) {
      $this->messenger()->addStatus($this->t('@ride has been canceled.', ['@ride' => $ride_name]));
    } 
    else {
      $this->messenger()->addStatus($this->t('@ride cancellation is undone.', ['@ride' => $ride_name]));
    }

    $form_state->setRedirect('<front>');
  }

}