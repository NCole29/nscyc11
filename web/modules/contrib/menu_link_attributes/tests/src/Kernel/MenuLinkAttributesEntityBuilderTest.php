<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\Core\Session\AccountInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Kernel tests for menu_link_attributes entity builder logic.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class MenuLinkAttributesEntityBuilderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'menu_link_content',
    'menu_link_attributes',
    'link',
    'language',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('menu_link_content');

    ConfigurableLanguage::create([
      'id' => 'fr',
      'label' => 'French',
    ])->save();

    // Enable a representative set of attributes covering link attributes,
    // empty-value filtering, and container_ prefix detection.
    $this->config('menu_link_attributes.config')->setData([
      'attributes' => [
        'class'           => ['label' => 'Class', 'description' => 'CSS classes'],
        'rel'             => ['label' => 'Rel'],
        'target'          => ['label' => 'Target'],
        'id'              => ['label' => 'ID'],
        'container_id'    => ['label' => 'Container ID'],
        'container_class' => ['label' => 'Container classes'],
      ],
    ])->save();
  }

  // ---------------------------------------------------------------------------
  // Helpers
  // ---------------------------------------------------------------------------

  /**
   * Mocks a logged-in user with the given permissions.
   */
  private function setUpCurrentUser(array $permissions): void {
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')->willReturnCallback(fn(string $p) => in_array($p, $permissions, TRUE));
    $account->method('id')->willReturn(1);
    $this->container->get('current_user')->setAccount($account);
  }

  /**
   * Calls the entity builder function directly, same as form submit would.
   */
  private function invokeEntityBuilder(MenuLinkContent $entity, FormState $form_state): void {
    $form = [];
    menu_link_attributes_menu_link_content_form_entity_builder(
      $entity->getEntityTypeId(),
      $entity,
      $form,
      $form_state,
    );
  }

  /**
   * Saves the entity and reloads it from the database (cache cleared).
   */
  private function saveAndReload(MenuLinkContent $entity): MenuLinkContent {
    $entity->save();
    $storage = $this->container->get('entity_type.manager')
      ->getStorage('menu_link_content');
    $storage->resetCache([$entity->id()]);
    return $storage->load($entity->id());
  }

  // ---------------------------------------------------------------------------
  // Core transformation
  // ---------------------------------------------------------------------------

  /**
   * Class scalar → array, empty values removed, container_* split correctly.
   */
  public function testAttributeTransformationIsPersisted(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Test',
      'link'      => ['uri' => 'internal:/user/login'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      // Scalar → should become ['btn-primary'].
      'class'           => 'btn-primary',
      // Empty  → should be removed.
      'rel'             => '',
      // container_ → container_attributes['id'].
      'container_id'    => 'li-123',
      // container_ → container_attributes['class'].
      'container_class' => 'nav-item',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    // Link attributes group exists and class was coerced to array.
    $this->assertArrayHasKey('attributes', $options);
    $this->assertSame(['btn-primary'], $options['attributes']['class']);

    // Empty rel was filtered out entirely.
    $this->assertArrayNotHasKey('rel', $options['attributes']);

    // Container attributes were split into their own group with prefix removed.
    $this->assertArrayHasKey('container_attributes', $options);
    $this->assertSame('li-123', $options['container_attributes']['id']);
    $this->assertSame(['nav-item'], $options['container_attributes']['class']);
  }

  // ---------------------------------------------------------------------------
  // Class coercion edge cases
  // ---------------------------------------------------------------------------

  /**
   * Class already an array → must not be wrapped again.
   */
  public function testClassArrayIsNotDoubleWrapped(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Array class',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      // Already an array.
      'class' => ['foo', 'bar'],
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    // Must remain ['foo', 'bar'], NOT [['foo', 'bar']].
    $this->assertSame(['foo', 'bar'], $options['attributes']['class']);
  }

  /**
   * Class string with spaces → stored as one element, not split.
   */
  public function testClassStringWithSpacesIsStoredAsOneElement(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Space class',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'class' => 'foo bar baz',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    // Confirm the module's actual behavior: scalar wrapped as single element.
    $this->assertCount(1, $options['attributes']['class']);
    $this->assertSame('foo bar baz', $options['attributes']['class'][0]);
  }

  // ---------------------------------------------------------------------------
  // All values empty → no attributes keys written
  // ---------------------------------------------------------------------------

  /**
   * All empty values → no attributes or container_attributes keys written.
   */
  public function testAllEmptyAttributesWritesNoKeys(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'All empty',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'class' => '',
      'rel'   => '',
      'id'    => '',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertArrayNotHasKey('attributes', $options);
    $this->assertArrayNotHasKey('container_attributes', $options);
  }

  // ---------------------------------------------------------------------------
  // Merging with pre-existing options
  // ---------------------------------------------------------------------------

  /**
   * New attributes merge in; pre-existing unrelated attributes survive.
   */
  public function testNewAttributesMergeWithExistingOnes(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Merge',
      'menu_name' => 'main',
      'link'      => [
        'uri'     => 'internal:/user',
        'options' => [
          'attributes'           => ['data-existing' => 'keep-me'],
          'container_attributes' => ['data-li' => 'keep-li'],
        ],
      ],
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'class'        => 'new',
      'container_id' => 'row-1',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    // New attribute added.
    $this->assertSame(['new'], $options['attributes']['class']);
    // Pre-existing link attribute survived.
    $this->assertSame('keep-me', $options['attributes']['data-existing']);
    // Pre-existing container attribute survived.
    $this->assertSame('keep-li', $options['container_attributes']['data-li']);
    // New container attribute added.
    $this->assertSame('row-1', $options['container_attributes']['id']);
  }

  // ---------------------------------------------------------------------------
  // Permission enforcement
  // ---------------------------------------------------------------------------

  /**
   * No permission → existing options restored, form values ignored.
   */
  public function testNoPermissionPreservesExistingOptions(): void {
    // No permission.
    $this->setUpCurrentUser([]);

    $link = MenuLinkContent::create([
      'title'     => 'No Perm',
      'menu_name' => 'main',
      'link'      => [
        'uri'     => 'internal:/user',
        'options' => [
          'attributes' => ['class' => ['original'], 'data-stay' => '1'],
        ],
      ],
    ]);

    // form_alter stores the existing options for unprivileged users so
    // the entity builder can restore them.
    $form_state = new FormState();
    $form_state->set('menu_link_options', [
      'attributes' => ['class' => ['original'], 'data-stay' => '1'],
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertSame(['original'], $options['attributes']['class']);
    $this->assertSame('1', $options['attributes']['data-stay']);
  }

  /**
   * With permission → existing attributes can be overwritten.
   */
  public function testWithPermissionCanOverwriteAttributes(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Has Perm',
      'menu_name' => 'main',
      'link'      => [
        'uri'     => 'internal:/user',
        'options' => [
          'attributes' => ['class' => ['old-class']],
        ],
      ],
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', ['class' => 'new-class']);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertSame(['new-class'], $options['attributes']['class']);
  }

  // ---------------------------------------------------------------------------
  // container_ detection helper
  // ---------------------------------------------------------------------------

  /**
   * Helper returns true for container_ attributes, false for link attributes.
   */
  public function testIsContainerAttributeHelper(): void {
    $this->assertTrue(menu_link_attributes_is_container_attribute('container_id'));
    $this->assertTrue(menu_link_attributes_is_container_attribute('container_class'));
    $this->assertFalse(menu_link_attributes_is_container_attribute('class'));
    $this->assertFalse(menu_link_attributes_is_container_attribute('rel'));
    $this->assertFalse(menu_link_attributes_is_container_attribute('id'));
  }

  /**
   * Dynamically added container_ attribute is detected correctly.
   *
   * Note: passing a key not in config triggers a PHP warning inside the module
   * (a module bug), so we register it in config first.
   */
  public function testContainerDetectionWorksForDynamicallyAddedAttribute(): void {
    // Register a new container_ attribute at runtime so the module doesn't
    // blow up with an undefined key warning.
    $config = $this->config('menu_link_attributes.config');
    $attributes = $config->get('attributes');
    $attributes['container_dynamic'] = ['label' => 'Dynamic'];
    $config->set('attributes', $attributes)->save();

    $this->assertTrue(menu_link_attributes_is_container_attribute('container_dynamic'));
  }

  // ---------------------------------------------------------------------------
  // Only container attributes submitted
  // ---------------------------------------------------------------------------

  /**
   * Only container_ submitted → container_attributes written, no attributes.
   */
  public function testOnlyContainerAttributesDoesNotWriteLinkAttributes(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Container only',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'container_id' => 'wrap',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertSame('wrap', $options['container_attributes']['id']);
    $this->assertArrayNotHasKey('attributes', $options);
  }

  // ---------------------------------------------------------------------------
  // Translation propagation
  // ---------------------------------------------------------------------------

  /**
   * Attributes set on the default translation propagate to all translations.
   */
  public function testAttributesPropagateToAllTranslations(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Trans EN',
      'menu_name' => 'main',
      'link'      => ['uri' => 'internal:/trans'],
    ]);
    $link->save();

    // Add a French translation before running the entity builder.
    $link_fr = $link->addTranslation('fr');
    $link_fr->set('title', 'Trans FR');

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'class'        => 'shared',
      'container_id' => 'wrap-trans',
    ]);

    $this->invokeEntityBuilder($link, $form_state);

    // Save, wipe the static cache, and reload fresh from the database.
    $reloaded = $this->saveAndReload($link);
    $reloaded_fr = $reloaded->getTranslation('fr');

    $options_en = $reloaded->link->first()->options;
    $options_fr = $reloaded_fr->link->first()->options;

    // Both translations must carry the same attributes.
    $this->assertSame(['shared'], $options_en['attributes']['class']);
    $this->assertSame('wrap-trans', $options_en['container_attributes']['id']);

    $this->assertSame(['shared'], $options_fr['attributes']['class']);
    $this->assertSame('wrap-trans', $options_fr['container_attributes']['id']);
  }

  /**
   * Link with no translations saves attributes without crashing.
   */
  public function testAttributesSaveOnUntranslatedLink(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Untranslated',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', ['class' => 'solo', 'container_id' => 'solo-wrap']);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertSame(['solo'], $options['attributes']['class']);
    $this->assertSame('solo-wrap', $options['container_attributes']['id']);
  }

  // ---------------------------------------------------------------------------
  // Non-class attributes stored as strings
  // ---------------------------------------------------------------------------

  /**
   * Target, id, rel → stored as plain strings, not wrapped in arrays.
   */
  public function testNonClassAttributesAreStoredAsStrings(): void {
    $this->setUpCurrentUser(['use menu link attributes']);

    $link = MenuLinkContent::create([
      'title'     => 'Target test',
      'link'      => ['uri' => 'internal:/'],
      'menu_name' => 'main',
    ]);

    $form_state = new FormState();
    $form_state->setValue('attributes', [
      'target' => '_blank',
      'id'     => 'nav-home',
      'rel'    => 'noopener',
    ]);

    $this->invokeEntityBuilder($link, $form_state);
    $reloaded = $this->saveAndReload($link);
    $options  = $reloaded->link->first()->options;

    $this->assertSame('_blank', $options['attributes']['target']);
    $this->assertSame('nav-home', $options['attributes']['id']);
    $this->assertSame('noopener', $options['attributes']['rel']);
  }

}
