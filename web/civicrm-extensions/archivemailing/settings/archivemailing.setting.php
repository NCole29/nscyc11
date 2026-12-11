<?php


/**
 * Settings used by archive mailing.
 */

return array(
  'archivemailing_last_opened_id' => array(
    'group_name' => 'Email Archiver',
    'group' => 'archivemailing',
    'name' => 'archivemailing_last_opened_id',
    'type' => 'Integer',
    'default' => 0,
    'is_domain' => 1,
    'is_contact' => 0,
    'description' => 'The last id in the mailing_event_opened table that we processed.',
    'help_text' => '',
	),
  'archivemailing_last_clicked_id' => array(
    'group_name' => 'Email Archiver',
    'group' => 'archivemailing',
    'name' => 'archivemailing_last_clicked_id',
    'type' => 'Integer',
    'default' => 0,
    'is_domain' => 1,
    'is_contact' => 0,
    'description' => 'The last id in the mailing_event_trackable_url_open table that we processed.',
    'help_text' => '',
	),
);

?>
