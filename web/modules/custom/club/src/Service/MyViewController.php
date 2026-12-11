<?php

declare(strict_types=1);

namespace Drupal\club\Service;

use Drupal\club\Repository\MySqlViewRepository;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Link;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for displaying unique rides from the MySQL view.
 */
class MyViewController extends ControllerBase {

  /**
   * Constructs a MyViewController object.
   */
  public function __construct(
    protected MySqlViewRepository $viewRepository,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('club.mysql_view_repository'),
      $container->get('date.formatter'),
    );
  }

  /**
   * Displays MySQL view data: unique ride names with the most recent ride date.
   */
  public function content(): array {
    $data = $this->viewRepository->getViewData();

    // Process data into a render array (e.g., a table)
    $rows = [];
    foreach ($data as $item) {
      $rows[] = [
        $item->nid,
        Link::createFromRoute($item->title, 'entity.node.canonical', ['node' => $item->nid]),
        $this->dateFormatter->format((int) $item->created, 'short'),
      ];
    }

    return [
      '#type' => 'table',
      '#header' => [
        $this->t('NID'),
        $this->t('Title'),
        $this->t('Created'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No rides found.'),
      '#cache' => [
        'tags' => ['node_list:ride'],
      ],
    ];
  }
  
}
