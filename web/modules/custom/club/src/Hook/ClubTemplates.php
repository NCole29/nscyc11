<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\AdminContext;

/**
 * Hook implementations for templates, theme registry, and page attachments.
 */
class ClubTemplates {

  /**
   * Constructs a new ClubTemplates object.
   */
  public function __construct(
    protected AdminContext $adminContext,
    protected ExtensionPathResolver $extensionPathResolver,
  ) {}

  /**
   * Implements hook_theme().
   *
   * Note: Only keep this if the 'club' module owns these templates.
   * If altering the contributed FontAwesome module's templates, move 'uri'
   * into registryAlter() instead.
   */
  #[Hook('theme')]
  public function addTemplates(): array {
    return [
      'fontawesomeicons' => [
        'variables' => [
          'icons' => NULL,
          'layers' => FALSE,
        ],
      ],
      'fontawesomeicon' => [
        'variables' => [
          'tag' => 'i',
          'iconset' => '',
          'name' => NULL,
          'style' => NULL,
          'settings' => NULL,
          'transforms' => NULL,
          'mask' => NULL,
          'css' => NULL,
          'uri' => NULL,
        ],
      ],
    ];
  }
  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function adminStyles(array &$attachments): void {
    // Vary cache by whether the current route is an admin route.
    //$attachments['#cache']['contexts'][] = 'route.is_admin';//This throws error

    if ($this->adminContext->isAdminRoute()) {
      $attachments['#attached']['library'][] = 'club/admin-overrides';
    }
  }

  /**
   * Implements hook_theme_registry_alter().
   */
  #[Hook('theme_registry_alter')]
  public function registryAlter(array &$theme_registry): void {
    if (isset($theme_registry['focal_point_preview_page'])) {
      $custom_module_path = $this->extensionPathResolver->getPath('module', 'club');
      $theme_registry['focal_point_preview_page']['path'] = $custom_module_path . '/templates';
      $theme_registry['focal_point_preview_page']['template'] = 'focal-point-preview-custom';
    }
  }

}