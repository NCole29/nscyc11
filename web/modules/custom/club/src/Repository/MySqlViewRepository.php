<?php

declare(strict_types=1);

namespace Drupal\club\Repository;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Statement\FetchAs;

/**
 * Repository service to fetch data from a MySQL database view.
 */
final class MySqlViewRepository {

  /**
   * Constructs a new MySqlViewRepository object.
   */
  public function __construct(
    protected Connection $database,
  ) {}

  /**
   * Fetch data from the MySQL view.
   *
   * @return array<int, array<string, mixed>>
   *   An array of associative records from the database view.
   */
  public function getViewData(): array {
    // Treat the MySQL view exactly like a normal read-only table.
    $query = $this->database->select('unique_rides', 'v')
      ->fields('v', ['nid', 'title', 'created'])
      ->orderBy('v.title', 'ASC');
    
   // return $query->execute()->fetchAll();
   return $query->execute()->fetchAll(FetchAs::Associative);
  }
}
