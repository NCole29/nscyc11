<?php

/**
 * @file
 * Deprecated procedural functions, kept for backwards compatibility.
 *
 * These functions used to live in leaflet.module. They now call the
 * leaflet.service service. The file is loaded by leaflet.module, so that
 * leaflet.module itself holds no function without #[LegacyHook].
 */

/**
 * Get all available Leaflet map definitions.
 *
 * @param string $map
 *   The specific map definition string.
 *
 * @return array
 *   The leaflet maps definition array.
 *
 * @deprecated in leaflet:10.4.14 and is removed from leaflet:11.0.0. Use
 *   \Drupal::service('leaflet.service')->leafletMapGetInfo() instead.
 *
 * @see https://www.drupal.org/node/3619765
 */
function leaflet_map_get_info($map = NULL) {
  @trigger_error('leaflet_map_get_info() is deprecated in leaflet:10.4.14 and is removed from leaflet:11.0.0. Use \Drupal::service(\'leaflet.service\')->leafletMapGetInfo() instead. See https://www.drupal.org/node/3619765', E_USER_DEPRECATED);
  return \Drupal::service('leaflet.service')->leafletMapGetInfo($map);
}
