<?php

namespace Drupal\leaflet\Hook;

use Drupal\Core\Render\Element;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for leaflet.
 */
class LeafletHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme() {
    return [
      'leaflet_map' => [
        'variables' => [
          'map_id' => NULL,
          'height' => '400px',
          'map' => [],
        ],
      ],
    ];
  }

  /**
   * Implements hook_leaflet_map_info().
   */
  #[Hook('leaflet_map_info')]
  public function leafletMapInfo() {
    return [
      'openstreetmap' => [
        'label' => 'OpenStreetMap',
        'description' => $this->t('Leaflet default base Map.'),
        'settings' => [
          'dragging' => TRUE,
          'touchZoom' => TRUE,
          'scrollWheelZoom' => TRUE,
          'doubleClickZoom' => TRUE,
          'zoomControl' => TRUE,
          'zoomControlPosition' => 'topleft',
          'attributionControl' => TRUE,
          'trackResize' => TRUE,
          'fadeAnimation' => TRUE,
          'zoomAnimation' => TRUE,
          'closePopupOnClick' => TRUE,
          'worldCopyJump' => TRUE,
        ],
        'layers' => [
          'OpenStreetMap' => [
            'urlTemplate' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'options' => [
              'maxZoom' => 19,
              // Kept as TranslatableMarkup (not cast to string) so that the
              // language-agnostic leaflet_map_info cache stays valid: it is
              // translated when serialized into drupalSettings.
              'attribution' => $this->t('&copy; <a href=":url" rel="noopener noreferrer">OpenStreetMap</a> contributors', [
                ':url' => 'https://www.openstreetmap.org/copyright',
              ]),
            ],
          ],
        ],
      ],
    ];
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state) {
    if (isset($form['#leaflet_widget_geojson_overlays']) && isset($form['#leaflet_widget_geojson_overlays']['widget_id']) && is_array($form['#leaflet_widget_geojson_overlays']['sources_fields'])) {
      $ajax_array = [
        'callback' => 'Drupal\leaflet\Plugin\Field\FieldWidget\LeafletDefaultWidget::updateLeafletWidgetGeoJsonOverlaysAjax',
        'wrapper' => $form['#leaflet_widget_geojson_overlays']['widget_id'],
        'event' => 'change',
      ];
      $source_field_text = $this->t('<div><em>Note: This field is acting as source of Leaflet Widget Map GeoJSON Overlays.</em></div>');
      foreach ($form['#leaflet_widget_geojson_overlays']['sources_fields'] as $form_field) {
        if (is_string($form_field) && isset($form[$form_field])) {
          foreach (Element::children($form[$form_field]['widget']) as &$widget_index) {
            if ($widget_index !== 'add_more') {
              if (isset($form[$form_field]['widget'][$widget_index]['value'])) {
                $form[$form_field]['widget'][$widget_index]['value']['#ajax'] = $ajax_array;
                $form[$form_field]['widget'][$widget_index]['value']['#description'] .= $source_field_text;
              }
              if (isset($form[$form_field]['widget'][$widget_index]['uri'])) {
                $form[$form_field]['widget'][$widget_index]['uri']['#ajax'] = $ajax_array;
                $form[$form_field]['widget'][$widget_index]['uri']['#description'] .= $source_field_text;
              }
            }
          }
        }
      }
    }
  }

}
