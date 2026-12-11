<?php

namespace Drupal\club_ride_tools\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;

/**
 * Form for selecting a past ride to enter non-member waivers.
 */
class NonmemberForm extends FormBase {

  use AutowireTrait;

  /**
   * Constructs a NonmemberForm instance.
   */
  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'nonmember_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#cache']['contexts'][] = 'user.permissions';
    $form['instructions'] = [
      '#type' => 'markup',
      '#markup' => '<h4>' . $this->t('Rides scheduled within the <u>last 5 days</u> may be selected.') . '</h4>',
    ];

    $form['layout'] = [
      '#type' => 'fieldset',
    ];

    $has_selector = FALSE;

    if ($this->currentUser->hasPermission('enter waivers any ride')) {
      $has_selector = TRUE;
      $form['layout']['ride'] = [
        '#type' => 'entity_autocomplete',
        '#title' => $this->t('Ride name'),
        '#description' => $this->t('Enter part of the ride name and select from list. Recurring rides appear first, alphabetically, followed by non-recurring rides.'),
        '#target_type' => 'node',
        '#required' => TRUE,
        '#selection_handler' => 'views',
        '#selection_settings' => [
          'view' => [
            'view_name' => 'club_ride_dates',
            'display_name' => 'all_past_rides',
            'arguments' => [],
          ],
        ],
      ];
    }
    elseif ($this->currentUser->hasPermission('enter waivers own ride')) {
      // Ride leaders use two fields because recurring dates join with
      // recurring rides and filter by ride leader.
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
            'display_name' => 'own_past_rides',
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
            'display_name' => 'own_past_recurring',
            'arguments' => [],
          ],
        ],
      ];
    }

    if (!$has_selector) {
      $form['layout']['no_access'] = [
        '#type' => 'markup',
        '#markup' => '<p>' . $this->t('You do not have permission to enter waiver forms.') . '</p>',
      ];
      return $form;
    }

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
    $node = $this->entityTypeManager->getStorage('node')->load($nid);
    if (!$node) {
      $this->messenger()->addError($this->t('The selected ride could not be loaded.'));
      return;
    }

    $ride_name = $node->getTitle();
    $ride_date = '';
    if ($node->hasField('field_date') && !$node->get('field_date')->isEmpty()) {
      $ride_date = $node->get('field_date')->date?->format('Y-m-d') ?? '';
    }

    $url = Url::fromUserInput('/nonmembers', [
      'query' => [
        'ride' => $ride_name,
        'ride_date' => $ride_date,
      ],
    ]);
   
    /* Query fields if using enter-waiver form
    'civicrm_1_activity_1_activity_subject' => $ride_name,
    'civicrm_1_activity_1_activity_activity_date_time' => $ride_date,
    */
    $form_state->setRedirectUrl($url);
  }

}
