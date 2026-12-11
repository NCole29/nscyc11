<?php

namespace Drupal\club\Plugin\Field\FieldFormatter;

use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceFormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * Plugin implementation for link to the user webform contact form.
 * field_disabled was removed from the user account settings and removed here.
 */
#[FieldFormatter(
  id: "contact_person",
  label: new TranslatableMarkup("Link to person contact form"),
  field_types: ["entity_reference"]
)]

class ContactPerson extends EntityReferenceFormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $elements = [];

    foreach ($this->getEntitiesToView($items, $langcode) as $delta => $entity) {
      $label = $entity->label();

      $url = Url::fromRoute('entity.webform.canonical', ['webform' => 'contact_person'], [
        'query' => [
          'uid' => $entity->id(),
          'username' => $label,
        ],
        'attributes' => [
          'class' => ['webform-dialog', 'webform-dialog-normal'], 
        ],
      ]);
      $elements[$delta] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => $url,
      ];
      $cacheability = CacheableMetadata::createFromObject($entity);
      $cacheability->addCacheTags(['webform:contact_person']);
      $cacheability->applyTo($elements[$delta]);
    }

    if (!empty($elements)) {
      $elements['#attached']['library'][] = 'webform/webform.dialog';
    }
    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getFieldStorageDefinition()->getSetting('target_type') === 'user';
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity): AccessResultInterface {
    return $entity->access('view label', NULL, TRUE);
  }
}