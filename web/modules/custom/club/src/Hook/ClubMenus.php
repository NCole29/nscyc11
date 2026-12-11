<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for menus and links.
 */
class ClubMenus {

  use StringTranslationTrait;

  /**
   * Constructor for ClubMenus Hooks.
   */
  public function __construct(
    protected Connection $connection,
    protected AccountProxyInterface $currentUser,
    protected MessengerInterface $messenger,
    protected ModuleHandlerInterface $moduleHandler,
    protected RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Implements hook_link_alter().
   */
  #[Hook('link_alter')]
  public function linkAlter(array &$variables): void {
    // Change 'Home' links pointing to <front> to a FontAwesome icon.
    if (
      isset($variables['url'], $variables['text']) &&
      $variables['url']->isRouted() &&
      $variables['url']->getRouteName() === '<front>' &&
      (string) $variables['text'] === 'Home'
    ) {
      $variables['options']['attributes']['class'][] = 'home-button';
      $variables['options']['attributes']['aria-label'] = $this->t('Home');
      $variables['text'] = Markup::create('<i class="fa fa-home fa-lg" aria-hidden="true"></i>');
    }
  }

  /**
   * Implements hook_local_tasks_alter().
   */
  #[Hook('local_tasks_alter')]
  public function localTasksAlter(array &$local_tasks): void {
    // Hide tabs above Login form.
    unset($local_tasks['user.pass']);
  }

  /**
   * Implements hook_menu_local_actions_alter().
   */
  #[Hook('menu_local_actions_alter')]
  public function menuLocalActionsAlter(array &$local_actions): void {
    // People > List: remove 'Add user' button (managed through memberships).
    unset($local_actions['user_admin_create']);
    // People > Event participants: remove 'Add participant' button.
    unset($local_actions['civicrm.civicrm_participant_add']);
    // People > Contacts: remove 'New contact' button.
    unset($local_actions['civicrm.civicrm_contact_add']);
  }
  
  /**
   * Implements hook_menu_local_tasks_alter().
   */
  #[Hook('menu_local_tasks_alter')]
  public function menuLocalTasksAlter(array &$data, string $route_name, RefinableCacheableDependencyInterface &$cacheability): void {
    switch ($route_name) {
      // Hide test and hide or rename "Results" to "Registrations".
      case 'entity.node.canonical':
        if (isset($data['tabs'][0]['entity.node.webform.test_form'])) {
          $data['tabs'][0]['entity.node.webform.test_form']['#access'] = FALSE;
        }

        // Check if the webform results tab exists.
        if (isset($data['tabs'][0]['entity.node.webform.results'])) {
          $node = $this->routeMatch->getParameter('node');

          if ($node instanceof NodeInterface) {
            // Ensure the tab cache varies when the node is updated.
            $cacheability->addCacheableDependency($node);

            // Hide the tab if the webform field is empty, else rename it.
            if (in_array($node->bundle(), ['event', 'ride', 'webform'], TRUE)) {
              if ($node->hasField('field_webform') && $node->get('field_webform')->isEmpty()) {
                $data['tabs'][0]['entity.node.webform.results']['#access'] = FALSE;
              }
              elseif (isset($data['tabs'][0]['views_view:view.civicrm_contributions.contributions_per_node'])) {
                // Hide default tab for submissions if tab exists from View of CiviCRM Contributions.
                $data['tabs'][0]['entity.node.webform.results']['#access'] = FALSE;
              }
              $data['tabs'][0]['entity.node.webform.results']['#link']['title'] = $this->t('Registrations');
            }
          }
        }
        break;

      case 'view.civicrm_contributions.contributions_per_node':
        if (isset($data['tabs'][0]['entity.node.webform.results'])) {
          $data['tabs'][0]['entity.node.webform.results']['#access'] = FALSE;
        }
        break;

      case 'entity.user.canonical':
        // Remove tabs from the user account page.
        unset(
          $data['tabs'][0]['entity.user.edit_form'],
          $data['tabs'][0]['entity.webform_submission.user'],
          $data['tabs'][0]['devel.entities:user.devel_tab'],
          $data['tabs'][0]['role_delegation.edit_form'],
          $data['tabs'][0]['tac_lite.user_access'],
          $data['tabs'][0]['views_view:view.scheduler_scheduled_content.user_page'],
          $data['tabs'][0]['views_view:view.scheduler_scheduled_media.user_page']
        );

        if (isset($data['tabs'][0]['entity.user.canonical'])) {
          $data['tabs'][0]['entity.user.canonical']['#link']['title'] = $this->t('Member Info');
        }
		
        // Check membership status only when viewing one's own account page.
        if ($this->moduleHandler->moduleExists('civicrm')) {
          $cacheability->addCacheContexts(['user']);
          $user_id = $this->currentUser->id();
          $viewed_user_id = $this->routeMatch->getRawParameter('user');

          if ($user_id && (string) $user_id === (string) $viewed_user_id) {
            $this->checkMembership($user_id);
          }
        }
        break;
       
      case 'view.events_free.free_events':
      case 'view.ride_routes.my_rides':
      case 'view.user_account.my_events':
      case 'view.user_account.my_payments':
        // Change tab title on the "My Accounts" page (when viewing all other tabs).
        if (isset($data['tabs'][0]['entity.user.canonical'])) {
          $data['tabs'][0]['entity.user.canonical']['#link']['title'] = $this->t('Member Info');
        }
        break;
    }
  }

  /**
   * Implements hook_preprocess_menu().
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    // Convert menu title to HTML if it contains FontAwesome icon classes.
    foreach ($variables['items'] as $menu_id => $menu) {
      if (isset($menu['title']) && is_string($menu['title'])) {
        $title = $menu['title'];
        if (str_contains($title, 'fas fa-') || str_contains($title, 'fab fa-') || str_contains($title, 'fa fa-')) {
          $escaped_classes = Html::escape($title);
          $variables['items'][$menu_id]['title'] = Markup::create('<i class="' . $escaped_classes . '" aria-hidden="true"></i>');
        }
      }
    }
  }
  
  /**
   * Checks CiviCRM membership status and warns the user if not current.
   */
  protected function checkMembership(int|string $user_id): void {
    $contact_id = $this->connection->select('civicrm_uf_match', 'ufm')
      ->fields('ufm', ['contact_id'])
      ->condition('ufm.uf_id', $user_id)
      ->execute()
      ->fetchField();

    if ($contact_id) {
      // Order by status_id ASC so active/new memberships (1, 2) take precedence.
      $status_id = $this->connection->select('civicrm_membership', 'cm')
        ->fields('cm', ['status_id'])
        ->condition('cm.contact_id', $contact_id)
        ->orderBy('cm.status_id', 'ASC')
        ->execute()
        ->fetchField();

      if ($status_id !== FALSE && (int) $status_id > 2) {
        $this->messenger->addError($this->t('Your membership is not current. See MEMBERSHIP INFO at lower left of this page.'));
      }
    }
  }
  
}
