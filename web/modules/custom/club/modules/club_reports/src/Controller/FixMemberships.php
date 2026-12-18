<?php

declare(strict_types=1);

namespace Drupal\club_reports\Controller;

use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class FixMemberships implements ContainerInjectionInterface {

	use StringTranslationTrait;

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
	 * Identify contacts with multiple memberships in civicrm_membership table.
	 * Combine memberships by assigning all contributions to the CURRENT or most recent membership.
	 * Then delete memberships with no contributions.
	 * Number of payment records are unchanged because we just move them.
	 */
	public function mergeMemberships(): array {
		$build = [];
		$build['start_counts'] = $this->getCounts('START'); 

		$print = 0; // 1 = TESTING - print and do not update database

		// CiviCRM custom tables differ by installation.
		// nsc.ddev.site:   TABLE = civicrm_value_contacts_8   COLUMN = fixed_multiple_membership_record_12
		// dev.nscyc, nscyc TABLE = civicrm_value_contacts_6   COLUMN = fixed_multiple_membership_record_8
		if (\Drupal::request()->getHost() == 'nsc.ddev.site') {
			$customTable = 8;
			$customColumn = 12;
		} else {
			$customTable = 6;
			$customColumn = 8;
		}

		// Fetch contacts with multiple membership records and convert object to array.
		$contact_list = $this->database->query(
			'SELECT contact_id FROM {civicrm_membership} GROUP BY contact_id HAVING COUNT(contact_id) > 1'
		)->fetchAll();
		$contacts = json_decode(json_encode($contact_list), true);

		$counter = 0; // Initialize the number of contacts fixed.
		$now = strtotime(date("Y-m-d")); // Needed for end-date adjustment when there are multiple current memberships

		// For each contact with two membership records, retrieve and process membership records.
		foreach ($contacts as $contact) {
			$counter++;
			$contact_id = reset($contact); // Convert to string.
			$current = null;
			$first_join_date = null;

			// Retrieve membership records and convert object to array.
			$member_obj = $this->database->query(
				'SELECT id, contact_id, join_date, start_date, end_date, status_id 
				  FROM {civicrm_membership} 
					WHERE contact_id = :contact', [':contact' => $contact_id, ]
				)->fetchAll();
			$memberships = json_decode(json_encode($member_obj), true);

			// Remove null values and transpose array columns (removing NULL from array does not change array key).
			$membership_ids = array_column($memberships, 'id');
			$join_dates     = array_diff(array_column($memberships, 'join_date'), array(null));
			$end_dates      = array_diff(array_column($memberships, 'end_date'), array(null));
			$status_ids     = array_diff(array_column($memberships, 'status_id'), array(null));

			// Get array index (key) of max(id) and last_end_date
			$last_id = array_search(max($membership_ids), $membership_ids);
			$last_end_date = array_search(max($end_dates), $end_dates);

			// Keep first join_date (need IF because dates may be NULL)
			if (count($join_dates) > 0)  {
				$first_join_date = min($join_dates);
			}

			// If just one active membership, keep that "current" record.
			// If more than one active membership (New or Current) - sum "days to end" to set end date
			$num_active = 0;
			$days_to_end = 0;
			$new_enddate = '';

			if (count($status_ids) > 0)  {
				foreach ($status_ids as $key => $status) {
					if ($status == '1' | $status == '2') {
						$num_active++;
						$current = $key; // Keeps the last one 
						$days_left = strtotime($end_dates[$key]) - $now;
						$days_to_end = $days_to_end + $days_left;
					}
				}

				if($days_to_end > 0) {
					$timestamp = $now + $days_to_end; 
					$new_enddate = date("Y", $timestamp) . '-' . date("m", $timestamp) . '-' . date("d", $timestamp);
				}
			}

			// Get array KEY for membership that we keep.
			// PHP treats zero like empty; since array keys start with zero, check if value is integer.
			if ($current !== null) {
				$key = $current;
			} else if (is_int($last_end_date)) {
				$key = $last_end_date;
			} else {
				$key = $last_id;
			}
			$keep_id = $membership_ids[$key];


			// ******************  Print *******************************
			if ($print == 1) {
				echo '<h3>Contact id: ' . $contact_id . ' -- BEFORE FIX</h3>' ;
				!kint($memberships);
				echo	'Keys:<br>Current: ' . $current . '<br>Last enddate: '  . $last_end_date . '<br>Last ID: ' . $last_id . '<br>';
				echo 'Number active: ' . $num_active . '<br>New end date: ' . $new_enddate ; 

				// Retrieve membership to keep.
				$keep_obj = $this->database->query("SELECT id, contact_id, join_date, start_date, end_date, status_id FROM {civicrm_membership} WHERE id = :mem_id", [':mem_id' => $keep_id, ])
				->fetchAll();
				$keep = json_decode(json_encode($keep_obj), true);

				echo '<br><br>KEEP THIS ONE'; 
			}
			// ******************  End Print *******************************

			// ******************  UPDATE DATABASE *******************************
			if ($print == 0) {
				// Replace join date on KEPT membership record.
				$this->database->update('civicrm_membership')
					->condition('id', $keep_id)
					->fields(['join_date' => $first_join_date ])
					->execute();

				// Associate all contributions (member dues) with the membership record that we keep.
				foreach ($membership_ids as $member_id) {
					$this->database->update('civicrm_membership_payment')
					->condition('membership_id', $member_id)
					->fields(['membership_id' => $keep_id ])
					->execute();
				}

				// Delete old membership record 
				$this->database->delete('civicrm_membership')
					->condition('contact_id', $contact_id, '=')
					->condition('id', $keep_id, '!=')
					->execute();

				// If new end date, replace end date and flag
				if($days_to_end > 0) {
					$this->database->update('civicrm_membership')
						->condition('id', $keep_id)
						->fields(['end_date' => $new_enddate ])
						->execute();

					// Add a FLAG in custom table to indicate Membership end-date fix
					// If contact is not in the custom table -> INSERT, else UPDATE.
					$table = "civicrm_value_contacts_" . $customTable;
					$column = "fixed_multiple_membership_record_" . $customColumn;
							
					$exists = (bool) $this->database->select($table, 't')
						->fields('t', ['entity_id']) // or entity_id if no id column
						->condition('entity_id', $contact_id)
						->range(0, 1)
						->execute()
						->fetchField();

	  			if (empty($exists)) {
						$this->database->insert($table)
							->fields([
								'entity_id'=> $contact_id,
								$column => 1,]
					)->execute();
					} else {
						$this->database->update($table)
						->condition('entity_id', $contact_id)
						->fields([$column => 1 ])
						->execute();
					}
				} 
			}

			// ******************  Print *******************************
			if ($print == 1) {
				echo '<br><br>AFTER FIX';

				$member_obj = $this->database->query(
					'SELECT id, contact_id, join_date, end_date, status_id 
					FROM {civicrm_membership} 
					WHERE contact_id = :contact', 
					[':contact' => $contact_id, ]
				)->fetchAll();
				$memberships = json_decode(json_encode($member_obj), true);
			}
		}	

		$build['end_counts'] = $this->getCounts('END');
		$build['fixed_count'] = [
			'#theme' => 'item_list',
			'#title' => $this->t('Program Completed'),
			'#items' => [
				$this->t('#Contacts fixed: @fixed', ['@fixed' => $counter]),
				$this->t('<a href=":url">Return</a>.', [':url' => '/civicrm-issues']),
			],
		];

    return $build;
	}

  /**
	 * Get count of membership payment records.
	 */
	private function getCounts(string $when): array {
		$memberships = (int) $this->database
		  ->query('SELECT COUNT(id) FROM {civicrm_membership}')
		  ->fetchField();
		$payments = (int) $this->database
			->query('SELECT COUNT(id) FROM {civicrm_membership_payment}')
		  ->fetchField();

		return [
		  '#theme' => 'item_list',
      '#title' => $this->t('#Records at @when', ['@when' => $when]),
      '#items' => [
        $this->t('civicrm_memberships: @count', ['@count' => $memberships]),
        $this->t('civicrm_membership_payments: @count', ['@count' => $payments]),
      ],
    ];	
	}

}