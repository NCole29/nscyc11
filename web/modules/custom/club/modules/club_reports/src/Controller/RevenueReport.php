<?php

declare(strict_types=1);

namespace Drupal\club_reports\Controller;

use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a page with revenue for memberships and events by year.
 */
final class RevenueReport implements ContainerInjectionInterface {

  use StringTranslationTrait;

  private const CONTRIBUTION_STATUS_COMPLETED = 1;

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('database'),
    );
  }

  /**
   * Builds the revenue report render array.
   */
  public function getRevenue(): array {
    // Aggregate revenue by year and financial type (excluding current year).
    $current_year = (int) date('Y');
    $rows_raw = $this->database->query(
      'SELECT YEAR(receive_date) AS year,
              financial_type_id AS type,
              SUM(total_amount) AS total,
              SUM(net_amount) AS net,
              SUM(fee_amount) AS fees
       FROM {civicrm_contribution}
       WHERE contribution_status_id = :cstatus
         AND is_test = :test
         AND YEAR(receive_date) <= :max_year
       GROUP BY YEAR(receive_date), financial_type_id
       ORDER BY year DESC, type ASC',
      [
        ':cstatus' => self::CONTRIBUTION_STATUS_COMPLETED,
        ':test' => 0,
        ':max_year' => $current_year,
      ]
    )->fetchAll();

    // Load financial type labels. 
    $type_records = $this->database->query(
      'SELECT id AS type, name FROM {civicrm_financial_type} ORDER BY id ASC'
    )->fetchAll();

    $type_labels = [];
    foreach ($type_records as $record) {
      $type_labels[(int) $record->type] = (string) $record->name;
    }

    // Pivot into $matrix[$year][$type] and collect unique years/types.
    $matrix = [];
    $years = [];
    $types = [];

    foreach ($rows_raw as $row) {
      $year = (int) $row->year;
      $type = (int) $row->type;

      $years[$year] = $year;
      $types[$type] = $type;

      $matrix[$year][$type] = [
        'total' => (float) ($row->total ?? 0),
        'net' => (float) ($row->net ?? 0),
        'fees' => (float) ($row->fees ?? 0),
      ];
    }

    krsort($years);
    ksort($types);

    // Build header with blank cell above Year + 3 colspan columns per financial type.
    $header = [];
    $header[] = null;
    foreach ($types as $type) {
      $label = $type_labels[$type] ?? $this->t('Type @id', ['@id' => $type]);
      $header[] = [
        'data' => $label,
        'colspan' => 3,
      ];
    }

    // Subheader row for Total / Net / Fees under each type.
    $rows = [];
    if ($years !== [] && $types !== []) {
      $subheader = [];
      $subheader[] = $this->t('Year'); 
      foreach ($types as $type) {
        $subheader[] = $this->t('Total');
        $subheader[] = $this->t('Net');
        $subheader[] = $this->t('Fees');
      }
      $rows[] = [
        'data' => $subheader,
        'class' => ['revenue-subheaders'],
      ];

      foreach ($years as $year) {
        $row_cells = [
          ['data' => (string) $year, 'header' => TRUE],
        ];
        foreach ($types as $type) {
          $metrics = $matrix[$year][$type] ?? ['total' => 0.0, 'net' => 0.0, 'fees' => 0.0];
          $row_cells[] = number_format($metrics['total'], 2);
          $row_cells[] = number_format($metrics['net'], 2);
          $row_cells[] = number_format($metrics['fees'], 2);
        }
        $rows[] = $row_cells;
      }
    }

    return [
      '#attached' => [
        'library' => [
          'nsctheme/club-tables',
        ],
      ],
      '#cache' => [
        'max-age' => 0,
      ],
      'title' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Revenue by Year and Source'),
      ],
      'table' => [
        '#type' => 'table',
        '#header' => $header,
        '#rows' => $rows,
        '#empty' => $this->t('No content has been found.'),
        '#attributes' => [
          'class' => ['w3-table-all', 'revenue-table', 'number-table', 'w3-medium'],
        ],
      ],
      'footer' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['footer']],
        'summary' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('This table totals all completed contributions. Results may differ from CiviCRM contribution reports, which exclude contributions from deleted contacts.'),
        ],
        'note' => [
          '#type' => 'html_tag',
          '#tag' => 'small',
          '#value' => $this->t('Note: This report is produced by club_reports/src/Controller/RevenueReport.php.'),
        ],
      ],
    ];
  }

}
