<?php

declare(strict_types=1);

namespace Drupal\Tests\layout_builder_restrictions\Kernel;

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests block filtering by entity view mode.
 */
#[Group('layout_builder_restrictions')]
#[RunTestsInSeparateProcesses]
class EntityViewModeRestrictionTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block_content',
    'field',
    'layout_builder',
    'layout_builder_restrictions',
    'layout_discovery',
    'node',
    'system',
    'user',
  ];

  /**
   * Tests filtering when a block list includes non-reusable definitions.
   */
  public function testBlockTypeAllowlistWithNonReusableDefinition(): void {
    $this->installEntitySchema('block_content');
    BlockContentType::create(['id' => 'basic', 'label' => 'Basic block'])->save();
    $reusable = BlockContent::create([
      'type' => 'basic',
      'info' => 'Reusable block',
      'reusable' => TRUE,
    ]);
    $reusable->save();
    $non_reusable = BlockContent::create([
      'type' => 'basic',
      'info' => 'Non-reusable block',
      'reusable' => FALSE,
    ]);
    $non_reusable->save();

    // Block providers can supply UUID-based definitions for blocks that are
    // absent from the reusable block type lookup.
    $reusable_id = 'block_content:' . $reusable->uuid();
    $non_reusable_id = 'block_content:' . $non_reusable->uuid();
    $definition = ['provider' => 'block_content', 'category' => 'Custom blocks'];
    $definitions = [$reusable_id => $definition, $non_reusable_id => $definition];

    $display = EntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'page',
      'mode' => 'default',
    ]);
    $display->setThirdPartySetting('layout_builder_restrictions', 'entity_view_mode_restriction', [
      'allowlisted_blocks' => ['Custom block types' => ['basic']],
    ]);
    $storage = $this->container->get('plugin.manager.layout_builder.section_storage')->createInstance('defaults');
    $storage->setContextValue('display', $display);
    $restriction = $this->container->get('plugin.manager.layout_builder_restriction')->createInstance('entity_view_mode_restriction');
    $this->assertSame(
      [$reusable_id => $definition],
      $restriction->alterBlockDefinitions($definitions, ['section_storage' => $storage]),
    );
  }

}
