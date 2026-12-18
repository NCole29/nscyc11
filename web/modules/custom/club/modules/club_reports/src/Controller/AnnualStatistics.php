<?php

namespace Drupal\club_reports\Controller;

use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tabulates annual club statistics and stores them as club_statistic entities.
 */
final class AnnualStatistics implements ContainerInjectionInterface {

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LoggerChannelInterface $logger,
    private readonly RequestStack $requestStack,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
      $container->get('entity_type.manager'),
      $container->get('logger.factory')->get('club_reports'),
      $container->get('request_stack'),
    );
  }

  private function getTermId(string $name): ?int {
    $terms = $this->entityTypeManager
      ->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => 'statistics',
        'name' => $name,
      ]);
    $term = reset($terms);

    return $term ? (int) $term->id() : NULL;
  }
 
  private function saveStatistic(string $termName, int|string $value, int $year): void {
    $tid = $this->getTermId($termName);
    if ($tid === NULL) {
      $this->logger->warning('Missing statistics taxonomy term: @name', ['@name' => $termName]);
      return;
    }

    $storage = $this->entityTypeManager->getStorage('club_statistic');
    $entity = $storage->create([
      'statistic' => $tid,
      'year' => $year,
      'number' => $value,
    ]);
    $entity->save();
  }

  private function baseMembershipQuery(): \Drupal\Core\Database\Query\SelectInterface {
    $query = $this->database->select('civicrm_membership', 'm');
    $query->leftJoin('civicrm_contact', 'c', 'm.contact_id = c.id');
    $query
      ->condition('m.is_test', 0)
      ->condition('c.is_deleted', 0);

    return $query;
  }

  private function countRides(string $startDate, string $endDate): array {
    $nodeStorage = $this->entityTypeManager->getStorage('node');
    $bundles = ['ride', 'recurring_dates'];
    $scheduled = 0;
    $canceled = 0;

    foreach ($bundles as $bundle) {
      $scheduled += (int) $nodeStorage->getQuery()
        ->condition('type', $bundle)
        ->condition('field_date', $startDate, '>=')
        ->condition('field_date', $endDate, '<')
        ->accessCheck(FALSE)
        ->count()
        ->execute();

      $canceled += (int) $nodeStorage->getQuery()
        ->condition('type', $bundle)
        ->condition('field_date', $startDate, '>=')
        ->condition('field_date', $endDate, '<')
        ->condition('field_cancel', 1)
        ->accessCheck(FALSE)
        ->count()
        ->execute();
    }

    return [$scheduled, $canceled];
  }

  private function getNonmemberActivityTypeId(): ?string {
    $query = $this->database->select('civicrm_option_value', 'v');
    $query->leftJoin('civicrm_option_group', 'g', 'v.option_group_id = g.id');
    $value = $query
      ->fields('v', ['value'])
      ->condition('g.name', 'activity_type')
      ->condition('v.name', 'Attended ride as non-member')
      ->condition('v.is_active', 1)
      ->execute()
      ->fetchField();

    return ($value !== FALSE && $value !== NULL && (string) $value !== '')
      ? (string) $value
      : NULL;
  }

  private function countNonmemberStats(string $startDate, string $endDate): array {
    $activityTypeId = $this->getNonmemberActivityTypeId();
    if ($activityTypeId === NULL) {
      $this->logger->warning('Missing or inactive CiviCRM activity type: Attended ride as non-member.');
      return [0, 0, 0];
    }

    $query = $this->database->select('civicrm_activity', 'a');
    $query->leftJoin('civicrm_activity_contact', 'ac', 'a.id = ac.activity_id');
    $nonmembers = $query
      ->fields('a', ['id', 'activity_type_id', 'activity_date_time', 'subject'])
      ->fields('ac', ['contact_id'])
      ->condition('ac.record_type_id', 3)
      ->condition('a.activity_type_id', $activityTypeId)
      ->condition('a.activity_date_time', $startDate, '>=')
      ->condition('a.activity_date_time', $endDate, '<')
      ->execute()
      ->fetchAll();

    $total = count($nonmembers);
    $joinedAfter = 0;
    $joinedBefore = 0;

    foreach ($nonmembers as $nonmember) {
      if (empty($nonmember->contact_id)) {
        continue;
      }

      $activityDate = substr((string) $nonmember->activity_date_time, 0, 10);
      $memberships = $this->baseMembershipQuery()
        ->fields('m', ['status_id', 'start_date', 'end_date'])
        ->condition('m.contact_id', $nonmember->contact_id)
        ->condition('m.status_id', [1, 2, 4], 'IN')
        ->orderBy('m.start_date', 'ASC')
        ->execute()
        ->fetchAll();

      $hasBefore = FALSE;
      $hasAfter = FALSE;

      foreach ($memberships as $membership) {
        if (empty($membership->start_date)) {
          continue;
        }
        $startDate = substr((string) $membership->start_date, 0, 10);
        if ($startDate < $activityDate) {
          $hasBefore = TRUE;
        }
        elseif ($startDate >= $activityDate) {
          $hasAfter = TRUE;
        }
      }

      if ($hasBefore) {
        $joinedBefore++;
      }
      elseif ($hasAfter) {
        $joinedAfter++;
      }
    }

    return [$total, $joinedAfter, $joinedBefore];
  }

  public function tabulate(): Response {
    //Pass ?year=YYYY in the query string to backfill past years. 
    // https://d11.ddev.site/admin/help/club_test?year=2025
    $request = $this->requestStack->getCurrentRequest();
    $rawYear = $request?->query->get('year');
    $year = (is_string($rawYear) && preg_match('/^\d{4}$/', $rawYear))
      ? (int) $rawYear
      : (int) date('Y');

    $startDate = sprintf('%04d-01-01', $year);
    $endDate = sprintf('%04d-01-01', $year + 1);

    [$scheduledRides, $canceledRides] = $this->countRides($startDate, $endDate);
    $this->saveStatistic('Rides', $scheduledRides, $year);
    $this->saveStatistic('Canceled rides', $canceledRides, $year);

    $memberCount = (int) $this->baseMembershipQuery()
      ->condition('m.status_id', [1, 2], 'IN')
      ->countQuery()
      ->execute()
      ->fetchField();

    $newCount = (int) $this->baseMembershipQuery()
      ->condition('m.status_id', [1, 2], 'IN')
      ->condition('m.start_date', $startDate, '>=')
      ->condition('m.start_date', $endDate, '<')
      ->countQuery()
      ->execute()
      ->fetchField();

    $expiredCount = (int) $this->baseMembershipQuery()
      ->condition('m.status_id', 4)
      ->condition('m.end_date', $startDate, '>=')
      ->condition('m.end_date', $endDate, '<')
      ->countQuery()
      ->execute()
      ->fetchField();

    $this->saveStatistic('Members', $memberCount, $year);
    $this->saveStatistic('New members', $newCount, $year);
    $this->saveStatistic('Expired members', $expiredCount, $year);

    [$numNonmembers, $numJoinedAfter, $numJoinedBefore] = $this->countNonmemberStats($startDate, $endDate);
    $this->saveStatistic('Nonmember riders', $numNonmembers, $year);
    $this->saveStatistic('Nonmembers joined after', $numJoinedAfter, $year);
    $this->saveStatistic('Nonmembers joined before', $numJoinedBefore, $year);

    $this->logger->info(
      'End-of-year counts (@year). Rides: @rides scheduled, @cancel cancelled. Members: @members total, @new new, @expired expired. Nonmember riders: @nonmembers total, @joined joined after, @past joined before.',
      [
       '@year' => $year,
        '@rides' => $scheduledRides,
        '@cancel' => $canceledRides,
        '@members' => $memberCount,
        '@new' => $newCount,
        '@expired' => $expiredCount,
        '@nonmembers' => $numNonmembers,
        '@joined' => $numJoinedAfter,
        '@past' => $numJoinedBefore,
     ]
    );

    return new Response('', Response::HTTP_NO_CONTENT); 
 }

}
