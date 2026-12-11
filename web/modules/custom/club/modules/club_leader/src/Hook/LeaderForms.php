<?php

declare(strict_types=1);

namespace Drupal\club_leader\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\taxonomy\TermInterface;
use Drupal\taxonomy\VocabularyInterface;

/**
 * Hook implementations for the club_leader module.
 */
class LeaderForms {

  use StringTranslationTrait;

  /**
   * Constructs a LeaderForms hook handler.
   */
  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RouteMatchInterface $routeMatch,
  ) {
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function leaderFormAlter(array &$form, FormStateInterface $form_state, $form_id): void {
    if ($form_id !== 'club_leader_form') {
      return;
    }

    // Disable Club positions if the 'positions' vocabulary has no terms.
    $positions = $this->entityTypeManager->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'positions']);

    if (!$positions && isset($form['position'])) {
      $link = Link::fromTextAndUrl(
        $this->t('Club positions taxonomy'),
        Url::fromRoute('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => 'positions'])
      )->toString();

      $form['position']['#disabled'] = TRUE;
      $form['position']['widget']['#title'] = $this->t('Please fill the @link to enable this field.', [
        '@link' => $link,
      ]);
    }
    
    // Hide the time portion of date widgets when present.
    foreach (['field_start_date', 'field_end_date', 'field_start_date', 'field_end_date'] as $date_field) {
      if (isset($form[$date_field]['widget'][0]['value'])) {
        $form[$date_field]['widget'][0]['value']['#date_time_element'] = 'none';
        $form[$date_field]['widget'][0]['value']['#date_time_format'] = '';
      }
    }

    // Hide 'name' field on Add form (entity ID is empty before initial save).
    $form_object = $form_state->getFormObject();
    if ($form_object && method_exists($form_object, 'getEntity') && isset($form['name'])) {
      $entity = $form_object->getEntity();
      if ($entity && !$entity->id()) {
        $form['name']['#access'] = FALSE;
      }
    }
  }

  /**
   * Implements hook_form_taxonomy_overview_terms_alter().
   */
  #[Hook('form_taxonomy_overview_terms_alter')]
  public function positionsFormAlter(array &$form, FormStateInterface $form_state, $form_id): void {
    $vocabulary = $this->routeMatch->getParameter('taxonomy_vocabulary');
    $vid = $vocabulary instanceof VocabularyInterface ? $vocabulary->id() : (string) $vocabulary;

    if ($vid !== 'positions' || empty($form['terms']['#header'])) {
      return;
    }

    $form['terms']['#header'] = array_merge(
      array_slice($form['terms']['#header'], 0, 1, TRUE),
      [
        'category' => $this->t('Category'),
        'drupal_role' => $this->t('Drupal role'),
        'disabled' => $this->t('Disabled'),
      ],
      array_slice($form['terms']['#header'], 1, NULL, TRUE)
    );

    foreach ($form['terms'] as &$row) {
      if (!is_array($row) || empty($row['#term']) || !$row['#term'] instanceof TermInterface) {
        continue;
      }

      /** @var \Drupal\taxonomy\TermInterface $term */
      $term = $row['#term'];

      $category_value = ($term->hasField('field_position_category') && !$term->get('field_position_category')->isEmpty())
        ? (string) $term->get('field_position_category')->value
        : '';

      $role_label = NULL;
      if ($term->hasField('field_website_role') && !$term->get('field_website_role')->isEmpty()) {
        $role_entity = $term->get('field_website_role')->entity;
        if ($role_entity) {
          $role_label = $role_entity->label();
        }
      }

      $is_disabled = ($term->hasField('field_disabled') && !$term->get('field_disabled')->isEmpty())
        ? (bool) $term->get('field_disabled')->value
        : FALSE;

      $extra_cells = [
        'category' => [
          '#type' => 'item',
          '#markup' => $category_value,
        ],
        'drupal_role' => [
          '#type' => 'item',
          '#markup' => $role_label ?? '',
        ],
        'disabled' => [
          '#type' => 'item',
          '#markup' => $is_disabled ? $this->t('Yes') : '-',
        ],
      ];

      $row = array_merge(
        array_slice($row, 0, 1, TRUE),
        $extra_cells,
        array_slice($row, 1, NULL, TRUE)
      );
    }
    unset($row);
  }

}
