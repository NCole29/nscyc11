<?php

namespace Drupal\role_delegation\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\role_delegation\DelegatableRoles;
use Drupal\role_delegation\Plugin\Action\RoleDelegationAddRoleUser;
use Drupal\role_delegation\Plugin\Action\RoleDelegationRemoveRoleUser;
use Drupal\user\Plugin\Action\AddRoleUser;
use Drupal\user\Plugin\Action\RemoveRoleUser;
use Drupal\user\RoleInterface;
use Drupal\user\UserInterface;

/**
 * Hook implementations for role_delegation.
 */
class RoleDelegationHooks {

  use StringTranslationTrait;

  /**
   * Constructs a RoleDelegationHooks object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user.
   * @param \Drupal\role_delegation\DelegatableRoles $delegatableRoles
   *   The delegatable roles service.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected AccountInterface $currentUser,
    protected DelegatableRoles $delegatableRoles,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.role_delegation':
        $output = '<p>' . $this->t('This module allows site administrators to grant some roles the authority to assign selected roles to users, without them needing the <em>administer permissions</em> permission.') . '</p>';
        $output .= '<p>' . $this->t('It provides its own tab in the user profile so that roles can be assigned without needing access to the user edit form.') . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_delete().
   */
  #[Hook('user_role_delete')]
  public function userRoleDelete(RoleInterface $entity) {
    $permission = sprintf('assign %s role', $entity->id());
    $storage = $this->entityTypeManager->getStorage('user_role');
    /** @var array $roles */
    $roles = $storage->getQuery()
      ->condition('permissions.*', $permission)
      ->condition('id', $entity->id(), '<>')
      ->accessCheck(FALSE)
      ->execute();
    /** @var \Drupal\user\RoleInterface $role */
    foreach ($storage->loadMultiple($roles) as $role) {
      $role->revokePermission($permission);
      $role->save();
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave().
   */
  #[Hook('user_presave')]
  public function userPresave(UserInterface $entity) {
    if (!$entity->hasField('role_change')) {
      return;
    }
    $submitted_roles = [];
    foreach ($entity->role_change as $item) {
      $submitted_roles[] = $item->target_id;
    }
    // Change roles based on the field for role delegation.
    if ($submitted_roles !== DelegatableRoles::$emptyFieldValue) {
      $delegatable_roles = array_keys($this->delegatableRoles->getAssignableRoles($this->currentUser));
      // Of the roles that were submitted, only add ones that the user has
      // access to use.
      $add_roles = array_intersect($delegatable_roles, $submitted_roles);
      foreach ($add_roles as $id) {
        $entity->addRole($id);
      }
      // Any roles that the user has access to use and did not include in
      // submission are removals.
      $remove_roles = array_diff($delegatable_roles, $submitted_roles);
      foreach ($remove_roles as $id) {
        $entity->removeRole($id);
      }
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_load().
   */
  #[Hook('user_load')]
  public function userLoad(array $entities) {
    // This is a workaround for known limitations of computed fields: since
    // they are not stored, they are also not loaded with the user, so values
    // must be manually supplied. This allows us to later determine that an
    // empty field actually means intentional role removals, as opposed to
    // field data not being sent/no access to field.
    // Things may later with https://www.drupal.org/node/2392845.
    foreach ($entities as $user_entity) {
      if ($user_entity->hasField('role_change')) {
        $user_entity->set('role_change', DelegatableRoles::$emptyFieldValue);
      }
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter().
   */
  #[Hook('form_user_form_alter')]
  public function formUserFormAlter(array &$form, FormStateInterface $form_state, string $form_id) {
    // Add an entity builder for the user entity to ensure that it receives the
    // "empty" value when the field is not accessible.
    if (isset($form['role_change'])) {
      $form['#entity_builders'][] = 'role_delegation_user_form_builder';
      $form_display = $form_state->getStorage()['form_display'];
      assert($form_display instanceof EntityFormDisplayInterface);
      if ($form_display->getComponent('account')) {
        $form['role_change']['#group'] = 'account';
      }
    }
  }

  /**
   * Implements hook_field_widget_single_element_form_alter().
   */
  #[Hook('field_widget_single_element_form_alter')]
  public function fieldWidgetSingleElementFormAlter(array &$element, FormStateInterface $form_state, array $context) {
    /** @var \Drupal\Core\Field\FieldItemListInterface $items */
    $items = $context['items'];
    /** @var \Drupal\Core\Field\FieldDefinitionInterface $field_definition */
    $field_definition = $items->getFieldDefinition();
    // Since the field is computed, the default value of the form element will
    // be empty, so we need to adjust it.
    if ($field_definition->getTargetEntityTypeId() === 'user' && $field_definition->getName() === 'role_change' && isset($element['#options'])) {
      $roles_current = $items->getEntity()->getRoles();
      $roles_options = array_keys($element['#options']);
      $element['#default_value'] = array_intersect($roles_current, $roles_options);
    }
  }

  /**
   * Implements hook_options_list_alter().
   */
  #[Hook('options_list_alter')]
  public function optionsListAlter(array &$options, array $context) {
    /** @var \Drupal\Core\Field\FieldDefinitionInterface $field_definition */
    $field_definition = $context['fieldDefinition'];
    // By default, ALL the entities for a given type will be used for the
    // options on an entity reference field, but we only want the user to be
    // able to choose from the roles they can assign.
    if ($field_definition->getTargetEntityTypeId() === 'user' && $field_definition->getName() === 'role_change') {
      $options = $this->delegatableRoles->getAssignableRoles($this->currentUser);
    }
  }

  /**
   * Implements hook_entity_base_field_info().
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type) {
    $fields = [];
    if ($entity_type->id() === 'user') {
      $fields['role_change'] = BaseFieldDefinition::create('entity_reference')
        ->setLabel($this->t('Roles'))
        ->setSetting('target_type', 'user_role')
        ->setCardinality(BaseFieldDefinition::CARDINALITY_UNLIMITED)
        ->setComputed(TRUE)
        ->setDisplayOptions('form', [
          'type' => 'options_buttons',
          'weight' => 1,
        ])
        ->setSetting('handler', 'role_change:user_role')
        ->setDefaultValue(DelegatableRoles::$emptyFieldValue);
    }
    return $fields;
  }

  /**
   * Implements hook_entity_field_access().
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL) {
    if ($operation === 'edit' && $field_definition->getName() === 'role_change' && $field_definition->getTargetEntityTypeId() === 'user') {
      // Deny access if the user has access to the normal roles field.
      if ($account->hasPermission('administer permissions')) {
        return AccessResult::forbidden()->cachePerPermissions();
      }
      // Or if they don't have at least one role that allows them to delegate.
      if ($this->delegatableRoles->getAssignableRoles($account)) {
        return AccessResult::allowed()->cachePerPermissions();
      }
      return AccessResult::forbidden()->cachePerPermissions();
    }
    return AccessResult::neutral();
  }

  /**
   * Implements hook_entity_operation().
   *
   * The cacheability parameter was added in Drupal 11.3. It is optional so
   * that the hook keeps working on older supported core versions.
   */
  #[Hook('entity_operation')]
  public function entityOperation(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL) {
    $operations = [];
    if (!$entity instanceof UserInterface) {
      return $operations;
    }
    $url = Url::fromRoute('role_delegation.edit_form', [
      'user' => $entity->id(),
    ]);
    // Check if the current user has access to the role_delegation edit form.
    $access = $url->access(NULL, TRUE);
    $cacheability?->addCacheableDependency($access);
    if ($access->isAllowed()) {
      $operations['role_delegation'] = [
        'title' => $this->t('Roles'),
        'weight' => 210,
        'url' => $url,
      ];
    }
    return $operations;
  }

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data) {
    $data['users']['user_bulk_form']['field']['id'] = 'role_delegation_user_bulk_form';
  }

  /**
   * Implements hook_action_info_alter().
   */
  #[Hook('action_info_alter')]
  public function actionInfoAlter(&$definitions) {
    // Override the addRoleUser and RemoveRoleUser action, so those actions also
    // work without the 'administer users' permission. If another module has
    // already swapped out those classes, though, we'll be polite and do
    // nothing.
    foreach ($definitions as &$definition) {
      if ($definition['id'] === 'user_add_role_action' && $definition['class'] === AddRoleUser::class) {
        $definition['class'] = RoleDelegationAddRoleUser::class;
      }
      if ($definition['id'] === 'user_remove_role_action' && $definition['class'] === RemoveRoleUser::class) {
        $definition['class'] = RoleDelegationRemoveRoleUser::class;
      }
    }
  }

}
