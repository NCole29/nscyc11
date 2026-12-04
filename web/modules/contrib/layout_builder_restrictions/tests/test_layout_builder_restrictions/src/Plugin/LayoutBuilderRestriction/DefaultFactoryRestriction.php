<?php

declare(strict_types=1);

namespace Drupal\test_layout_builder_restrictions\Plugin\LayoutBuilderRestriction;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder_restrictions\Attribute\LayoutBuilderRestriction;
use Drupal\layout_builder_restrictions\Plugin\LayoutBuilderRestrictionBase;

/**
 * Provides a test restriction plugin with no services to inject.
 */
#[LayoutBuilderRestriction(
  id: 'default_factory_restriction',
  title: new TranslatableMarkup('Default factory restriction'),
  description: new TranslatableMarkup('Tests the inherited plugin factory.'),
)]
class DefaultFactoryRestriction extends LayoutBuilderRestrictionBase {

  /**
   * Returns the configuration passed through the inherited factory.
   */
  public function getConfiguration(): array {
    return $this->configuration;
  }

}
