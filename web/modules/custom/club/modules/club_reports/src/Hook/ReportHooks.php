<?php

declare(strict_types=1);

namespace Drupal\club_reports\Hook;

use Drupal\club_reports\Controller\AnnualStatistics;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for club_reports.
 */
final class ReportHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly StateInterface $state,
    #[Autowire(service: 'logger.channel.club_reports')]
    private readonly LoggerChannelInterface $logger,
    #[Autowire(service: 'club_reports.annual_stats')]
    private readonly AnnualStatistics $annualStats,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function reportHelp(string $route_name, RouteMatchInterface $route_match): array|string|null {
    if ($route_name !== 'help.page.club_reports') {
      return NULL;
    }

    return [
      'about_heading' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => $this->t('About')],
      'about_body' => [
        '#markup' => '<p>' . $this->t('This module provides Annual membership counts calculated from CiviCRM <u>contribution</u> data. CiviCRM membership data are not used because members have a single membership record that is updated upon renewal and membership may not be continuous.') . '</p>'
          . '<p><strong>' . $this->t('Annual membership is necessarily a point-in-time measure. It is calculated as of year-end.') . '</strong></p>',
      ],
      'uses_heading' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => $this->t('Uses')],
      'uses_list' => [
        '#markup' => '<dl>'
          . '<dt>' . $this->t('View the Annual Membership Report') . '</dt>'
          . '<dd>' . $this->t('This report is displayed in a block. Upon installation, this block is placed on a Membership Statistics node along with blocks displaying current membership statistics from <a href=":url">View &gt; CiviCRM Contacts</a>.', [':url' => '/admin/structure/views']) . '</dd>'
          . '<dt>' . $this->t('Process Historic Membership Contributions') . '</dt>'
          . '<dd>' . $this->t('Describe how historical contributions are processed here.') . '</dd>'
          . '</dl>',
      ],
      'processes_heading' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => $this->t('Related Processes')],
      'processes_table' => [
        '#type' => 'table',
        '#header' => [$this->t('Task'), $this->t('Instructions')],
        '#rows' => [
          [
            $this->t('Enter current membership fees'),
            ['data' => ['#markup' => $this->t('Go to <a href=":url">CiviCRM &gt; Administer &gt; CiviMember &gt; Membership types</a>.', [':url' => '/civicrm/admin/member/membershipType'])]],
          ],
          [
            $this->t('Revise current membership fees'),
            ['data' => ['#markup' => $this->t('Put the site in maintenance mode, load the Annual Membership report to process existing records with the current membership fees, then revise the fees at <a href=":url">CiviCRM &gt; Administer &gt; CiviMember &gt; Membership types</a>.', [':url' => '/civicrm/admin/member/membershipType'])]],
          ],
        ],
      ],
    ];
  }

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $request_time = $this->time->getRequestTime();
    $month_day = $this->dateFormatter->format($request_time, 'custom', 'm-d');

    if ($month_day !== '12-31') {
      return;
    }

    $current_year = (int) $this->dateFormatter->format($request_time, 'custom', 'Y');
    $last_year = (int) $this->state->get('club_reports.annual_stats_last_execution_year', 0);

    if ($current_year <= $last_year) {
      return;
    }

    try {
      $this->AnnualStatistics->tabulate();
      $this->state->set('club_reports.annual_stats_last_execution_year', $current_year);
      $this->logger->info('Ran annual statistics for the year @year.', ['@year' => $current_year]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Failed running annual statistics for @year: @message', [
        '@year' => $current_year,
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }
  }

}
