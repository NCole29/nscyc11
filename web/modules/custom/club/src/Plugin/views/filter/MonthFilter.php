<?php

declare(strict_types=1);

namespace Drupal\club\Plugin\views\filter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\FilterPluginBase;
use Drupal\views\Plugin\views\query\Sql;

/**
 * Filters nodes by the month of a datetime field.
 */
#[ViewsFilter(
  id: 'month_filter',
)]
final class MonthFilter extends FilterPluginBase {

  /**
   * {@inheritdoc}
   */
  public $noOperator = TRUE;

  /**
   * Returns month options keyed by zero-padded month ('01' to '12').
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  private function getMonthOptions(): array {
    return [
      '01' => $this->t('January'),
      '02' => $this->t('February'),
      '03' => $this->t('March'),
      '04' => $this->t('April'),
      '05' => $this->t('May'),
      '06' => $this->t('June'),
      '07' => $this->t('July'),
      '08' => $this->t('August'),
      '09' => $this->t('September'),
      '10' => $this->t('October'),
      '11' => $this->t('November'),
      '12' => $this->t('December'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function valueForm(&$form, FormStateInterface $form_state): void {
    $form['value'] = [
      '#type' => 'select',
      '#title' => $this->t('Month'),
      '#options' => $this->getMonthOptions(),
      '#default_value' => is_string($this->value) ? $this->value : '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function acceptExposedInput($input): bool {
    if (empty($this->options['exposed'])) {
      return TRUE;
    }

    $identifier = $this->options['expose']['identifier'];
    $value = $input[$identifier] ?? '';

    if ($value === '' || $value === NULL) {
      return FALSE;
    }

    if (!array_key_exists((string) $value, $this->getMonthOptions())) {
      return FALSE;
    }

    $this->value = (string) $value;
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    $month = is_string($this->value) ? $this->value : '';
    if (!array_key_exists($month, $this->getMonthOptions())) {
      return;
    }

    if (!$this->query instanceof Sql) {
      return;
    }

    $this->ensureMyTable();
    $field = "$this->tableAlias.$this->realField";
    $month_expression = $this->query->getDateFormat($field, 'm');
    $placeholder = $this->placeholder();

    $this->query->addWhereExpression($this->options['group'], "$month_expression = $placeholder", [
      $placeholder => $month,
    ]);
  }

}
