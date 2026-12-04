<?php

declare(strict_types=1);

namespace Drupal\Tests\layout_builder_restrictions\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder_restrictions\Form\MoveBlockForm;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests plugin selection when validating the Move block form.
 */
#[Group('layout_builder_restrictions')]
#[RunTestsInSeparateProcesses]
class MoveBlockFormTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'layout_builder',
    'layout_builder_restrictions',
    'layout_builder_restrictions_by_region',
    'layout_discovery',
    'node',
    'system',
    'user',
  ];

  /**
   * Tests that disabling the regional plugin stops its rule from denying moves.
   */
  public function testDisabledRestrictionDoesNotBlockMove(): void {
    $this->installEntitySchema('user');
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();

    $section = new Section('layout_twocol_section', ['label' => 'Two columns']);
    $section->appendComponent(new SectionComponent('test-block', 'first', [
      'id' => 'system_powered_by_block',
    ]));
    $display = LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
    ]);
    $display->enableLayoutBuilder()->removeAllSections()->appendSection($section);
    $regional_plugin = 'entity_view_mode_restriction_by_region';
    $display->setThirdPartySetting('layout_builder_restrictions', $regional_plugin, [
      'restricted_categories' => ['layout_twocol_section' => ['second' => ['System']]],
    ])->save();
    $storage = $this->container->get('plugin.manager.layout_builder.section_storage')->createInstance('defaults');
    $storage->setContextValue('display', $display);
    $move_form = MoveBlockForm::create($this->container);
    $plugin_config = $this->config('layout_builder_restrictions.plugins');

    foreach ([TRUE, FALSE] as $enabled) {
      $plugin_config->set("plugin_config.$regional_plugin", ['enabled' => $enabled, 'weight' => 0])->save();
      $form_state = (new FormState())->setValue('region', '0:second');
      $form = $move_form->buildForm([], $form_state, $storage, 0, 'first', 'test-block');
      $move_form->validateForm($form, $form_state);

      $this->assertSame($enabled, isset($form_state->getErrors()['region']));
    }
  }

}
