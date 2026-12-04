<?php

namespace Drupal\Tests\views_row_sdc\FunctionalJavascript;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use Drupal\views\Entity\View;

/**
 * Test settings form updates when component selected.
 */
#[Group('views_row_sdc')]
#[RunTestsInSeparateProcesses]
class RowSettingsUpdateTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'views',
    'views_ui',
    'views_row_sdc',
    'views_row_sdc_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Set up test with basic view and admin user.
   */
  protected function setUp(): void {
    parent::setUp();

    // Create content type + content if needed.
    $this->drupalCreateContentType(['type' => 'article']);

    // Create a basic view programmatically.
    View::create([
      'id' => 'test_view',
      'label' => 'Test View',
      'base_table' => 'node_field_data',
      'display' => [
        'default' => [
          'display_plugin' => 'default',
          'id' => 'default',
          'display_options' => [
            'fields' => [
              'title' => [
                'id' => 'title',
                'table' => 'node_field_data',
                'field' => 'title',
              ],
            ],
            'access' => ['type' => 'none'],
            'query' => ['type' => 'views_query'],
            'row' => [
              'type' => 'fields',
            ],
          ],
        ],
      ],
    ])->save();

    // Login admin.
    $this->drupalLogin($this->drupalCreateUser([
      'administer views',
    ]));
  }

  /**
   * Utility function to wait for element to appear.
   */
  protected function waitForAppearance($type, $selector) {
    $page = $this->getSession()->getPage();
    return $page->waitFor(10,
      function () use ($type, $selector, $page) {
        return $page->find($type, $selector);
      }
    );
  }

  /**
   * Test setting row style to SDC and selecting component shows props/slots.
   */
  public function testAjaxUpdatesPropsAndSlots(): void {
    // Open Views form.
    $this->drupalGet('/admin/structure/views/view/test_view/edit');
    $session = $this->getSession();
    $page = $session->getPage();
    // Open row style popup.
    $page->clickLink('Change the way each row in the view is styled.');
    // $session->wait(100);
    $this->waitForAppearance('xpath', "//label[normalize-space()='Single Directory Component']");
    // Switch to SDC plugin.
    $radio = $page->findField('Single Directory Component');
    $this->assertNotEmpty($radio);
    $radio->click();
    // Get the dialog button pane, and press the Apply button.
    $dialog_buttons = $page->find('css', '.ui-dialog-buttonset');
    $dialog_buttons->pressButton('Apply');

    // Wait for AJAX callback (::updateSdcProps).
    $this->waitForAppearance('css', "#sdc-wrapper");

    // Now assert props + slots exist.
    $props = $page->find('xpath', "//details[.//summary[contains(normalize-space(.), 'Props')]]");
    $this->assertEmpty($props);

    // Wait for AJAX.
    $this->waitForAppearance('xpath', "//select[@data-drupal-selector='edit-row-options-component-id']");

    // Select a component.
    $page->selectFieldOption(
      'Component',
      'views_row_sdc_test:test_card',
    );

    // Wait for SDC wrapper to display.
    $this->waitForAppearance('css', "#sdc-wrapper");

    // Now assert props + slots exist.
    $props = $this->waitForAppearance('xpath', "//details[.//summary[contains(normalize-space(.), 'Props')]]");
    $this->assertNotEmpty($props);

    // Example: check a prop field exists.
    $this->assertSession()->fieldExists('Title');
    $this->assertSession()->fieldExists('Subtitle');

    // Example: check a slot field exists.
    $this->assertSession()->fieldExists('Media');
  }

  /**
   * Test that prop and slop mappings save correctly.
   */
  public function testSavePropsAndSlotMappings(): void {
    // Open Views form.
    $this->drupalGet('/admin/structure/views/view/test_view/edit');
    $session = $this->getSession();
    $page = $session->getPage();
    // Open row style popup.
    $page->clickLink('Change the way each row in the view is styled.');
    // $session->wait(100);
    $this->waitForAppearance('xpath', "//label[normalize-space()='Single Directory Component']");
    // Switch to SDC plugin.
    $radio = $page->findField('Single Directory Component');
    $this->assertNotEmpty($radio);
    $radio->click();
    // Get the dialog button pane, and press the Apply button.
    $dialog_buttons = $page->find('css', '.ui-dialog-buttonset');
    $dialog_buttons->pressButton('Apply');

    // Wait for AJAX.
    $this->waitForAppearance('xpath', "//select[@data-drupal-selector='edit-row-options-component-id']");

    // Select a component.
    $page->selectFieldOption(
      'Component',
      'views_row_sdc_test:test_card',
    );

    // Now assert props + slots exist.
    $this->waitForAppearance('xpath', "//details[.//summary[contains(normalize-space(.), 'Props')]]");
    $page->selectFieldOption(
      'Title',
      'Content: Title',
    );
    $page->selectFieldOption(
      'Media',
      'Content: Title',
    );

    // Get the dialog button pane, and press the Apply button.
    $dialog_buttons = $page->find('css', '.ui-dialog-buttonset');
    $dialog_buttons->pressButton('Apply');

    // Save the view.
    $this->submitForm([], 'Save');

    // Check for confirmation form has saved.
    $this->waitForAppearance('css', '.messages');
    $page->hasContent('The view Card test has been saved.');

    // Load the view configuration.
    $view = View::load('test_view');

    // Make sure view row style is SDC.
    $display = $view->getDisplay('default');
    $row = $display['display_options']['row'];
    $this->assertEquals('sdc_component', $row['type']);

    // Make sure test card is selected component.
    $options = $row['options'];
    $this->assertEquals('views_row_sdc_test:test_card', $options['component_id']);

    // Confirm prop and slot mappings stored correctly.
    $this->assertEquals('title', $options['props']['title']['field']);
    $this->assertEquals('string', $options['props']['title']['type']);
    // Subtitle was left as "- None -", so is stored as unmapped.
    $this->assertSame('', $options['props']['subtitle']['source']);
    $this->assertSame('', $options['props']['subtitle']['field']);
    $this->assertSame('', $options['props']['subtitle']['static_text']);
    $this->assertEquals('title', $options['slots']['media']['field']);
  }

  /**
   * Set the view to use the static card, then open the row settings dialog.
   */
  protected function openStaticCardSettings(): void {
    $view = View::load('test_view');
    $display = $view->get('display');
    $display['default']['display_options']['row'] = [
      'type' => 'sdc_component',
      'options' => [
        'component_id' => 'views_row_sdc_test:static_card',
      ],
    ];
    $view->set('display', $display);
    $view->save();

    $this->drupalGet('/admin/structure/views/view/test_view/edit');
    $this->getSession()->getPage()->clickLink('Change settings for this style');
    $this->assertNotEmpty($this->waitForAppearance('css', '[name="row_options[sdc_wrapper][props][title][source]"]'));
  }

  /**
   * Press the Apply button in the dialog.
   */
  protected function pressDialogApply(): void {
    $this->getSession()->getPage()->find('css', '.ui-dialog-buttonset')->pressButton('Apply');
  }

  /**
   * Test mapping options are grouped into static values and fields.
   */
  public function testStaticValueOptionGroups(): void {
    $this->openStaticCardSettings();
    $assert = $this->assertSession();

    $title = '//select[@name="row_options[sdc_wrapper][props][title][source]"]';
    $assert->elementExists('xpath', $title . '/optgroup[@label="Static values"]/option[@value="empty:"]');
    $assert->elementExists('xpath', $title . '/optgroup[@label="Static values"]/option[@value="text:"]');
    $assert->elementNotExists('xpath', $title . '//option[@value="null:"]');
    $assert->elementExists('xpath', $title . '/optgroup[@label="Fields"]/option[@value="field:title"]');

    $subtitle = '//select[@name="row_options[sdc_wrapper][props][subtitle][source]"]';
    $assert->elementExists('xpath', $subtitle . '/optgroup[@label="Static values"]/option[@value="null:"]');

    $ratio = '//select[@name="row_options[sdc_wrapper][props][ratio][source]"]';
    $assert->elementExists('xpath', $ratio . '/optgroup[@label="Static values"]/option[@value="static:16:9"]');
    $assert->elementNotExists('xpath', $ratio . '//option[@value="text:"]');

    $body = '//select[@name="row_options[sdc_wrapper][slots][body][source]"]';
    $assert->elementExists('xpath', $body . '/optgroup[@label="Static values"]/option[@value="text:"]');
    $assert->elementExists('xpath', $body . '/optgroup[@label="Fields"]/option[@value="field:title"]');
  }

  /**
   * Test the static value textfield is only shown when selected.
   */
  public function testStaticValueTextfieldVisibility(): void {
    $this->openStaticCardSettings();
    $page = $this->getSession()->getPage();
    $value_selector = '[name="row_options[sdc_wrapper][props][title][value]"]';

    $value = $page->find('css', $value_selector);
    $this->assertNotEmpty($value);
    $this->assertFalse($value->isVisible(), 'Static value textfield hidden initially.');

    $page->selectFieldOption('row_options[sdc_wrapper][props][title][source]', 'text:');
    $this->assertNotEmpty($this->assertSession()->waitForElementVisible('css', $value_selector));

    $page->selectFieldOption('row_options[sdc_wrapper][props][title][source]', 'field:title');
    $this->assertTrue($page->waitFor(5, fn() => !$page->find('css', $value_selector)->isVisible()), 'Static value textfield hidden again.');

    // "Empty string" and "Null" don't need a textfield.
    $page->selectFieldOption('row_options[sdc_wrapper][props][title][source]', 'empty:');
    $this->assertTrue($page->waitFor(5, fn() => !$page->find('css', $value_selector)->isVisible()), 'Textfield hidden for empty string.');
    $subtitle_selector = '[name="row_options[sdc_wrapper][props][subtitle][value]"]';
    $page->selectFieldOption('row_options[sdc_wrapper][props][subtitle][source]', 'null:');
    $this->assertTrue($page->waitFor(5, fn() => !$page->find('css', $subtitle_selector)->isVisible()), 'Textfield hidden for null.');
  }

  /**
   * Test static values save to config and show when the form is reopened.
   */
  public function testSaveStaticValues(): void {
    $this->openStaticCardSettings();
    $page = $this->getSession()->getPage();

    $page->selectFieldOption('row_options[sdc_wrapper][props][title][source]', 'text:');
    $page->fillField('row_options[sdc_wrapper][props][title][value]', 'My static title');
    $page->selectFieldOption('row_options[sdc_wrapper][props][subtitle][source]', 'null:');
    $page->selectFieldOption('row_options[sdc_wrapper][props][tagline][source]', 'empty:');
    $page->selectFieldOption('row_options[sdc_wrapper][props][count][source]', 'text:');
    $page->fillField('row_options[sdc_wrapper][props][count][value]', '42');
    $page->selectFieldOption('row_options[sdc_wrapper][props][ratio][source]', 'static:16:9');
    $page->selectFieldOption('row_options[sdc_wrapper][slots][body][source]', 'text:');
    $page->fillField('row_options[sdc_wrapper][slots][body][value]', 'Body text');

    $this->pressDialogApply();
    $this->assertNotEmpty($this->waitForAppearance('css', '#edit-actions-submit'));
    $this->submitForm([], 'Save');
    $this->waitForAppearance('css', '.messages');

    $options = View::load('test_view')->getDisplay('default')['display_options']['row']['options'];
    $this->assertEquals([
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => 'My static title',
      'type' => 'string',
    ], $options['props']['title']);
    $this->assertEquals([
      'source' => 'null',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
      'nullable' => TRUE,
    ], $options['props']['subtitle']);
    $this->assertEquals([
      'source' => 'empty',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
    ], $options['props']['tagline']);
    $this->assertEquals([
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => '42',
      'type' => 'integer',
    ], $options['props']['count']);
    $this->assertEquals('static', $options['props']['ratio']['source']);
    $this->assertEquals('16:9', $options['props']['ratio']['static']);
    $this->assertEquals(['source' => 'text', 'field' => '', 'static_text' => 'Body text'], $options['slots']['body']);

    // Reopen the settings and check the static values are shown.
    $page->clickLink('Change settings for this style');
    $this->assertNotEmpty($this->waitForAppearance('css', '[name="row_options[sdc_wrapper][props][title][source]"]'));
    $assert = $this->assertSession();
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][title][source]', 'text:');
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][title][value]', 'My static title');
    $this->assertTrue($page->findField('row_options[sdc_wrapper][props][title][value]')->isVisible());
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][subtitle][source]', 'null:');
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][tagline][source]', 'empty:');
    $this->assertFalse($page->findField('row_options[sdc_wrapper][props][tagline][value]')->isVisible());
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][count][value]', '42');
    $assert->fieldValueEquals('row_options[sdc_wrapper][props][ratio][source]', 'static:16:9');
    $assert->fieldValueEquals('row_options[sdc_wrapper][slots][body][value]', 'Body text');
  }

  /**
   * Test an invalid static integer value shows a validation error.
   */
  public function testStaticValueValidation(): void {
    $this->openStaticCardSettings();
    $page = $this->getSession()->getPage();

    $page->selectFieldOption('row_options[sdc_wrapper][props][count][source]', 'text:');
    $page->fillField('row_options[sdc_wrapper][props][count][value]', 'abc');
    $this->pressDialogApply();

    // The dialog stays open with the textfield marked as having an error.
    $this->assertNotEmpty($this->waitForAppearance('css', '[name="row_options[sdc_wrapper][props][count][value]"].error'));
  }

  /**
   * Test "Static text" with no text entered shows a validation error.
   */
  public function testStaticTextRequired(): void {
    $this->openStaticCardSettings();
    $page = $this->getSession()->getPage();

    $page->selectFieldOption('row_options[sdc_wrapper][props][title][source]', 'text:');
    $value = $this->assertSession()->waitForElementVisible('css', '[name="row_options[sdc_wrapper][props][title][value]"]');
    $this->assertNotEmpty($value);
    // #states marks the textfield as required.
    $this->assertTrue($value->hasAttribute('required'));

    // Remove the browser's required check so the server-side check runs.
    $this->getSession()->executeScript('document.querySelector(\'[name="row_options[sdc_wrapper][props][title][value]"]\').removeAttribute("required");');
    $this->pressDialogApply();

    $this->assertNotEmpty($this->waitForAppearance('css', '[name="row_options[sdc_wrapper][props][title][value]"].error'));
  }

}
