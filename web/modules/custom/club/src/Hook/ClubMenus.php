<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for menus and links.
 */
final class ClubMenus {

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
    // Content > Media: remove 'Add media' button.
    unset($local_actions['media.add']);
    // Menus: remove 'Add link' button.
    unset($local_actions['entity.menu.add_link_form']);
  }

  /**
   * Implements hook_menu_local_tasks_alter().
   */
  #[Hook('menu_local_tasks_alter')]
  public function menuLocalTasksAlter(
    array &$data, 
    string $route_name, 
    RefinableCacheableDependencyInterface &$cacheability
  ): void {
    switch ($route_name) {
      // Hide test tab and hide or rename "Results" to "Registrations".
      case 'entity.node.canonical':
        if (isset($data['tabs'][0]['entity.node.webform.test_form'])) {
          $data['tabs'][0]['entity.node.webform.test_form']['#access'] = FALSE;
        }

        if (isset($data['tabs'][0]['entity.node.webform.results'])) {
          $node = $this->routeMatch->getParameter('node');

          if ($node instanceof NodeInterface) {
            $cacheability->addCacheableDependency($node);

            if (in_array($node->bundle(), ['event', 'ride', 'webform'], TRUE)) {
              $hide_results = ($node->hasField('field_webform') && $node->get('field_webform')->isEmpty())
                || isset($data['tabs'][0]['views_view:view.civicrm_contributions.contributions_per_node']);

              if ($hide_results) {
                $data['tabs'][0]['entity.node.webform.results']['#access'] = FALSE;
              }
              else {
                $data['tabs'][0]['entity.node.webform.results']['#link']['title'] = $this->t('Registrations');
              }
            }
          }
        }
        break;

      case 'entity.user.canonical':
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

      case 'view.civicrm_contributions.contributions_per_node':
        if (isset($data['tabs'][0]['entity.node.webform.results'])) {
          $data['tabs'][0]['entity.node.webform.results']['#access'] = FALSE;
        }
        break;

      case 'view.events_free.free_events':
      case 'view.club_route_blocks.my_rides':
      case 'view.user_account.my_events':
      case 'view.user_account.my_payments':
        // Change tab title on the "My Accounts" page (when viewing all other tabs).
        if (isset($data['tabs'][0]['entity.user.canonical'])) {
          $data['tabs'][0]['entity.user.canonical']['#link']['title'] = $this->t('Member Info');
          unset($data['tabs'][0]['entity.user.edit_form']);
        }
        break;
    }
  }

  /**
   * Implements hook_preprocess_menu().
   */
  #[Hook('preprocess_menu')]
  public function preprocessMenu(array &$variables): void {
    if (($variables['menu_name'] ?? '') !== 'main' || empty($variables['items'])) {
      return;
    }
    $variables['#cache']['contexts'][] = 'user.permissions';
    $this->alterMenuItems($variables['items']);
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

  /**
   * Recursively replaces 'Home' front-page links with an icon.
   */
  private function alterMenuItems(array &$items): void {
    foreach ($items as &$item) {
      if (
        isset($item['url'], $item['title']) &&
        $item['url'] instanceof Url &&
        $item['url']->isRouted() &&
        $item['url']->getRouteName() === '<front>' &&
        (string) $item['title'] === 'Home'
      ) {
        $options = $item['url']->getOptions();
        $options['attributes']['class'][] = 'home-button';
        $options['attributes']['aria-label'] = $this->t('Home');
        $item['url']->setOptions($options);

        $item['title'] = Markup::create('<i class="fa fa-home fa-lg" aria-hidden="true"></i>');
      }

      if (!empty($item['below']) && is_array($item['below'])) {
        $this->alterMenuItems($item['below']);
      }
    }
    unset($item);
  }

}
