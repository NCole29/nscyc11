<?php

declare(strict_types=1);

namespace Drupal\club\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Component\Utility\Html;
use Drupal\media\MediaInterface;
use Drupal\node\NodeInterface;

/**
 * Helper class for setting image name = Alt text and image category = node type.
 */
class RenameImages {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * Processes images in text and summary fields.
   */
  public function fixMedia(NodeInterface $node): void {
    $uuids = array_unique($this->getUUIDs($node)); 
    if (empty($uuids)) {
      return;
    }
    
    $image_cat = $this->getImageCatId($node);
    $media_entities = $this->entityTypeManager
      ->getStorage('media')
      ->loadByProperties(['uuid' => $uuids]);

    foreach ($media_entities as $media) {
      if ($media instanceof MediaInterface) {
        $this->updateMediaEntity($media, $image_cat);
      }
    }
  }

  /**
   * Processes images in paragraph components.
   */
  public function fixPmedia(NodeInterface $node): void {
    if (!$node->hasField('field_components') || $node->get('field_components')->isEmpty()) {
      return;
    }

    foreach ($node->get('field_components')->referencedEntities() as $paragraph) {
      if ($paragraph->hasField('field_image') && !$paragraph->get('field_image')->isEmpty()) {
        foreach ($paragraph->get('field_image')->referencedEntities() as $media) {
          if ($media instanceof MediaInterface) {
            $this->updateMediaEntity($media);
          }
        }
      }
    }
  }

  /**
   * Processes banner and gallery images.
   */
  public function fixBanners(NodeInterface $node): void {
    if (!$node->hasField('banner_image') || $node->get('banner_image')->isEmpty()) {
      return;
    }

    foreach ($node->get('banner_image')->referencedEntities() as $media) {
      if ($media instanceof MediaInterface) {
        $this->updateMediaEntity($media);
      }
    }
  }
  
  /**
   * Processes announcement, event, and ride images (limit 1 per page). 
   */
  public function fixOneImage($mid, string $nodeType): void {
    $media = $this->entityTypeManager->getStorage('media')->load($mid);
    if (!$media instanceof MediaInterface) {
      return;
    }
    
    $image_cat = $this->lookupCategoryTid($nodeType);
    $this->updateMediaEntity($media, $image_cat);
  }


  /**
   * Gets UUIDs for media embedded in summary and text fields.
   */
  public function getUUIDs(NodeInterface $node): array {
    $fields = ['field_summary', 'field_text'];
    $uuids = [];

    foreach ($fields as $field) {
      if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
        continue;
      }

      foreach ($node->get($field) as $item) {
        $text = $item->value ?? '';
        if (stripos($text, 'data-entity-type="media"') !== FALSE) {
          $dom = Html::load($text);
          $xpath = new \DOMXPath($dom);
          foreach ($xpath->query('//*[@data-entity-type="media" and @data-entity-uuid]') as $image) {
            if ($image instanceof \DOMElement) {
              $uuids[] = $image->getAttribute('data-entity-uuid');
            }
          }
        }
      }
    }

    return $uuids;
  }

  /**
   * Gets the image category taxonomy term ID for a node's bundle.
   */
  public function getImageCatId(NodeInterface $node): ?int {
    $node_type = ucfirst(str_replace('_', ' ', $node->bundle()));
    return $this->lookupCategoryTid($node_type) ?? $this->lookupCategoryTid('Other');
  }

  /**
   * Sets image name equal to Alt text by media ID.
   */
  public function setImageName(int $image_id): void {
    $media = $this->entityTypeManager->getStorage('media')->load($image_id);
    if ($media instanceof MediaInterface) {
      $this->updateMediaEntity($media);
    }
  }

  /**
   * Looks up a term ID in the image_category vocabulary.
   */
  protected function lookupCategoryTid(string $name): ?int {
    $terms = $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => 'image_category',
        'name' => $name,
      ]);

    $term = reset($terms);
    return $term ? (int) $term->id() : NULL;
  }
  
  /**
   * Updates a media entity's name and optional category, saving only if changed.
   */
  protected function updateMediaEntity(MediaInterface $media, ?int $image_cat = NULL): void {
    $changed = FALSE;
    $alt = $media->get('thumbnail')->alt ?? '';

    if ($alt !== '' && $media->label() !== $alt) {
      $media->setName($alt);
      $changed = TRUE;
    }

    if ($image_cat !== NULL && $media->hasField('field_image_category')) {
      if ((int) $media->get('field_image_category')->target_id !== $image_cat) {
        $media->set('field_image_category', $image_cat);
        $changed = TRUE;
      }
    }

    if ($changed) {
      $media->save();
    }
  }
}
