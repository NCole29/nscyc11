<?php

namespace Drupal\Tests\menu_link_attributes\Kernel;

use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the referrer check and container detection for unexpected input.
 */
#[Group('menu_link_attributes')]
#[RunTestsInSeparateProcesses]
class UndefinedArrayKeyTest extends KernelTestBase {

  use UserCreationTrait;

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
    $this->installEntitySchema('user');
    $this->installConfig(['menu_link_attributes']);
    $this->setUpCurrentUser([], ['use menu link attributes']);

    // Fail on PHP warnings such as "Undefined array key".
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
      throw new \ErrorException($message, 0, $severity, $file, $line);
    }, E_WARNING);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    restore_error_handler();
    parent::tearDown();
  }

  /**
   * Tests the menu link form with different referrers.
   *
   * @param string|null $referrer
   *   The Referer header, or NULL to send none.
   * @param bool $expectedOpen
   *   Whether the attributes element is expected to be open.
   */
  #[DataProvider('providerReferrer')]
  public function testReferrer(?string $referrer, bool $expectedOpen): void {
    $request = $this->container->get('request_stack')->getCurrentRequest();
    if ($referrer === 'config') {
      $referrer = 'https://example.com' . Url::fromRoute('menu_link_attributes.config')->toString();
    }
    if ($referrer !== NULL) {
      $request->headers->set('referer', $referrer);
    }

    $menuLink = MenuLinkContent::create([
      'title' => 'Example',
      'link' => ['uri' => 'route:<nolink>'],
      'menu_name' => 'main',
    ]);
    $form = $this->container->get('entity.form_builder')->getForm($menuLink);

    $this->assertSame($expectedOpen, !empty($form['options']['attributes']['#open']));
  }

  /**
   * Data provider for testReferrer().
   */
  public static function providerReferrer(): array {
    return [
      'no referrer' => [NULL, FALSE],
      'origin only' => ['https://example.com', FALSE],
      'malformed' => ['http:///example.com', FALSE],
      'other path' => ['https://example.com/node/1', FALSE],
      'config page' => ['config', TRUE],
    ];
  }

  /**
   * Tests menu_link_attributes_is_container_attribute() for unknown names.
   */
  public function testUnknownAttribute(): void {
    $this->assertFalse(menu_link_attributes_is_container_attribute('data-unknown'));
    $this->assertTrue(menu_link_attributes_is_container_attribute('container_data-unknown'));
  }

}
