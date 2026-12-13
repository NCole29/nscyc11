<?php

declare(strict_types=1);

namespace Drupal\club\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for theme preprocessing.
 */
class ClubPreprocess {

  use StringTranslationTrait;

  /**
   * Implements hook_preprocess_HOOK() for field.
   */
  #[Hook('preprocess_field')]
  public function preprocessFields(array &$variables): void {
    // Hide country name everywhere address is displayed.
    if ($variables['field_name'] === 'field_address') {
      foreach ($variables['items'] as &$item) {
        if (isset($item['content']['country']['#value'])) {
          $item['content']['country']['#value'] = '';
        }
      }
    }

    // Hide field_lunch_same if "Other, enter below".
    if (
      $variables['field_name'] === 'field_lunch_same' &&
      isset($variables['items'][0]['content']['#markup']) &&
      (string) $variables['items'][0]['content']['#markup'] === 'Other, enter below'
    ) {
      $variables['label_hidden'] = TRUE;
      $variables['items'][0]['content']['#markup'] = '';
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for status_messages.
   */
  #[Hook('preprocess_status_messages')]
  public function preprocessStatusMessages(array &$variables): void {
    if (empty($variables['message_list']['error'])) {
      return;
    }

    foreach ($variables['message_list']['error'] as $delta => $message) {
        $text = (string) $message;
        // Match the exact string or a distinctive substring.
        if (str_contains($text, 'One or dates reference a missing recurring rule')) {
          $variables['message_list']['error'][$delta] = $this->t('One or more recurring rides are missing a recurring date rule.');
        }
      }
  }

}
