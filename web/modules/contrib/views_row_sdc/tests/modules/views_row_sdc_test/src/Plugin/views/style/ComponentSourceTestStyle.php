<?php

namespace Drupal\views_row_sdc_test\Plugin\views\style;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\Attribute\ViewsStyle;
use Drupal\views\Plugin\views\style\DefaultStyle;
use Drupal\views\ResultRow;
use Drupal\views_row_sdc\ComponentRowSourceInterface;

/**
 * Test style plugin providing values for component props and slots.
 */
#[ViewsStyle(
  id: "views_row_sdc_test_source",
  title: new TranslatableMarkup("Component source test"),
  help: new TranslatableMarkup("Test style providing component row sources."),
  theme: "views_view_unformatted",
  display_types: ["normal"],
  register_theme: FALSE,
)]
class ComponentSourceTestStyle extends DefaultStyle implements ComponentRowSourceInterface {

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['heading'] = ['default' => 'Style heading'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function getComponentRowSources(string $component_id, string $name, array $schema): array {
    // Slot definitions have no type.
    if (!array_key_exists('type', $schema)) {
      return [
        'footer' => 'Footer (render array)',
        'footer_text' => 'Footer text',
      ];
    }
    $types = (array) $schema['type'];
    if (in_array('string', $types, TRUE) && !array_key_exists('enum', $schema)) {
      return [
        'heading' => 'Heading',
        'missing' => 'Missing value',
      ];
    }
    if (in_array('integer', $types, TRUE)) {
      return ['count' => 'Count'];
    }
    if (in_array('boolean', $types, TRUE)) {
      return [
        'yes' => 'Always true',
        'no' => 'Always false',
      ];
    }
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function getComponentRowSourceValue(string $key, ResultRow $row): mixed {
    return match ($key) {
      'heading' => $this->options['heading'],
      'count' => 7,
      'yes' => TRUE,
      'no' => FALSE,
      'footer' => ['#markup' => '<em>Style footer</em>'],
      'footer_text' => 'Style footer text',
      default => NULL,
    };
  }

}
