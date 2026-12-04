<?php

namespace Drupal\views_row_sdc;

use Drupal\views\ResultRow;

/**
 * Implemented by Views style plugins that provide values for component rows.
 *
 * When the display's style plugin implements this interface, the sources it
 * returns are listed in the prop and slot drop-downs of the "Single Directory
 * Component" row plugin, in an option group labelled with the style's title.
 */
interface ComponentRowSourceInterface {

  /**
   * Gets the sources this style offers for a component prop or slot.
   *
   * @param string $component_id
   *   The component plugin ID, e.g. 'advent_calendar:door'.
   * @param string $name
   *   The prop or slot name.
   * @param array $schema
   *   The prop's JSON schema, or the slot definition. The style can use this
   *   to offer only sources that suit the prop's type. Slot definitions have
   *   no "type" key.
   *
   * @return array
   *   Labels keyed by source key. Keys must not contain ':'.
   */
  public function getComponentRowSources(string $component_id, string $name, array $schema): array;

  /**
   * Gets the value of a source for a row.
   *
   * @param string $key
   *   A key returned by getComponentRowSources().
   * @param \Drupal\views\ResultRow $row
   *   The result row being rendered.
   *
   * @return mixed
   *   The value, or NULL if the source has no value. NULL leaves the prop or
   *   slot unset so the component's default applies. Scalar values get the
   *   same type handling as field values. For slots, a render array is used
   *   as is, and anything else is output as markup.
   */
  public function getComponentRowSourceValue(string $key, ResultRow $row): mixed;

}
