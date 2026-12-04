<?php

declare(strict_types=1);

namespace Drupal\Tests\views_row_sdc\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests mapping values provided by the view's style plugin.
 */
#[Group('views_row_sdc')]
#[RunTestsInSeparateProcesses]
final class ComponentRowStyleSourceTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'views',
    'views_row_sdc',
    'views_row_sdc_test',
  ];

  /**
   * The test style plugin ID.
   */
  protected const STYLE = 'views_row_sdc_test_source';

  /**
   * Base props: title mapped to the name field, so the component is valid.
   */
  protected const BASE_PROPS = [
    'title' => ['source' => 'field', 'field' => 'name', 'static' => '', 'static_text' => '', 'type' => 'string'],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('view');

    View::create([
      'id' => 'test_view',
      'base_table' => 'users_field_data',
      'display' => [
        'default' => [
          'display_plugin' => 'default',
          'id' => 'default',
          'display_options' => [
            'fields' => [
              'name' => [
                'id' => 'name',
                'table' => 'users_field_data',
                'field' => 'name',
              ],
            ],
            'style' => [
              'type' => self::STYLE,
            ],
            'row' => [
              'type' => 'sdc_component',
              'options' => [
                'component_id' => 'views_row_sdc_test:static_card',
                'props' => self::BASE_PROPS,
              ],
            ],
          ],
        ],
      ],
    ])->save();

    $this->createUser([], NULL, FALSE, ['name' => 'Test User']);
  }

  /**
   * Get the view with style and row options overridden at runtime.
   */
  protected function getView(array $props = [], array $slots = [], string $style = self::STYLE, string $component = 'static_card'): ViewExecutable {
    $view = Views::getView('test_view');
    $view->setDisplay('default');
    $view->display_handler->setOption('style', [
      'type' => $style,
      'options' => $style == self::STYLE ? ['heading' => 'Calendar heading'] : [],
    ]);
    $view->display_handler->setOption('row', [
      'type' => 'sdc_component',
      'options' => [
        'component_id' => "views_row_sdc_test:$component",
        'props' => $props + self::BASE_PROPS,
        'slots' => $slots,
      ],
    ]);
    return $view;
  }

  /**
   * Render a view and return the HTML.
   */
  protected function renderView(ViewExecutable $view): string {
    $view->execute();
    $build = $view->buildRenderable();
    return (string) $this->container->get('renderer')->renderRoot($build);
  }

  /**
   * Execute a view and return the row plugin's render array for row 0.
   */
  protected function renderRowArray(ViewExecutable $view): array {
    $view->execute();
    $view->row_index = 0;
    return $view->display_handler->getPlugin('row')->render($view->result[0]);
  }

  /**
   * Build the row options form for a view.
   */
  protected function buildForm(ViewExecutable $view): array {
    $form = [];
    $view->display_handler->getPlugin('row')->buildOptionsForm($form, new FormState());
    return $form;
  }

  /**
   * Build a style mapping for a prop.
   */
  protected static function styleProp(string $key, string $type, bool $nullable = FALSE): array {
    $prop = [
      'source' => 'style',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'style' => $key,
      'type' => $type,
    ];
    if ($nullable) {
      $prop['nullable'] = TRUE;
    }
    return $prop;
  }

  /**
   * Style sources appear in their own group, filtered by the prop type.
   */
  public function testFormOptions(): void {
    $form = $this->buildForm($this->getView());
    $props = $form['sdc_wrapper']['props'];

    $options = $props['title']['source']['#options'];
    $this->assertSame(['Static values', 'Component source test', 'Fields'], array_keys($options));
    $this->assertSame(['style:heading', 'style:missing'], array_keys($options['Component source test']));
    $this->assertEquals('Heading', $options['Component source test']['style:heading']);

    // Nullable string props get the string sources too.
    $this->assertSame(['style:heading', 'style:missing'], array_keys($props['subtitle']['source']['#options']['Component source test']));
    $this->assertSame(['style:count'], array_keys($props['count']['source']['#options']['Component source test']));

    // No sources for the prop type, so no group.
    $this->assertArrayNotHasKey('Component source test', $props['price']['source']['#options']);
    $this->assertArrayNotHasKey('Component source test', $props['ratio']['source']['#options']);

    // Slots get the slot sources.
    $options = $form['sdc_wrapper']['slots']['body']['source']['#options'];
    $this->assertSame(['style:footer', 'style:footer_text'], array_keys($options['Component source test']));
  }

  /**
   * A style without the interface adds no options.
   */
  public function testFormOptionsWithoutInterface(): void {
    $form = $this->buildForm($this->getView([], [], 'default'));
    $this->assertSame(['Static values', 'Fields'], array_keys($form['sdc_wrapper']['props']['title']['source']['#options']));
  }

  /**
   * A stored style mapping sets the form default.
   */
  public function testFormDefaultValue(): void {
    $form = $this->buildForm($this->getView(
      ['count' => self::styleProp('count', 'integer')],
      ['body' => ['source' => 'style', 'field' => '', 'static_text' => '', 'style' => 'footer']],
    ));
    $this->assertEquals('style:count', $form['sdc_wrapper']['props']['count']['source']['#default_value']);
    $this->assertEquals('style:footer', $form['sdc_wrapper']['slots']['body']['source']['#default_value']);
  }

  /**
   * Submitting a style source stores the source key.
   */
  public function testSubmit(): void {
    $view = $this->getView();
    $row_plugin = $view->display_handler->getPlugin('row');
    $form = $this->buildForm($view);
    $form_state = new FormState();
    $form_state->setValues([
      'row_options' => [
        'component_id' => 'views_row_sdc_test:static_card',
        'sdc_wrapper' => [
          'props' => [
            'title' => ['source' => 'style:heading', 'value' => ''],
            'subtitle' => ['source' => 'style:missing', 'value' => ''],
          ],
          'slots' => [
            'body' => ['source' => 'style:footer', 'value' => 'Ignored'],
          ],
        ],
      ],
    ]);
    $row_plugin->validateOptionsForm($form, $form_state);
    $this->assertEmpty($form_state->getErrors());
    $row_plugin->submitOptionsForm($form, $form_state);
    $row_plugin->unpackOptions($row_plugin->options, $form_state->getValues()['row_options']);

    $this->assertEquals(self::styleProp('heading', 'string'), $row_plugin->options['props']['title']);
    $this->assertEquals(self::styleProp('missing', 'string', TRUE), $row_plugin->options['props']['subtitle']);
    $this->assertEquals([
      'source' => 'style',
      'field' => '',
      'static_text' => '',
      'style' => 'footer',
    ], $row_plugin->options['slots']['body']);
    // Other mappings don't get a style key.
    $this->assertArrayNotHasKey('style', $row_plugin->options['props']['count']);
  }

  /**
   * Style values are rendered, with type handling applied.
   */
  public function testRender(): void {
    $output = $this->renderView($this->getView([
      'title' => self::styleProp('heading', 'string'),
      'count' => self::styleProp('count', 'integer'),
    ], [
      'body' => ['source' => 'style', 'field' => '', 'static_text' => '', 'style' => 'footer'],
    ]));
    // The heading comes from the style plugin's options.
    $this->assertStringContainsString('Title: Calendar heading', $output);
    $this->assertStringContainsString('Count: 7', $output);
    // Render arrays are used as the slot as is.
    $this->assertStringContainsString('Body: <em>Style footer</em>', $output);

    $build = $this->renderRowArray($this->getView(['count' => self::styleProp('count', 'integer')]));
    $this->assertSame(7, $build['#props']['count']);
  }

  /**
   * Non-array slot values are wrapped as markup.
   */
  public function testRenderSlotString(): void {
    $build = $this->renderRowArray($this->getView([], [
      'body' => ['source' => 'style', 'field' => '', 'static_text' => '', 'style' => 'footer_text'],
    ]));
    $this->assertEquals(['#markup' => 'Style footer text'], $build['#slots']['body']);
  }

  /**
   * Boolean style values are converted for boolean props.
   */
  public function testRenderBoolean(): void {
    $build = $this->renderRowArray($this->getView(['flag' => self::styleProp('yes', 'boolean')], [], self::STYLE, 'boolean_card'));
    $this->assertTrue($build['#props']['flag']);
    $build = $this->renderRowArray($this->getView(['flag' => self::styleProp('no', 'boolean')], [], self::STYLE, 'boolean_card'));
    $this->assertFalse($build['#props']['flag']);
  }

  /**
   * A NULL value leaves the prop unset, so the component default applies.
   */
  public function testNullValueOmitted(): void {
    $build = $this->renderRowArray($this->getView(['subtitle' => self::styleProp('missing', 'string', TRUE)]));
    $this->assertArrayNotHasKey('subtitle', $build['#props']);
  }

  /**
   * Switching to a style without the interface leaves the prop unset.
   */
  public function testStyleChanged(): void {
    $view = $this->getView([
      'count' => self::styleProp('count', 'integer'),
    ], [
      'body' => ['source' => 'style', 'field' => '', 'static_text' => '', 'style' => 'footer'],
    ], 'default');
    $build = $this->renderRowArray($view);
    $this->assertArrayNotHasKey('count', $build['#props']);
    $this->assertArrayNotHasKey('body', $build['#slots']);

    $output = $this->renderView($this->getView(['count' => self::styleProp('count', 'integer')], [], 'default'));
    $this->assertMatchesRegularExpression('#Title: (<span>)?Test User#', $output);
    $this->assertStringNotContainsString('Count:', $output);
  }

  /**
   * The style key is in the config schema.
   */
  public function testSchema(): void {
    $view = View::load('test_view');
    $display = $view->get('display');
    $display['default']['display_options']['style']['options']['heading'] = 'Calendar heading';
    $display['default']['display_options']['row']['options']['props']['title'] = self::styleProp('heading', 'string');
    $display['default']['display_options']['row']['options']['slots']['body'] = [
      'source' => 'style',
      'field' => '',
      'static_text' => '',
      'style' => 'footer',
    ];
    $view->set('display', $display);
    // Strict config schema checking fails here if any key isn't defined.
    $view->save();

    $options = View::load('test_view')->getDisplay('default')['display_options']['row']['options'];
    $this->assertEquals('heading', $options['props']['title']['style']);
    $this->assertEquals('footer', $options['slots']['body']['style']);
  }

}
