<?php

/**
 * Job.RecordEmailEngagement API specification (optional)
 * This is used for documentation and validation.
 *
 * @param array $spec description of fields supported by this API call
 * @return void
 * @see http://wiki.civicrm.org/confluence/display/CRM/API+Architecture+Standards
 */
function _civicrm_api3_job_record_email_engagement_spec(&$spec) {
  $spec['contact_id']['api_required'] = 0;
  $spec['contact_id']['title'] = 'Contact Id';
  $spec['contact_id']['description'] = 'Optionally pass a contact_id to run only for the given contact.';

  $spec['max_contacts']['api_required'] = 0;
  $spec['max_contacts']['title'] = 'Max Contacts';
  $spec['max_contacts']['description'] = 'Specify the maximum number of contacts to run on one go. Default 1800.';

  $spec['max_seconds']['api_required'] = 0;
  $spec['max_seconds']['title'] = 'Max Seconds';
  $spec['max_seconds']['description'] = 'Specify the maximum number of seconds to spend executing the task. Default 5000.';
}

/**
 * Job.RecordEmailEngagement API
 *
 * @param array $params
 * @return array API result descriptor
 * @see civicrm_api3_create_success
 * @see civicrm_api3_create_error
 * @throws API_Exception
 */
function civicrm_api3_job_record_email_engagement($params) {
  $contactId = $params['contact_id'] ?? NULL;
  $maxContacts = $params['max_contacts'] ?? 1800;
  $maxSeconds = $params['max_seconds'] ?? 5000;

  $results = \Civi\Api4\MailingArchiveUtilities::recordEmailEngagement()
    ->setContactId($contactId)
    ->setMaxContacts($maxContacts)
    ->setMaxSeconds($maxSeconds)
    ->execute()->first();
  
  return civicrm_api3_create_success($results, $params);
}

