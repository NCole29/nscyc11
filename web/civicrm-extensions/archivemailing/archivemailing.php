<?php

require_once 'archivemailing.civix.php';
// phpcs:disable
use CRM_Archivemailing_ExtensionUtil as E;
// phpcs:enable

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function archivemailing_civicrm_config(&$config) {
  _archivemailing_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function archivemailing_civicrm_install() {
  _archivemailing_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function archivemailing_civicrm_enable() {
  _archivemailing_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_pageRun().
 */
function archivemailing_civicrm_pageRun(&$page) {
  $pageName = get_class($page);

  if ($pageName == 'CRM_Mailing_Page_Report') {
    // Display the archived stats, otherwise all stats will be zero (because we deleted them)
    $smarty = CRM_Core_Smarty::singleton();
    $report = $smarty->getTemplateVars()['report'];

    if (!empty($report['mailing']['is_archived'])) {
      // @todo Use api4? or dao?
      $dao = CRM_Core_DAO::executeQuery('SELECT * FROM civicrm_mailing_archive_stat WHERE mailing_id = %1', [
        1 => [$report['mailing']['id'], 'Positive'],
      ]);

      if ($dao->fetch()) {
        $report['event_totals']['queue'] = $dao->recipients;
        $report['event_totals']['delivered'] = $dao->deliveries;
        $report['event_totals']['delivered_rate'] = $dao->recipients ? $dao->deliveries / $dao->recipients * 100 : 0;
        $report['event_totals']['forward'] = $dao->forwards;
        $report['event_totals']['reply'] = $dao->replies;
        $report['event_totals']['unsubscribe'] = $dao->unsubscribes;
        $report['event_totals']['unsubscribe_rate'] = $dao->recipients ? $dao->unsubscribes / $dao->recipients * 100 : 0;
        $report['event_totals']['optout'] = $dao->optouts;
        $report['event_totals']['optout_rate'] = $dao->recipients ? $dao->optouts / $dao->recipients * 100 : 0;
        $report['event_totals']['bounce'] = $dao->bounces;
        $report['event_totals']['bounce_rate'] = $dao->recipients ? $dao->bounces / $dao->recipients * 100 : 0;
        $report['event_totals']['opened'] = $dao->opens;
        $report['event_totals']['opened_rate'] = $dao->deliveries ? $dao->opens / $dao->deliveries * 100 : 0;
        // url is a number
        $report['event_totals']['url'] = $dao->clicks;
        $report['event_totals']['clickthrough_rate'] = $dao->deliveries ? $dao->clicks / $dao->deliveries * 100 : 0;
        $smarty->assign('report', $report);
      }
    }
  }
}
