<?php
declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects
require_once 'housekeeping.civix.php';
// phpcs:enable

use CRM_Housekeeping_ExtensionUtil as E;

/**
 * Implements hook_civicrm_config().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_config/
 */
function housekeeping_civicrm_config(\CRM_Core_Config $config): void {
  _housekeeping_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_install
 */
function housekeeping_civicrm_install(): void {
  _housekeeping_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_enable
 */
function housekeeping_civicrm_enable(): void {
  _housekeeping_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_disable().
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_disable
 */
function housekeeping_civicrm_disable() {
  \Civi\Housekeeping\CoreJob::restore();
}

/**
 * Implements hook_civicrm_check().
 */
function housekeeping_civicrm_check(&$messages) {
  (new CRM_Housekeeping_Check())->check($messages);
}
