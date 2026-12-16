<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Menu\MenuLinkDefault;
use Drupal\Core\Menu\StaticMenuLinkOverridesInterface;
use Drupal\Core\Template\Attribute;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Kernel tests for the preprocess helper that applies container attributes.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class MenuPreprocessItemsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'menu_link_content',
    'menu_link_attributes',
    'link',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('menu_link_content');

    // Minimal config enabling container attributes.
    $this->config('menu_link_attributes.config')->setData([
      'attributes' => [
        'container_id' => [
          'label' => 'Container ID',
        ],
        'container_class' => [
          'label' => 'Container classes',
        ],
      ],
    ])->save();
  }

  /**
   * Tests that container attributes are applied on items recursively.
   */
  public function testPreprocessAppliesContainerAttributesRecursively(): void {
    // Parent link with container attributes.
    $parent = MenuLinkContent::create([
      'title' => 'Parent',
      'menu_name' => 'admin',
      'link' => [
        'uri' => 'internal:/parent',
        'options' => [
          'container_attributes' => [
            'id' => 'parent-li',
            'class' => ['top', 'menu-item'],
            'data-parent' => 'yes',
          ],
        ],
      ],
    ]);

    // Child link with different container attributes.
    $child = MenuLinkContent::create([
      'title' => 'Child',
      'menu_name' => 'admin',
      'link' => [
        'uri' => 'internal:/child',
        'options' => [
          'container_attributes' => [
            'id' => 'child-li',
            'class' => ['sub'],
            'data-child' => '1',
          ],
        ],
      ],
    ]);

    $items = [
      [
        'original_link' => $parent,
        'attributes' => new Attribute(),
        'below' => [
          [
            'original_link' => $child,
            'attributes' => new Attribute(),
            'below' => [],
          ],
        ],
      ],
    ];

    _menu_link_attributes_preprocess_menu_items($items);

    // Assert parent attributes applied.
    $parent_attrs = $items[0]['attributes']->toArray();
    $this->assertSame('parent-li', $parent_attrs['id']);
    $this->assertSame(['top', 'menu-item'], $parent_attrs['class']);
    $this->assertSame('yes', $parent_attrs['data-parent']);

    // Assert child attributes applied recursively.
    $child_attrs = $items[0]['below'][0]['attributes']->toArray();
    $this->assertSame('child-li', $child_attrs['id']);
    $this->assertSame(['sub'], $child_attrs['class']);
    $this->assertSame('1', $child_attrs['data-child']);
  }

  /**
   * Tests that items without container attributes are left unchanged.
   */
  public function testPreprocessIgnoresItemsWithNoContainerAttributes(): void {
    $link = MenuLinkContent::create([
      'title' => 'No container',
      'menu_name' => 'main',
      'link' => [
        'uri' => 'internal:/no-container',
      ],
    ]);

    $items = [
      [
        'original_link' => $link,
        'attributes' => new Attribute(),
        'below' => [],
      ],
    ];

    _menu_link_attributes_preprocess_menu_items($items);

    $this->assertEmpty($items[0]['attributes']->toArray());
  }

  /**
   * Tests menu link plugins, as used when rendering a menu.
   *
   * Menu trees contain menu link plugins, not entities. The options of a
   * menu link content plugin come from its entity; other menu links, such as
   * links defined in *.links.menu.yml files, have their own options.
   */
  public function testPreprocessMenuLinkPlugins(): void {
    $entity = MenuLinkContent::create([
      'title' => 'Content link',
      'menu_name' => 'main',
      'link' => [
        'uri' => 'internal:/content',
        'options' => [
          'container_attributes' => [
            'class' => ['content-li'],
            'onclick' => 'alert(1)',
          ],
        ],
      ],
    ]);
    $entity->save();
    $content_link = $this->container->get('plugin.manager.menu.link')
      ->createInstance($entity->getPluginId());

    $static_link = new MenuLinkDefault([], 'test.static', [
      'id' => 'test.static',
      'title' => 'Static link',
      'options' => [
        'container_attributes' => ['data-static' => 'yes'],
      ],
    ], $this->createMock(StaticMenuLinkOverridesInterface::class));

    $items = [
      ['original_link' => $content_link, 'attributes' => new Attribute()],
      ['original_link' => $static_link, 'attributes' => new Attribute()],
    ];
    _menu_link_attributes_preprocess_menu_items($items);

    $this->assertSame(['class' => ['content-li']], $items[0]['attributes']->toArray());
    $this->assertSame(['data-static' => 'yes'], $items[1]['attributes']->toArray());
  }

}
