<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\views\ViewExecutableFactory;
use Drupal\webform\WebformSubmissionForm;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Hook implementations for forms.
 */
class ClubWebforms {

  use StringTranslationTrait;

 /**
  * Constructor for Hooks.
  */
  public function __construct(
    protected DateFormatterInterface $dateFormatter,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected MessengerInterface $messenger,
    protected AccountProxyInterface $currentUser,
    protected ViewExecutableFactory $view_executable
  ) {
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, $form_state, $form_id) {
    //\Drupal::messenger()->addStatus('Form ID: ' . $form_id);

    switch ($form_id) {
      // Shorten the default "delete confirmation" message to make if "friendlier" for users.
      case 'webform_submission_free_event_delete_form':
        $first_arg = (string) reset($title_args);
        // Get event title and remove "Submission #XXX".
        $event_name = explode(':', $first_arg)[0];
        
        $form['#title'] = $this->t('Cancel registration for @event', ['@event' => $event_name[0]]).
        // Remove type to remove the "Warning message" header.
        $form['warning']['#message_type'] = NULL;
        $form['warning']['#message_message'] = $this->t('Are you sure you want to delete registration for <strong> @event</strong>?', ['@event' => $event_name[0]]); 
        $form['description'] = NULL;
        break;

      // Warn if renewing membership and user is not logged-in user (can only happen for admins).
      case 'webform_submission_renew_membership_add_form':
        $user = $form['elements']['contact_pagebreak']['civicrm_1_contact_1_contact_existing']['#value'] ?? NULL;

        if ($user !== NULL && (int) $this->currentUser->id() !== (int) $user && $this->isCurrentAdmin()) {
          $this->messenger->addError($this->t('Form contains YOUR information. Use CiviCRM to manually renew membership for another user.'));
        }
        break;

      // Enforce read-only "From" name & email for authenticated users.
      case 'webform_submission_contact_us_add_form':
      case 'webform_submission_contact_form_add_form':
        if ($this->currentUser->isAuthenticated()) {
          if (isset($form['elements']['name'])) {
            $form['elements']['name']['#default_value'] = $this->currentUser->getDisplayName();
            $form['elements']['name']['#attributes']['readonly'] = 'readonly';
          }
          if (isset($form['elements']['email'])) {
            $form['elements']['email']['#default_value'] = $this->currentUser->getEmail();
            $form['elements']['email']['#attributes']['readonly'] = 'readonly';
          }
        }
        break;
    }

    // Ride registration - populate the form with source_entity info: Ride name and date.
    $form_object = $form_state->getFormObject();
    if ($form_object instanceof WebformSubmissionForm && $form_object->getWebform()->id() === 'ride_registration') {
      $source_entity = $form_object->getEntity()->getSourceEntity();

      // If webform is attached to a node.
      if ($source_entity instanceof NodeInterface) {
        $date_string = NULL;

        // "Ride" date is singular, get it from the node.
        if ($source_entity->bundle() === 'ride' && $source_entity->hasField('field_date')) {
          $date_string = $source_entity->get('field_date')->value;
        }
        // "Recurring ride" has multiple dates - get NEXT date from the "ride_dates" View.
        elseif ($source_entity->bundle() === 'recurring_ride') {
          $date_view = $this->entityTypeManager->getStorage('view')->load('ride_dates');
          if ($date_view) {
            $view = $this->viewExecutable->get($date_view);
            $view->setDisplay('register_next_recurring');
            $view->setArguments([$source_entity->id()]);
            $view->preExecute();
            $view->execute();

            if (!empty($view->result[0]->_entity) && $view->result[0]->_entity->hasField('field_date')) {
              $date_string = $view->result[0]->_entity->get('field_date')->value;
            }
          }
        }

        if (!empty($date_string)) {
          // Transform UTC date_string to site default timezone.
          $date_time = new DrupalDateTime($date_string, new \DateTimeZone('UTC'));
          $timestamp = $date_time->getTimestamp();

          // $ride_date is displayed on form; $date is saved to database for sorting.
          $form['elements']['ride_date']['#default_value'] = $this->dateFormatter->format($timestamp, 'custom', 'l, F j, Y \a\t g:i a');
          $form['elements']['date']['#default_value'] = $this->dateFormatter->format($timestamp, 'custom', 'Y-m-d');
        }
      }
    }
  }

  /**
   * Checks if the current user has an administrative club role.
   */
  protected function isCurrentAdmin(): bool {
    $admin_roles = ['administrator', 'site_admin', 'membership_coordinator'];
    return !empty(array_intersect($admin_roles, $this->currentUser->getRoles()));
  }

  /**
   * Implements hook_webform_submission_presave().
   */
  #[Hook('webform_submission_presave')]
  public function webformSubmissionPresave(WebformSubmissionInterface $webform_submission): void {
    // Unset "ride_date" as it's used for display only; "date" is saved to the database.
    $data = $webform_submission->getData();
    if (isset($data['ride_date'])) {
      unset($data['ride_date']);
      $webform_submission->setData($data);
    }
  }

}
