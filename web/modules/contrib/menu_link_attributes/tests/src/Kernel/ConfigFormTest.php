<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_attributes\Form\ConfigForm;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the configuration form.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class ConfigFormTest extends KernelTestBase {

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
   * @param string $config
   *   The submitted YAML.
   *
   * @return \Drupal\Core\Form\FormState
   *   The form state.
   */
  protected function submitConfigForm(string $config): FormState {
    $form_state = (new FormState())->setValues([
      'config' => $config,
      'op' => 'Save configuration',
    ]);
    $this->container->get('form_builder')->submitForm(ConfigForm::class, $form_state);
    return $form_state;
  }

  /**
   * Tests that the form shows the saved attributes as YAML.
   */
  public function testBuildForm(): void {
    $this->config('menu_link_attributes.config')->set('attributes', [
      'data-section' => ['label' => 'Section', 'container' => TRUE],
    ])->save();

    $form = $this->container->get('form_builder')->getForm(ConfigForm::class);
    $this->assertSame("attributes:\n  data-section:\n    label: Section\n    container: true\n", $form['config']['#default_value']);

    // Without the YAML Editor module, installing it is recommended.
    $warnings = $this->container->get('messenger')->messagesByType('warning');
    $this->assertCount(1, $warnings);
    $this->assertStringContainsString('YAML Editor', (string) $warnings[0]);
  }

  /**
   * Tests saving attributes.
   */
  public function testSubmitForm(): void {
    $form_state = $this->submitConfigForm("attributes:\n  data-section:\n    label: Section\n    container: true\n");
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame([
      'data-section' => ['label' => 'Section', 'container' => TRUE],
    ], $this->config('menu_link_attributes.config')->get('attributes'));
  }

}
