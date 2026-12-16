<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\language\Entity\ContentLanguageSettings;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the attribute fields added to the menu link form.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class MenuLinkAttributesFormAlterTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'content_translation',
    'file',
    'language',
    'link',
    'menu_link_content',
    'menu_link_attributes',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('menu_link_content');
    $this->installConfig(['system', 'language']);

    $this->config('menu_link_attributes.config')->setData([
      'attributes' => [
        'class' => [
          'label' => 'Link class',
          'description' => 'CSS classes of the link.',
        ],
        'target' => [
          'options' => ['_blank' => 'New window'],
        ],
        'rel' => [
          'type' => 'radios',
          'options' => ['nofollow' => 'No follow', 'noopener' => 'No opener'],
        ],
        'data-tags' => [
          'type' => 'checkboxes',
          'options' => ['a' => 'A', 'b' => 'B', 'c' => 'C'],
        ],
        'data-icon' => [
          'type' => 'managed_file',
        ],
        'data-preset' => [
          'default_value' => 'preset',
        ],
        'container_data-section' => [],
        'data-region' => [
          'container' => TRUE,
        ],
      ],
    ])->save();

    $this->setUpCurrentUser([], [
      'administer menu',
      'use menu link attributes',
    ]);
  }

  /**
   * Builds the menu link form for the given link.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menu_link
   *   The menu link.
   *
   * @return array
   *   The form.
   */
  protected function buildMenuLinkForm(MenuLinkContentInterface $menu_link): array {
    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('menu_link_content', 'default')
      ->setEntity($menu_link);
    $form_state = new FormState();
    $form_state->set('langcode', $menu_link->language()->getId());
    return $this->container->get('form_builder')->buildForm($form_object, $form_state);
  }

  /**
   * Builds the menu link form and returns its attribute elements.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menu_link
   *   The menu link.
   *
   * @return array
   *   The attribute elements of the form.
   */
  protected function buildAttributeElements(MenuLinkContentInterface $menu_link): array {
    $form = $this->buildMenuLinkForm($menu_link);
    $this->assertArrayHasKey('attributes', $form['options']);
    return $form['options']['attributes'];
  }

  /**
   * Submits the menu link form with the given attribute values.
   *
   * @param \Drupal\menu_link_content\MenuLinkContentInterface $menu_link
   *   The menu link.
   * @param array $attributes
   *   The submitted attribute values keyed by configured attribute.
   *
   * @return \Drupal\menu_link_content\MenuLinkContentInterface
   *   The saved menu link, reloaded from storage.
   */
  protected function submitMenuLinkForm(MenuLinkContentInterface $menu_link, array $attributes): MenuLinkContentInterface {
    $form_object = $this->container->get('entity_type.manager')
      ->getFormObject('menu_link_content', 'default')
      ->setEntity($menu_link);
    $form_state = (new FormState())->setValues([
      'title' => [['value' => $menu_link->getTitle()]],
      'link' => [['uri' => '<nolink>']],
      'menu_parent' => 'main:',
      'attributes' => $attributes,
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form_object, $form_state);
    $this->assertSame([], array_map('strval', $form_state->getErrors()));

    $storage = $this->container->get('entity_type.manager')->getStorage('menu_link_content');
    $storage->resetCache();
    return $storage->load($form_object->getEntity()->id());
  }

  /**
   * Creates an unsaved menu link.
   *
   * @param array $options
   *   The link options.
   *
   * @return \Drupal\menu_link_content\MenuLinkContentInterface
   *   The menu link.
   */
  protected function createMenuLink(array $options = []): MenuLinkContentInterface {
    return MenuLinkContent::create([
      'title' => 'Products',
      'menu_name' => 'main',
      'link' => ['uri' => 'route:<nolink>', 'options' => $options],
    ]);
  }

  /**
   * Tests the form elements built for the different attribute types.
   */
  public function testAttributeElements(): void {
    $elements = $this->buildAttributeElements($this->createMenuLink());

    // Configured label and description, textfield by default.
    $this->assertSame('textfield', $elements['class']['#type']);
    $this->assertSame('Link class', $elements['class']['#title']);
    $this->assertSame('CSS classes of the link.', $elements['class']['#description']);
    $this->assertSame('', $elements['class']['#default_value']);

    // A select element is used when options are given without a type.
    $this->assertSame('select', $elements['target']['#type']);
    $this->assertSame('New window', $elements['target']['#options']['_blank']);
    $this->assertSame('- Select -', (string) $elements['target']['#empty_option']);

    $this->assertSame('radios', $elements['rel']['#type']);
    $this->assertSame(['nofollow' => 'No follow', 'noopener' => 'No opener'], $elements['rel']['#options']);

    $this->assertSame('checkboxes', $elements['data-tags']['#type']);
    $this->assertSame(['a' => 'A', 'b' => 'B', 'c' => 'C'], $elements['data-tags']['#options']);
    $this->assertSame([], $elements['data-tags']['#default_value']);

    $this->assertSame('managed_file', $elements['data-icon']['#type']);

    // The configured default value is used for new links.
    $this->assertSame('preset', $elements['data-preset']['#default_value']);

    // Label and description are generated from the attribute name, without
    // the "container_" prefix.
    $this->assertSame('Data section', (string) $elements['container_data-section']['#title']);
    $this->assertSame('Enter value for <code>data-section</code> attribute.', (string) $elements['container_data-section']['#description']);
    $this->assertSame('Data region', (string) $elements['data-region']['#title']);
  }

  /**
   * Tests the upload location of managed_file attributes.
   */
  public function testManagedFileUploadLocation(): void {
    // The config schema does not define "upload_location" yet, see
    // https://git.drupalcode.org/project/menu_link_attributes/-/issues/3365618.
    // Write to the storage directly to skip the strict schema check.
    $data = $this->config('menu_link_attributes.config')->getRawData();
    $data['attributes']['data-icon']['upload_location'] = 'public://menu-icons';
    $this->container->get('config.storage')->write('menu_link_attributes.config', $data);
    $this->container->get('config.factory')->reset('menu_link_attributes.config');

    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertSame('public://menu-icons', $elements['data-icon']['#upload_location']);
  }

  /**
   * Tests that stored attributes are used as default values.
   */
  public function testDefaultValuesFromStoredOptions(): void {
    $menu_link = $this->createMenuLink([
      'attributes' => [
        'target' => '_blank',
        'rel' => 'nofollow',
        'data-preset' => 'custom',
        // Also check the legacy space separated string.
        'data-tags' => 'a c',
      ],
      'container_attributes' => [
        'data-section' => 'products',
        'data-region' => 'header',
      ],
    ]);
    $menu_link->save();

    $elements = $this->buildAttributeElements($menu_link);
    $this->assertSame('_blank', $elements['target']['#default_value']);
    $this->assertSame('nofollow', $elements['rel']['#default_value']);
    $this->assertSame('custom', $elements['data-preset']['#default_value']);
    $this->assertSame(['a', 'c'], array_values($elements['data-tags']['#default_value']));
    $this->assertSame('products', $elements['container_data-section']['#default_value']);
    $this->assertSame('header', $elements['data-region']['#default_value']);
    $this->assertSame('', $elements['class']['#default_value']);
  }

  /**
   * Tests that submitted attributes are saved on the link and shown again.
   */
  public function testSubmitMenuLinkForm(): void {
    $menu_link = $this->submitMenuLinkForm($this->createMenuLink(), [
      'class' => 'button primary',
      'target' => '_blank',
      'data-tags' => ['a' => 'a', 'c' => 'c'],
      'data-preset' => '',
      'container_data-section' => 'products',
      'data-region' => 'header',
    ]);

    $options = $menu_link->link->first()->options;
    $this->assertSame([
      'class' => ['button primary'],
      'target' => '_blank',
      'data-tags' => ['a' => 'a', 'c' => 'c'],
    ], $options['attributes']);
    $this->assertSame([
      'data-section' => 'products',
      'data-region' => 'header',
    ], $options['container_attributes']);

    $elements = $this->buildAttributeElements($menu_link);
    $this->assertSame(['button primary'], $elements['class']['#default_value']);
    $this->assertSame(['a', 'c'], array_values($elements['data-tags']['#default_value']));
    $this->assertSame('products', $elements['container_data-section']['#default_value']);

    // Clearing a value removes it from the link.
    $menu_link = $this->submitMenuLinkForm($menu_link, [
      'class' => '',
      'target' => '',
      'data-tags' => [],
      'data-preset' => '',
      'container_data-section' => '',
      'data-region' => 'header',
    ]);
    $options = $menu_link->link->first()->options;
    $this->assertArrayNotHasKey('attributes', $options);
    $this->assertSame(['data-region' => 'header'], $options['container_attributes']);
  }

  /**
   * Tests the details element when coming from the configuration page.
   */
  public function testComingFromConfigPage(): void {
    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertEmpty($elements['#open'] ?? FALSE);
    $this->assertArrayNotHasKey('autofocus', $elements['class']['#attributes'] ?? []);

    $this->container->get('request_stack')->getCurrentRequest()->headers
      ->set('referer', Url::fromRoute('menu_link_attributes.config')->setAbsolute()->toString());

    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertTrue($elements['#open']);
    // Only the first attribute gets the focus.
    $this->assertSame('autofocus', $elements['class']['#attributes']['autofocus']);
    $this->assertArrayNotHasKey('autofocus', $elements['target']['#attributes'] ?? []);
  }

  /**
   * Tests the link to the configuration page.
   */
  public function testConfigurationLink(): void {
    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertArrayNotHasKey('#description', $elements);

    $this->setUpCurrentUser([], [
      'administer menu',
      'administer menu link attributes',
      'use menu link attributes',
    ]);
    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertStringContainsString('Manage available attributes', (string) $elements['#description']);
    $this->assertStringContainsString(Url::fromRoute('menu_link_attributes.config')->toString(), (string) $elements['#description']);

    // Without attributes, the link is shown instead of the fields.
    $this->config('menu_link_attributes.config')->set('attributes', [])->save();
    $elements = $this->buildAttributeElements($this->createMenuLink());
    $this->assertArrayNotHasKey('#description', $elements);
    $this->assertStringContainsString('Manage available attributes', (string) $elements['help']['#markup']);
    $this->assertSame(['help'], array_values(array_filter(array_keys($elements), fn($key) => $key[0] !== '#')));
  }

  /**
   * Tests translations when only the default translation has the attributes.
   *
   * With "Hide non translatable fields on translation forms", the attributes
   * are only edited on the default translation. Translations keep the options
   * of the default translation.
   */
  public function testDefaultTranslationAffectedOnly(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    ContentLanguageSettings::loadByEntityTypeBundle('menu_link_content', 'menu_link_content')
      ->setLanguageAlterable(TRUE)
      ->setThirdPartySetting('content_translation', 'enabled', TRUE)
      ->setThirdPartySetting('content_translation', 'bundle_settings', ['untranslatable_fields_hide' => '1'])
      ->save();
    $this->container->get('entity_type.bundle.info')->clearCachedBundles();

    $menu_link = $this->createMenuLink([
      'attributes' => ['target' => '_blank'],
    ]);
    $menu_link->save();
    $this->assertTrue($menu_link->isDefaultTranslationAffectedOnly());

    $translation = $menu_link->addTranslation('fr', [
      'title' => 'Products (French)',
      'link' => ['uri' => 'route:<nolink>'],
    ]);
    $translation->save();

    // The translation form has no attribute fields.
    $form = $this->buildMenuLinkForm($translation);
    $this->assertArrayNotHasKey('attributes', $form['options'] ?? []);

    // Saving the translation restores the options of the default translation.
    $form_state = new FormState();
    $form = [];
    menu_link_attributes_menu_link_content_form_entity_builder('menu_link_content', $translation, $form, $form_state);
    $this->assertSame(['attributes' => ['target' => '_blank']], $translation->link->first()->options);
  }

}
