<?php

namespace Drupal\club\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceFormatterBase;

/**
 * Plugin implementation of the 'entity reference taxonomy term' formatter.(new link to webform).
 */
#[FieldFormatter(
  id: 'contact_admin_mailbox',
  label: new TranslatableMarkup('Link to admin mailbox contact form'),
  field_types: [
    'entity_reference',
  ],
)]
class ContactAdminMailbox extends EntityReferenceFormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode) {
    $elements = [];

    foreach ($this->getEntitiesToView($items, $langcode) as $delta => $entity) {
      $value = (int) $entity->id();

      // 56 = Personal contact form.
      if ($value !== 56) {
        $url = Url::fromRoute('entity.webform.canonical', ['webform' => 'contact_us'], [
          'query' => [
            'id' => 0,
            'mail_to' => $value,
          ],
          'attributes' => [
            'class' => ['webform-dialog', 'webform-dialog-normal'],
          ],
        ]);
        $elements[$delta] = [
          '#type' => 'link',
          '#title' => $entity->label(),
          '#url' => $url,
          '#attached' => [
            'library' => [
              'webform/webform.dialog',
            ],
          ],
        ];  

        // Apply entity cacheability and target webform cache tag to this item.
        $cacheability = CacheableMetadata::createFromObject($entity);
        $cacheability->addCacheTags(['webform:contact_us']);
        $cacheability->applyTo($elements[$delta]);
      }
    }

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    // This formatter is only available for taxonomy terms.
    return $field_definition->getFieldStorageDefinition()->getSetting('target_type') === 'taxonomy_term';
  }

}
