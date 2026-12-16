<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_attributes\Form\ConfigForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests saving the configuration form.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class ConfigFormSaveTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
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
    $this->installConfig(['menu_link_attributes']);
  }

  /**
   * Submits the configuration form.
   *
   * @param string $configText
   *   The YAML entered in the configuration textarea.
   *
   * @return \Drupal\Core\Form\FormState
   *   The submitted form state.
   */
  protected function submitConfigForm(string $configText): FormState {
    $formState = (new FormState())->setValues([
      'config' => $configText,
      'op' => 'Save configuration',
    ]);
    $this->container->get('form_builder')->submitForm(ConfigForm::class, $formState);
    return $formState;
  }

  /**
   * Tests that saving only changes the attributes.
   */
  public function testOtherKeysAreKept(): void {
    $config = $this->config('menu_link_attributes.config');
    $this->assertSame('en', $config->get('langcode'));
    $this->container->get('config.factory')->getEditable('menu_link_attributes.config')
      ->set('_core', ['default_config_hash' => 'abc'])
      ->save();

    $formState = $this->submitConfigForm("attributes:\n  class:\n    label: Class\n");
    $this->assertSame([], $formState->getErrors());

    $config = $this->config('menu_link_attributes.config');
    $this->assertSame(['class' => ['label' => 'Class']], $config->get('attributes'));
    $this->assertSame('en', $config->get('langcode'));
    $this->assertSame(['default_config_hash' => 'abc'], $config->get('_core'));
  }

  /**
   * Tests that an empty configuration is stored as an empty list.
   */
  public function testEmptyConfiguration(): void {
    foreach (['', 'attributes:', "attributes: {  }\n"] as $configText) {
      $formState = $this->submitConfigForm($configText);
      $this->assertSame([], $formState->getErrors());
      $this->assertSame([], $this->config('menu_link_attributes.config')->get('attributes'));
    }
  }

  /**
   * Tests that YAML without an attributes mapping is rejected.
   */
  #[DataProvider('providerInvalidStructure')]
  public function testInvalidStructure(string $configText): void {
    $before = $this->config('menu_link_attributes.config')->getRawData();
    $formState = $this->submitConfigForm($configText);
    $this->assertArrayHasKey('config', $formState->getErrors());
    $this->assertSame($before, $this->config('menu_link_attributes.config')->getRawData());
  }

  /**
   * Data provider for testInvalidStructure().
   */
  public static function providerInvalidStructure(): array {
    return [
      'scalar' => ['foo'],
      'missing attributes key' => ["class:\n  label: Class\n"],
      'scalar attributes' => ['attributes: foo'],
    ];
  }

  /**
   * Tests menu_link_attributes_post_update_restore_config_langcode().
   */
  public function testRestoreConfigLangcode(): void {
    $this->container->get('config.factory')->getEditable('menu_link_attributes.config')
      ->clear('langcode')
      ->save();
    $this->assertNull($this->config('menu_link_attributes.config')->get('langcode'));

    $this->container->get('module_handler')->loadInclude('menu_link_attributes', 'php', 'menu_link_attributes.post_update');
    menu_link_attributes_post_update_restore_config_langcode();
    $this->assertSame('en', $this->config('menu_link_attributes.config')->get('langcode'));
  }

}
