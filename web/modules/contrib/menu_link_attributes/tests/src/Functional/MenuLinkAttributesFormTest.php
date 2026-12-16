<?php

namespace Drupal\Tests\menu_link_attributes\Functional;

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the menu_link_attributes UI.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class MenuLinkAttributesFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'menu_link_content',
    'menu_link_attributes',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests attributes are saved correctly when editing a menu link.
   */
  public function testMenuLinkAttributesForm(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'link to any page',
      'use menu link attributes',
    ]));

    $menu_link = MenuLinkContent::create([
      'title' => 'Menu link test',
      'provider' => 'menu_link_content',
      'menu_name' => 'admin',
      'link' => [
        'uri' => 'internal:/user/login',
        'options' => [
          'attributes' => [
            'class' => ['foo'],
          ],
        ],
      ],
    ]);
    $menu_link->save();

    $this->drupalGet($menu_link->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('attributes[class]', 'foo');

    $this->submitForm([
      'attributes[class]' => 'bar',
    ], 'Save');

    // Attributes should be replaced on save.
    $menuLinkContent = \Drupal::entityTypeManager()
      ->getStorage('menu_link_content')
      ->loadUnchanged($menu_link->id());
    $options = $menuLinkContent->getUrlObject()->getOptions();
    $this->assertEquals(['bar'], $options['attributes']['class']);
  }

  /**
   * Tests that unsafe attribute names are rejected in the configuration.
   */
  public function testUnsafeAttributeConfig(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu link attributes',
    ]));

    $unsafe_configs = [
      "attributes:\n  container_onmouseover:\n    label: 'LI mouseover'",
      "attributes:\n  onclick:\n    label: 'Click'",
      "attributes:\n  OnFocus:\n    label: 'Focus'",
      "attributes:\n  'x onclick=alert(1) y':\n    label: 'Broken'",
    ];

    foreach ($unsafe_configs as $unsafe_config) {
      $this->drupalGet('admin/config/menu_link_attributes/config');
      $this->submitForm(['config' => $unsafe_config], 'Save configuration');
      $this->assertSession()->pageTextContains('is not allowed');
    }

    // Names with underscores get a hyphenated suggestion.
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->submitForm(['config' => "attributes:\n  container_menu_color:\n    label: 'Color'"], 'Save configuration');
    $this->assertSession()->pageTextContains('use container_menu-color instead');

    $attributes = $this->config('menu_link_attributes.config')->get('attributes');
    $this->assertArrayHasKey('class', $attributes);
    $this->assertArrayNotHasKey('container_menu_color', $attributes);
    $this->assertArrayNotHasKey('container_onmouseover', $attributes);
    $this->assertArrayNotHasKey('onclick', $attributes);

    // Container attributes with a safe name are allowed.
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->submitForm(['config' => "attributes:\n  container_class:\n    label: 'LI class'"], 'Save configuration');
    $this->assertSession()->pageTextNotContains('is not allowed');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $attributes = $this->config('menu_link_attributes.config')->get('attributes');
    $this->assertArrayHasKey('container_class', $attributes);
  }

  /**
   * Tests that unsafe stored attributes are not rendered.
   */
  public function testUnsafeAttributesAreNotRendered(): void {
    $this->drupalPlaceBlock('system_menu_block:main');

    MenuLinkContent::create([
      'title' => 'Unsafe link',
      'provider' => 'menu_link_content',
      'menu_name' => 'main',
      'link' => [
        'uri' => 'internal:/',
        'options' => [
          'attributes' => [
            'onclick' => 'alert(1)',
            'data-safe' => 'link',
          ],
          'container_attributes' => [
            'onmouseover' => 'alert(2)',
            'x onclick=alert(3) y' => 'broken',
            'data-safe' => 'container',
          ],
        ],
      ],
    ])->save();

    $this->drupalGet('user/login');
    $this->assertSession()->linkExists('Unsafe link');
    $this->assertSession()->elementExists('css', 'li[data-safe="container"]');
    $this->assertSession()->elementExists('css', 'a[data-safe="link"]');
    $this->assertSession()->responseNotContains('alert(1)');
    $this->assertSession()->responseNotContains('alert(2)');
    $this->assertSession()->responseNotContains('alert(3)');
  }

  /**
   * Test access to the config form.
   */
  public function testConfigFormAccess() {
    // Test anonymous user cannot access the config form.
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(403);

    // Test user without permission cannot access the config form.
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(403);

    // Test user with permission can access the config form.
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'administer menu link attributes',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Test saving valid YAML configuration.
   */
  public function testValidYamlConfiguration() {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'administer menu link attributes',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');

    $valid_yaml = <<<YAML
      attributes:
        custom-attr:
          label: 'Custom Attribute'
          description: 'A custom attribute for testing'
        data-test:
          label: 'Data Test'
          description: 'Test data attribute'
      YAML;

    $this->submitForm(['config' => $valid_yaml], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    // Verify that the configuration was saved correctly.
    $config = \Drupal::config('menu_link_attributes.config');
    $attributes = $config->get('attributes');
    $this->assertArrayHasKey('custom-attr', $attributes);
    $this->assertEquals('Custom Attribute', $attributes['custom-attr']['label']);

  }

  /**
   * Test validation of invalid YAML configuration.
   */
  public function testInvalidYamlConfiguration() {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'administer menu link attributes',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');

    $invalid_yaml = "attributes:\n bad: {unclosed";
    $this->submitForm(['config' => $invalid_yaml], 'Save configuration');
    $this->assertSession()->pageTextNotContains('The configuration options have been saved.');
    $this->assertSession()->elementAttributeContains('css', 'textarea[name="config"]', 'aria-invalid', 'true');
  }

  /**
   * Test the example structure display.
   */
  public function testExampleStructure() {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'administer menu link attributes',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');

    $this->assertSession()->pageTextContains('Example structure');
    $this->assertSession()->elementExists('css', 'details summary:contains("Example structure")');
  }

  /**
   * Test configuration with container display.
   */
  public function testContainerAttributesConfiguration() {
    $this->drupalLogin($this->drupalCreateUser([
      'administer menu',
      'administer menu link attributes',
    ]));
    $this->drupalGet('admin/config/menu_link_attributes/config');

    $yaml_with_container = <<<YAML
      attributes:
        container_class:
          label: 'Container class(es)'
          description: 'CSS class for the menu list item'
        container_id:
          label: 'Container ID'
          description: 'ID for the list item'
      YAML;

    $this->submitForm(['config' => $yaml_with_container], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('menu_link_attributes.config');
    $attributes = $config->get('attributes');
    $this->assertArrayHasKey('container_id', $attributes);
  }

  /**
   * Test 'use menu link attributes' permission.
   */
  public function testUseMenuLinkAttributesPermission() {
    // User with permission.
    $user_with_permission = $this->drupalCreateUser([
      'administer menu',
      'use menu link attributes',
    ]);

    // User without permission.
    $user_without_permission = $this->drupalCreateUser([
      'administer menu',
    ]);

    // Test with permission.
    $this->drupalLogin($user_with_permission);
    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->elementExists('css', 'details[data-drupal-selector="edit-attributes"]');

    // Test without permission.
    $this->drupalLogin($user_without_permission);
    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->elementNotExists('css', 'details[data-drupal-selector="edit-attributes"]');
  }

  /**
   * Test 'administer menu link attributes' permission.
   */
  public function testAdministerMenuLinkAttributesPermission() {
    // User with admin permission.
    $admin_user = $this->drupalCreateUser([
      'administer menu',
      'use menu link attributes',
      'administer menu link attributes',
    ]);

    // User without admin permission.
    $regular_user = $this->drupalCreateUser([
      'administer menu',
      'use menu link attributes',
    ]);

    // Test admin can access config.
    $this->drupalLogin($admin_user);
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(200);

    // Test admin sees config link.
    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->pageTextContains('Manage available attributes');

    // Test regular user cannot access config.
    $this->drupalLogin($regular_user);
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(403);

    // Test regular user doesn't see config link.
    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->pageTextNotContains('Manage available attributes');
  }

  /**
   * Test that attributes are preserved when user lacks permission.
   */
  public function testAttributesPreservedWithoutPermission() {
    // Create menu link with attributes.
    $menu_link = MenuLinkContent::create([
      'title' => 'Test Link',
      'link' => [
        'uri' => 'internal:/node',
        'options' => [
          'attributes' => [
            'class' => ['important-class'],
            'target' => '_blank',
          ],
        ],
      ],
      'menu_name' => 'main',
    ]);
    $menu_link->save();

    // Edit with user without permission.
    $user = $this->drupalCreateUser(['administer menu']);
    $this->drupalLogin($user);
    $this->drupalGet('admin/structure/menu/item/' . $menu_link->id() . '/edit');

    // Change title only.
    $this->submitForm(['title[0][value]' => 'Updated Title'], 'Save');

    // Reload and verify attributes are preserved.
    $menu_link = MenuLinkContent::load($menu_link->id());
    $options = $menu_link->link->first()->options;
    $this->assertContains('important-class', $options['attributes']['class']);
    $this->assertEquals('_blank', $options['attributes']['target']);
    $this->assertEquals('Updated Title', $menu_link->getTitle());
  }

  /**
   * Tests permission inheritance for new menu links.
   */
  public function testPermissionInheritanceForNewLinks() {
    $user = $this->drupalCreateUser([
      'administer menu',
      'use menu link attributes',
    ]);

    $this->drupalLogin($user);
    $this->drupalGet('admin/structure/menu/manage/main/add');

    // Create new link with attributes.
    $edit = [
      'title[0][value]' => 'New Link',
      'link[0][uri]' => 'https://example.com',
      'attributes[class]' => 'new-class',
    ];
    $this->submitForm($edit, 'Save');

    // Verify saved correctly.
    $menu_links = \Drupal::entityTypeManager()
      ->getStorage('menu_link_content')
      ->loadByProperties(['title' => 'New Link']);
    $menu_link = reset($menu_links);

    $options = $menu_link->link->first()->options;
    $this->assertContains('new-class', $options['attributes']['class']);
  }

  /**
   * Tests multiple users editing same menu link.
   */
  public function testMultipleUsersEditingSameLink() {
    $menu_link = MenuLinkContent::create([
      'title' => 'Shared Link',
      'link' => [
        'uri' => 'internal:/node',
        'options' => [
          'attributes' => ['class' => ['original']],
        ],
      ],
      'menu_name' => 'main',
    ]);
    $menu_link->save();

    // User 1 with permission edits.
    $user1 = $this->drupalCreateUser([
      'administer menu',
      'use menu link attributes',
    ]);
    $this->drupalLogin($user1);
    $this->drupalGet('admin/structure/menu/item/' . $menu_link->id() . '/edit');
    $this->submitForm(['attributes[class]' => 'user1-class'], 'Save');

    // User 2 without permission edits.
    $user2 = $this->drupalCreateUser(['administer menu']);
    $this->drupalLogin($user2);
    $this->drupalGet('admin/structure/menu/item/' . $menu_link->id() . '/edit');
    $this->submitForm(['title[0][value]' => 'Modified by User2'], 'Save');

    // Verify user1's attributes are preserved.
    $menu_link = MenuLinkContent::load($menu_link->id());
    $options = $menu_link->link->first()->options;
    $this->assertContains('user1-class', $options['attributes']['class']);
  }

  /**
   * Tests anonymous user cannot access anything.
   */
  public function testAnonymousUserAccess() {
    // Try to access config page.
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(403);

    // Try to access menu add page.
    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests permission descriptions are present.
   */
  public function testPermissionDescriptions() {
    $permissions = \Drupal::service('user.permissions')->getPermissions();

    $this->assertArrayHasKey('administer menu link attributes', $permissions);
    $this->assertArrayHasKey('use menu link attributes', $permissions);

    $use_permission = $permissions['use menu link attributes'];
    $this->assertArrayHasKey('description', $use_permission);
    $this->assertStringContainsString('menu link create or edit forms', (string) $use_permission['description']);
  }

  /**
   * Tests user role with combined permissions.
   */
  public function testCombinedPermissionsInRole() {
    // Create role with both permissions.
    $role = $this->drupalCreateRole([
      'administer menu',
      'use menu link attributes',
      'administer menu link attributes',
    ]);

    $user = $this->drupalCreateUser();
    $user->addRole($role);
    $user->save();

    $this->drupalLogin($user);

    // Should have full access.
    $this->drupalGet('admin/config/menu_link_attributes/config');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('admin/structure/menu/manage/main/add');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'details[data-drupal-selector="edit-attributes"]');
    $this->assertSession()->pageTextContains('Manage available attributes');
  }

}
