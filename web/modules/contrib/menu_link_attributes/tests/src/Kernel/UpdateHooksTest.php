<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update hooks 8001 to 8003.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class UpdateHooksTest extends KernelTestBase {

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
    $this->installEntitySchema('menu_link_content');
    $this->installConfig(['menu_link_attributes']);
    \Drupal::moduleHandler()->loadInclude('menu_link_attributes', 'install');
  }

  /**
   * Tests that update 8001 converts "class" strings to arrays.
   */
  public function testUpdate8001(): void {
    $links = [];
    // More links than one batch of the update handles.
    for ($i = 0; $i < 30; $i++) {
      $links[$i] = MenuLinkContent::create([
        'title' => 'Link ' . $i,
        'menu_name' => 'main',
        'link' => [
          'uri' => 'internal:/node/' . $i,
          'options' => [
            'attributes' => ['class' => ['already-array'], 'target' => '_blank'],
          ],
        ],
      ]);
    }
    $links[3]->link->first()->options = [
      'attributes' => ['class' => 'link-class', 'target' => '_blank'],
      'container_attributes' => ['class' => 'item-class'],
    ];
    $links[27]->link->first()->options = [
      'container_attributes' => ['class' => 'other-item-class'],
    ];
    foreach ($links as $link) {
      $link->save();
    }

    $sandbox = [];
    $message = NULL;
    do {
      $message = menu_link_attributes_update_8001($sandbox);
    } while ($sandbox['#finished'] < 1);
    $this->assertSame('Updated 2 menu items due to malformed <code>class</code> attribute.', (string) $message);

    $storage = $this->container->get('entity_type.manager')->getStorage('menu_link_content');
    $storage->resetCache();
    $this->assertSame([
      'attributes' => ['class' => ['link-class'], 'target' => '_blank'],
      'container_attributes' => ['class' => ['item-class']],
    ], $storage->load($links[3]->id())->link->first()->options);
    $this->assertSame([
      'container_attributes' => ['class' => ['other-item-class']],
    ], $storage->load($links[27]->id())->link->first()->options);
    $this->assertSame([
      'attributes' => ['class' => ['already-array'], 'target' => '_blank'],
    ], $storage->load($links[0]->id())->link->first()->options);

    // Without menu links, the update finishes right away.
    $storage->delete($storage->loadMultiple());
    $sandbox = [];
    $this->assertNull(menu_link_attributes_update_8001($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
  }

  /**
   * Tests that update 8002 adds labels without overriding custom ones.
   */
  public function testUpdate8002(): void {
    $this->config('menu_link_attributes.config')->set('attributes', [
      'class' => [],
      'target' => [
        'label' => 'Open in',
        'options' => ['_blank' => 'New window'],
      ],
      'rel' => [],
    ])->save();

    menu_link_attributes_update_8002();

    $this->assertSame([
      'class' => [
        'label' => 'Link class(es)',
        'description' => 'CSS class for the link (&lt;a href&gt;). Separate multiple classes by space.',
      ],
      'target' => [
        'label' => 'Open in',
        'options' => ['_blank' => 'New window'],
      ],
      'rel' => [],
      'container_class' => [
        'label' => 'Container class(es)',
        'description' => 'CSS class for the menu list item (&lt;li&gt;). Separate multiple classes by space.',
      ],
    ], $this->config('menu_link_attributes.config')->get('attributes'));

    // Existing definitions are kept, removed ones are not added again.
    $this->config('menu_link_attributes.config')->set('attributes', [
      'container_class' => ['label' => 'Item class'],
      'target' => [],
    ])->save();

    menu_link_attributes_update_8002();

    $this->assertSame([
      'container_class' => ['label' => 'Item class'],
      'target' => ['label' => 'Link target'],
    ], $this->config('menu_link_attributes.config')->get('attributes'));
  }

  /**
   * Tests that update 8003 only adds a missing langcode.
   */
  public function testUpdate8003(): void {
    $config = $this->config('menu_link_attributes.config');
    $config->clear('langcode')->save();
    menu_link_attributes_update_8003();
    $this->assertSame('en', $this->config('menu_link_attributes.config')->get('langcode'));

    $config->set('langcode', 'de')->save();
    menu_link_attributes_update_8003();
    $this->assertSame('de', $this->config('menu_link_attributes.config')->get('langcode'));
  }

}
