<?php
declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hook implementations for forms.
 */
class ClubForms {

  use StringTranslationTrait;

 /**
  * Constructor for Hooks.
  */
  public function __construct(
    protected ConfigFactoryInterface $config,
    protected AccountProxyInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected MessengerInterface $messenger,
    protected RouteMatchInterface $routeMatch,
    protected RequestStack $requestStack
  ) {
  }

  /**
   * Implements hook_form_node_form_alter().
   */
  #[Hook('form_node_form_alter')]
  public function nodeFormAlter(&$form, $form_state, $form_id) {
    $form_object = $form_state->getFormObject();

    $node = $form_object->getEntity();
    if (!$node instanceof NodeInterface) {
      return;
    }

    $nodeType = $node->bundle();
    $operation = $form_object->getOperation();
    
    switch ($nodeType) {
      case 'event':
        $this->updatePageAccessLabel($form);

        if ($operation === 'edit' && $this->pastDate($node)) {
          $form['custom_message'] = [
            '#type' => 'markup',
            '#markup' => '<div class="messages messages--error">' . 
              $this->t('You are editing an event that has already occurred. 
              Please exit the form and CLONE the event.') . '</div>',
            '#weight' => -10, 
          ];
        }

        // Load only free and paid event webforms in array, if enabled and not template.
        if (isset($form['field_webform'])) {
          $this->filterEventWebforms($form);
        }
        break;

      case 'page':
      case 'webform':
        $this->updatePageAccessLabel($form);
        break;

      case 'ride':
      case 'recurring_ride':
         if (isset($form['field_ride_leader']['widget']['add_more'])) {
          $form['field_ride_leader']['widget']['add_more']['#value'] = $this->t('Add another leader');
        }
    
        // Disable Route field if RWGPS API key is empty.
        $rwgps = $this->config->get('club.adminsettings')->get('rwgps_api');
        if (!$rwgps && isset($form['field_rwgps_routes'])) {
          $form['field_rwgps_routes']['#disabled'] = TRUE;
          $form['field_rwgps_routes']['widget']['#title'] = $this->t('RWGPS Routes - Please enter a <a href=":url">RWGPS API key</a> to 
          enable this field. The RideTools module is required.', [':url' => Url::fromRoute('club_ride_tools.rwgps_api')->toString(), 
          ]);
        }

        if ($nodeType === 'ride') {
          if ($operation !== 'quick_node_clone' && isset($form['field_cancel'])) {
            $form['field_cancel']['#disabled'] = TRUE;
          }

          if ($operation === 'edit' && $this->pastDate($node)) {
            $form['custom_message'] = [
              '#type' => 'markup',
              '#markup' => '<div class="messages messages--error">' . $this->t('You are editing a ride that has already occurred. 
                 Please exit the form and CLONE the ride.') . '</div>',
              '#weight' => -10, 
            ];
          }
          } elseif ($nodeType === 'recurring_ride') {
              if (isset($form['field_datetime']['widget']['add_more'])) {
                $form['field_datetime']['widget']['add_more']['#value'] = $this->t('Add another date');
              }
             
              if ($operation === 'quick_node_clone') {
                  $form['custom_message'] = [
                    '#type' => 'markup',
                    '#markup' => '<div class="messages messages--error">' . $this->t("DO NOT CLONE to add dates to this ride for the current 
                        year, exit this form and EDIT the ride. <br>Add dates by extending the 'Ends on' date. See HOW TO ADD AND EDIT 
                        RECURRING DATES for dates that do not follow a standard recurring rule.<br>CLONING is okay to copy this ride for 
                        the next year.") . '</div>',
                    '#weight' => -10, 
                  ];
              }

        }

        $form['#validate'][] = [static::class, 'rideRewriteErrors'];
        break;
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for media_library_add_form_upload.
   */
  #[Hook('form_media_library_add_form_upload_alter')]
  public function mediaLibraryUploadAlter(array &$form, FormStateInterface $form_state): void {
    $this->messenger->addStatus($this->t('Images may be cropped. After choosing an image, click Preview. 
      Exit preview and move the crosshairs to obtain the desired focal point.'));
  }

  /**
   * Implements hook_form_FORM_ID_alter() for user_form.
   */
  #[Hook('form_user_form_alter')]
  public function userFormAlter(array &$form, FormStateInterface $form_state): void {
    $form_user = $form_state->getFormObject()->getEntity();

    // If editing Own account, hide name (it's set in CiviCRM), status, and roles.
    if ($form_user instanceof UserInterface && (int) $form_user->id() === (int) $this->currentUser->id()) {
      $form['account']['name']['#access'] = FALSE;
      $form['account']['status']['#access'] = FALSE;
      $form['account']['roles']['#access'] = FALSE;
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for user_login_form.
   */
  #[Hook('form_user_login_form_alter')]
  public function userLoginFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['pass']['#description'] = $this->t('Forgot your <a href=":url"><strong>password?</strong></a>', [
      ':url' => Url::fromRoute('user.pass')->toString(),
    ]);
  }

  /**
   * Implements hook_form_FORM_ID_alter() for user_pass (password reset form).
   */
  #[Hook('form_user_pass_alter')]
  public function userPassFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['custom_field'] = [
      '#markup' => $this->t('Be sure to check your spam or junk folder. If you do not find an email, 
       contact the <a href="/contact/membership"><strong>Membership Coordinator</strong></a>.<br> 
       Return to <a href=":login"><strong>Log in</strong></a> page.', [
        ':login' => Url::fromRoute('user.login')->toString(),
      ]),
    ];
  }  
   
  #[Hook('form_taxonomy_overview_terms_alter')]
  function positionsFormAlter(array &$form, FormStateInterface &$form_state, $form_id) {
    $path = $this->requestStack->getCurrentRequest()->getPathInfo();
    $arg = explode('/', $path);  // Get vocabulary name from path. 

    if ($arg[5] != "mailboxes") {
      return;
    }

    // Add fields to Mailboxes taxonomy listing.
    $form['terms']['#header'] = array_merge(array_slice($form['terms']['#header'], 0, 1, TRUE),
      [t('Mailbox')],
      [t('Disabled')],
      array_slice($form['terms']['#header'], 1, NULL, TRUE)
    );

    foreach ($form['terms'] as &$term) {
      if (is_array($term) && !empty($term['#term'])) {

        $disabled = ($term['#term']->get('field_disabled')->value == 1 ) ? "yes" : "-";

        $mailbox['Mailbox'] = [
          '#markup' => $term['#term']->get('field_mailbox')->value,
          '#type' => 'item',
        ];
        $dropped['Disabled'] = [
          '#markup' => $disabled,
          '#type' => 'item',
        ];
      
        $term = array_merge(
          array_slice($term, 0, 1, TRUE),
          $mailbox, $dropped,
          array_slice($term, 1, NULL, TRUE),
        );
      }
    }
  }

  /**
   * Custom validation callback to rewrite specific error messages.
   * Make the validation callback static so we don't break "Add another" buttons.
   */
  public static function rideRewriteErrors(array &$form, FormStateInterface $form_state) {
    // Prevent this logic from running on "Add another item" or other Ajax buttons.
    $trigger = $form_state->getTriggeringElement();
    if (!isset($trigger['#name']) || $trigger['#name'] !== 'op') {
      return;
    }

    $errors = $form_state->getErrors();
    if (empty($errors)) {
      return;
    }

    // Clear existing errors so we can rewrite them
    $form_state->clearErrors();

    foreach ($errors as $field_name => $error_message) {
      $text = (string) $error_message;

      // Multi-value field errors have keys like: field_my_field][0][value
      if (str_starts_with($field_name, 'field_ride_leader][')) {
        $form_state->setErrorByName($field_name, t('This person is not a ride leader or not a current member.'));
      }
      else if (str_contains($text, 'There are no content items matching')) {
        $form_state->setErrorByName($field_name, t('This is not an active ride start location.'));
      }
      else {
        $form_state->setErrorByName($field_name, $error_message);
      }
    }
  }
  
    /**
     * Checks if a node's field_date is strictly before today.
     */  
    public function pastDate($node) {
      //$now = \Drupal::service('date.formatter')->format(time(), 'custom', 'Y-m-d');
      $date = $node->get('field_date')->date;
      $now = new DrupalDateTime('now');

      if(!empty($date)) {
        $pastDate = (!is_null($date->format('Y-m-d')) and $date->format('Y-m-d') < $now->format('Y-m-d')) ;

        return $pastDate;
      }
    }

  /**
   * Changes '- None -' option label to '- All -' on field_page_access.
   */
  protected function updatePageAccessLabel(array &$form): void {
    if (isset($form['field_page_access']['widget']['#options']['_none'])) {
      $form['field_page_access']['widget']['#options']['_none'] = $this->t('- All -');
    }
  }

   /**
   * Filters field_webform options to active Free/Paid event webforms.
   */
  protected function filterEventWebforms(array &$form): void {
    $event_categories = ['Free event', 'Paid event'];
    $storage = $this->entityTypeManager->getStorage('webform');
    $webform_ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->execute();

    $event_webforms = [];
    if (!empty($webform_ids)) {
      /** @var \Drupal\webform\WebformInterface[] $webforms */
      $webforms = $storage->loadMultiple($webform_ids);

      foreach ($webforms as $id => $webform) {
        $categories = (array) $webform->get('categories');
        $category = $categories[0] ?? NULL;

        if (!$webform->isTemplate() && $webform->status() && in_array($category, $event_categories, TRUE)) {
          $event_webforms[$id] = [
            'title' => $webform->label(),
            'category' => $category,
          ];
        }
      }
	  }

    if (!empty($event_webforms)) {
      $categ = array_column($event_webforms, 'category');
      array_multisort($categ, SORT_ASC, $event_webforms);
    }

    $options = ['' => $this->t('- Select a form -')];

    foreach ($event_webforms as $id => $data) {
      $options[$id] = $this->t('@category - @title', [
        '@category' => $data['category'],
        '@title' => $data['title'],
      ]);
    }

    if (isset($form['field_webform']['widget']['#options'])) {
      $form['field_webform']['widget']['#options'] = $options;
    }
    elseif (isset($form['field_webform']['widget'][0]['target_id']['#options'])) {
      $form['field_webform']['widget'][0]['target_id']['#options'] = $options;
    }
  }

}
