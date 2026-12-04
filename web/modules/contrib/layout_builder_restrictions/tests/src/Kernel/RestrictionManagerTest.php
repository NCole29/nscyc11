<?php

declare(strict_types=1);

namespace Drupal\Tests\layout_builder_restrictions\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\layout_builder_restrictions\Plugin\LayoutBuilderRestriction\EntityViewModeRestriction;
use Drupal\layout_builder_restrictions_by_region\Plugin\LayoutBuilderRestriction\EntityViewModeRestrictionByRegion;
use Drupal\test_layout_builder_restrictions\Plugin\LayoutBuilderRestriction\DefaultFactoryRestriction;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Layout builder restrictions manager kernel tests.
 */
#[Group('layout_builder_restrictions')]
#[RunTestsInSeparateProcesses]
class RestrictionManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'layout_builder_restrictions',
    'layout_builder_restrictions_by_region',
    'test_layout_builder_restrictions',
  ];

  /**
   * Test that we can invoke getSortedPlugins without creating a notice.
   */
  public function testNoPhpNotice() {
    /** @var \Drupal\layout_builder_restrictions\Plugin\LayoutBuilderRestrictionManager $manager */
    $manager = \Drupal::service('plugin.manager.layout_builder_restriction');
    $plugins = $manager->getSortedPlugins();
    // This should be at least one item long, since we ship a plugin in the
    // module itself.
    $this->assertNotCount(0, $plugins);
  }

  /**
   * Tests inherited and overridden plugin factories through the manager.
   */
  public function testPluginFactories(): void {
    $manager = $this->container->get('plugin.manager.layout_builder_restriction');
    $plugin_id = 'default_factory_restriction';
    $configuration = ['example' => 'value'];
    $plugin = $manager->createInstance($plugin_id, $configuration);
    $this->assertInstanceOf(DefaultFactoryRestriction::class, $plugin);
    $this->assertSame($plugin_id, $plugin->getPluginId());
    $this->assertSame($configuration, $plugin->getConfiguration());
    $this->assertSame($manager->getDefinition($plugin_id), $plugin->getPluginDefinition());
    $this->assertInstanceOf(EntityViewModeRestriction::class, $manager->createInstance('entity_view_mode_restriction'));
    $this->assertInstanceOf(EntityViewModeRestrictionByRegion::class, $manager->createInstance('entity_view_mode_restriction_by_region'));
  }

}
