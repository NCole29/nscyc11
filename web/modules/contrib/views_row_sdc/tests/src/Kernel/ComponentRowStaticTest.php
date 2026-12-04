<?php

declare(strict_types=1);

namespace Drupal\Tests\views_row_sdc\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\views\Entity\View;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

// cspell:ignore statique

/**
 * Tests mapping static values (text, null, empty string) to props and slots.
 */
#[Group('views_row_sdc')]
#[RunTestsInSeparateProcesses]
final class ComponentRowStaticTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'language',
    'views',
    'views_row_sdc',
    'views_row_sdc_test',
  ];

  /**
   * Base props: title mapped to the name field, so the component is valid.
   */
  protected const BASE_PROPS = [
    'title' => ['source' => 'field', 'field' => 'name', 'static' => '', 'static_text' => '', 'type' => 'string'],
  ];

  /**
   * Blank submitted values for every static_card prop and slot.
   *
   * A real form submission includes every element, so tests merge their
   * values into these.
   */
  protected const BLANK_SUBMISSION = [
    'props' => [
      'title' => ['source' => '', 'value' => ''],
      'subtitle' => ['source' => '', 'value' => ''],
      'tagline' => ['source' => '', 'value' => ''],
      'code' => ['source' => '', 'value' => ''],
      'count' => ['source' => '', 'value' => ''],
      'price' => ['source' => '', 'value' => ''],
      'ratio' => ['source' => ''],
    ],
    'slots' => [
      'body' => ['source' => '', 'value' => ''],
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('view');
    $this->installConfig(['language']);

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
              'nothing' => [
                'id' => 'nothing',
                'table' => 'views',
                'field' => 'nothing',
                'alter' => [
                  'alter_text' => TRUE,
                  'text' => '3.75',
                ],
              ],
            ],
            'row' => [
              'type' => 'sdc_component',
              'options' => [
                'component_id' => 'views_row_sdc_test:static_card',
                'props' => [
                  'title' => ['field' => 'name', 'static' => '', 'type' => 'string'],
                ],
              ],
            ],
          ],
        ],
      ],
    ])->save();

    $this->createUser([], NULL, FALSE, ['name' => 'Test User']);
  }

  /**
   * Get the view with row options overridden at runtime (not saved).
   *
   * Overriding at runtime keeps render and form tests independent of the
   * config schema, which is tested separately.
   */
  protected function getView(array $props = [], array $slots = []): ViewExecutable {
    $view = Views::getView('test_view');
    $view->setDisplay('default');
    $view->display_handler->setOption('row', [
      'type' => 'sdc_component',
      'options' => [
        'component_id' => 'views_row_sdc_test:static_card',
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
   *
   * Used where the exact prop value matters, e.g. NULL vs empty string.
   */
  protected function renderRowArray(ViewExecutable $view): array {
    $view->execute();
    $view->row_index = 0;
    return $view->display_handler->getPlugin('row')->render($view->result[0]);
  }

  /**
   * Build the row options form for a view.
   */
  protected function buildForm(ViewExecutable $view, ?FormState $form_state = NULL): array {
    $form = [];
    $form_state ??= new FormState();
    $view->display_handler->getPlugin('row')->buildOptionsForm($form, $form_state);
    return $form;
  }

  /**
   * Submit the row options form with the given sdc_wrapper values.
   *
   * @return array
   *   The resulting row plugin options.
   */
  protected function submitForm(array $sdc_wrapper): array {
    $view = $this->getView();
    $row_plugin = $view->display_handler->getPlugin('row');
    $form = $this->buildForm($view);
    $form_state = new FormState();
    $form_state->setValues([
      'row_options' => [
        'component_id' => 'views_row_sdc_test:static_card',
        'sdc_wrapper' => array_replace_recursive(self::BLANK_SUBMISSION, $sdc_wrapper),
      ],
    ]);
    $row_plugin->submitOptionsForm($form, $form_state);
    $row_plugin->unpackOptions($row_plugin->options, $form_state->getValues()['row_options']);
    return $row_plugin->options;
  }

  /**
   * Static text is rendered for a plain string prop.
   */
  public function testStaticStringPropRender(): void {
    $output = $this->renderView($this->getView([
      'title' => [
        'source' => 'text',
        'field' => '',
        'static' => '',
        'static_text' => 'My static title',
        'type' => 'string',
      ],
    ]));
    $this->assertStringContainsString('Title: My static title', $output);
    $this->assertStringNotContainsString('Test User', $output);
  }

  /**
   * Static text for a string prop is escaped, not output as markup.
   */
  public function testStaticStringPropEscaped(): void {
    $output = $this->renderView($this->getView([
      'title' => [
        'source' => 'text',
        'field' => '',
        'static' => '',
        'static_text' => 'Bold <b>move</b>',
        'type' => 'string',
      ],
    ]));
    $this->assertStringContainsString('Bold &lt;b&gt;move&lt;/b&gt;', $output);
    $this->assertStringNotContainsString('<b>move</b>', $output);
  }

  /**
   * Static text is cast to an integer for an integer prop.
   */
  public function testStaticIntegerPropRender(): void {
    $output = $this->renderView($this->getView([
      'count' => ['source' => 'text', 'field' => '', 'static' => '', 'static_text' => '42', 'type' => 'integer'],
    ]));
    $this->assertStringContainsString('Count: 42', $output);
  }

  /**
   * Static text is cast to a number for a number prop.
   */
  public function testStaticNumberPropRender(): void {
    $output = $this->renderView($this->getView([
      'price' => ['source' => 'text', 'field' => '', 'static' => '', 'static_text' => '2.5', 'type' => 'number'],
    ]));
    $this->assertStringContainsString('Price: 2.5', $output);
  }

  /**
   * A field mapped to a number prop is cast to a number.
   *
   * Currently the rendered string is passed through, failing SDC validation.
   */
  public function testFieldNumberPropRender(): void {
    $output = $this->renderView($this->getView([
      'price' => ['source' => 'field', 'field' => 'nothing', 'static' => '', 'static_text' => '', 'type' => 'number'],
    ]));
    $this->assertStringContainsString('Price: 3.75', $output);
  }

  /**
   * The "Null" option passes NULL to a nullable prop.
   */
  public function testNullPropRender(): void {
    $props = [
      'subtitle' => [
        'source' => 'null',
        'field' => '',
        'static' => '',
        'static_text' => '',
        'type' => 'string',
        'nullable' => TRUE,
      ],
    ];
    $build = $this->renderRowArray($this->getView($props));
    $this->assertArrayHasKey('subtitle', $build['#props']);
    $this->assertNull($build['#props']['subtitle']);

    $output = $this->renderView($this->getView($props));
    $this->assertMatchesRegularExpression('#Title: (<span>)?Test User#', $output);
    $this->assertStringNotContainsString('Subtitle:', $output);
  }

  /**
   * The "Empty string" option passes an empty string, not NULL.
   */
  public function testEmptyStringPropRender(): void {
    $props = [
      'subtitle' => [
        'source' => 'empty',
        'field' => '',
        'static' => '',
        'static_text' => '',
        'type' => 'string',
        'nullable' => TRUE,
      ],
    ];
    $build = $this->renderRowArray($this->getView($props));
    $this->assertArrayHasKey('subtitle', $build['#props']);
    $this->assertSame('', $build['#props']['subtitle']);

    $output = $this->renderView($this->getView($props));
    $this->assertStringContainsString('Subtitle: []', $output);
  }

  /**
   * An unmapped prop is left out, so the component's default applies.
   */
  public function testUnmappedPropOmitted(): void {
    $build = $this->renderRowArray($this->getView([
      'subtitle' => [
        'source' => '',
        'field' => '',
        'static' => '',
        'static_text' => '',
        'type' => 'string',
        'nullable' => TRUE,
      ],
    ]));
    $this->assertArrayNotHasKey('subtitle', $build['#props']);
  }

  /**
   * Config saved before the "source" key existed still renders.
   */
  public function testLegacyConfigWithoutSource(): void {
    $output = $this->renderView($this->getView([
      'title' => ['field' => 'name', 'static' => '', 'type' => 'string'],
      'ratio' => ['field' => '', 'static' => '16:9', 'type' => 'string', 'enum' => ['16:9', '4:3']],
    ], [
      'body' => ['field' => 'name'],
    ]));
    $this->assertMatchesRegularExpression('#Title: (<span>)?Test User#', $output);
    $this->assertStringContainsString('Ratio: 16:9', $output);
    $this->assertMatchesRegularExpression('#Body: (<span>)?Test User#', $output);
  }

  /**
   * Static text in a slot is rendered as escaped plain text.
   */
  public function testStaticSlotRender(): void {
    $output = $this->renderView($this->getView([], [
      'body' => ['source' => 'text', 'field' => '', 'static_text' => 'Hello <em>world</em>'],
    ]));
    $this->assertStringContainsString('Body: Hello &lt;em&gt;world&lt;/em&gt;', $output);
    $this->assertStringNotContainsString('<em>world</em>', $output);
  }

  /**
   * Prop and slot form elements are containers with a source select.
   */
  public function testFormElementStructure(): void {
    $form = $this->buildForm($this->getView());
    $props = $form['sdc_wrapper']['props'];

    foreach (['title', 'subtitle', 'code', 'count', 'price'] as $name) {
      $this->assertEquals('container', $props[$name]['#type'], "$name is a container");
      $this->assertEquals('select', $props[$name]['source']['#type'], "$name has a source select");
      $this->assertEquals('textfield', $props[$name]['value']['#type'], "$name has a value textfield");
      $condition = [':input[name="row_options[sdc_wrapper][props][' . $name . '][source]"]' => ['value' => 'text:']];
      $this->assertEquals($condition, $props[$name]['value']['#states']['visible'], "$name textfield only visible for 'Static text'");
      $this->assertEquals($condition, $props[$name]['value']['#states']['required'], "$name textfield only required for 'Static text'");
    }

    // Enum props list their values, so have no static text textfield.
    $this->assertEquals('select', $props['ratio']['source']['#type']);
    $this->assertArrayNotHasKey('value', $props['ratio']);

    // Slots support static text too.
    $slot = $form['sdc_wrapper']['slots']['body'];
    $this->assertEquals('select', $slot['source']['#type']);
    $this->assertEquals('textfield', $slot['value']['#type']);
    $condition = [':input[name="row_options[sdc_wrapper][slots][body][source]"]' => ['value' => 'text:']];
    $this->assertEquals($condition, $slot['value']['#states']['visible']);
    $this->assertEquals($condition, $slot['value']['#states']['required']);
  }

  /**
   * Options are grouped, and static options depend on the prop type.
   */
  public function testFormOptionGroups(): void {
    $form = $this->buildForm($this->getView());

    $expected_static = [
      // Plain string: empty string and static text.
      'title' => ['empty:', 'text:'],
      // Nullable string: null as well.
      'subtitle' => ['null:', 'empty:', 'text:'],
      'code' => ['empty:', 'text:'],
      // Integer and number: static text only.
      'count' => ['text:'],
      'price' => ['text:'],
      // Enum: its listed values only.
      'ratio' => ['static:16:9', 'static:4:3'],
    ];
    foreach ($expected_static as $name => $expected) {
      $options = $form['sdc_wrapper']['props'][$name]['source']['#options'];
      $this->assertSame(['Static values', 'Fields'], array_keys($options), "$name options are grouped");
      $this->assertSame($expected, array_keys($options['Static values']), "$name static options");
      $this->assertArrayHasKey('field:name', $options['Fields']);
      $this->assertArrayHasKey('field:nothing', $options['Fields']);
    }

    $static = $form['sdc_wrapper']['props']['subtitle']['source']['#options']['Static values'];
    $this->assertEquals('Null', $static['null:']);
    $this->assertEquals('Empty string', $static['empty:']);
    $this->assertEquals('Static text…', $static['text:']);

    // Slots: static text only, as null or empty would be the same as none.
    $options = $form['sdc_wrapper']['slots']['body']['source']['#options'];
    $this->assertSame(['text:'], array_keys($options['Static values']));
    $this->assertArrayHasKey('field:name', $options['Fields']);
  }

  /**
   * The schema example is used as the textfield placeholder.
   */
  public function testFormPlaceholderFromExamples(): void {
    $form = $this->buildForm($this->getView());
    $this->assertEquals('An example title', $form['sdc_wrapper']['props']['title']['value']['#placeholder']);
  }

  /**
   * Stored values set the form defaults.
   */
  public function testFormDefaultValues(): void {
    $form = $this->buildForm($this->getView([
      'title' => [
        'source' => 'text',
        'field' => '',
        'static' => '',
        'static_text' => 'My static title',
        'type' => 'string',
      ],
      'subtitle' => [
        'source' => 'null',
        'field' => '',
        'static' => '',
        'static_text' => '',
        'type' => 'string',
        'nullable' => TRUE,
      ],
      'code' => ['source' => 'empty', 'field' => '', 'static' => '', 'static_text' => '', 'type' => 'string'],
      'count' => ['source' => 'field', 'field' => 'nothing', 'static' => '', 'static_text' => '', 'type' => 'integer'],
      'ratio' => [
        'source' => 'static',
        'field' => '',
        'static' => '16:9',
        'static_text' => '',
        'type' => 'string',
        'enum' => ['16:9', '4:3'],
      ],
    ], [
      'body' => ['source' => 'text', 'field' => '', 'static_text' => 'Body text'],
    ]));
    $props = $form['sdc_wrapper']['props'];

    $this->assertEquals('text:', $props['title']['source']['#default_value']);
    $this->assertEquals('My static title', $props['title']['value']['#default_value']);
    $this->assertEquals('null:', $props['subtitle']['source']['#default_value']);
    $this->assertEquals('empty:', $props['code']['source']['#default_value']);
    $this->assertEquals('field:nothing', $props['count']['source']['#default_value']);
    $this->assertEquals('static:16:9', $props['ratio']['source']['#default_value']);
    $this->assertEquals('', $props['price']['source']['#default_value']);

    $slot = $form['sdc_wrapper']['slots']['body'];
    $this->assertEquals('text:', $slot['source']['#default_value']);
    $this->assertEquals('Body text', $slot['value']['#default_value']);
  }

  /**
   * Config saved before the "source" key existed sets the form defaults.
   */
  public function testFormDefaultValuesLegacyConfig(): void {
    $form = $this->buildForm($this->getView([
      'title' => ['field' => 'name', 'static' => '', 'type' => 'string'],
      'ratio' => ['field' => '', 'static' => '4:3', 'type' => 'string', 'enum' => ['16:9', '4:3']],
      'count' => ['field' => '', 'static' => '', 'type' => 'integer'],
    ], [
      'body' => ['field' => 'name'],
    ]));
    $props = $form['sdc_wrapper']['props'];
    $this->assertEquals('field:name', $props['title']['source']['#default_value']);
    $this->assertEquals('static:4:3', $props['ratio']['source']['#default_value']);
    $this->assertEquals('', $props['count']['source']['#default_value']);
    $this->assertEquals('field:name', $form['sdc_wrapper']['slots']['body']['source']['#default_value']);
  }

  /**
   * Submitted values are stored with their source, clearing unused keys.
   */
  public function testSubmitStaticValues(): void {
    $options = $this->submitForm([
      'props' => [
        'title' => ['source' => 'text:', 'value' => 'My static title'],
        'subtitle' => ['source' => 'null:', 'value' => 'Ignored'],
        'code' => ['source' => 'field:name', 'value' => 'Ignored'],
        'count' => ['source' => 'text:', 'value' => '42'],
        'price' => ['source' => '', 'value' => ''],
        'ratio' => ['source' => 'static:16:9'],
      ],
      'slots' => [
        'body' => ['source' => 'text:', 'value' => 'Body text'],
      ],
    ]);

    $this->assertEquals([
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => 'My static title',
      'type' => 'string',
    ], $options['props']['title']);
    // Multi-type props store the non-null type, and are flagged as nullable.
    $this->assertEquals([
      'source' => 'null',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
      'nullable' => TRUE,
    ], $options['props']['subtitle']);
    // Text in the textfield is ignored unless "Static text" is selected.
    $this->assertEquals([
      'source' => 'field',
      'field' => 'name',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
    ], $options['props']['code']);
    $this->assertEquals([
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => '42',
      'type' => 'integer',
    ], $options['props']['count']);
    $this->assertEquals([
      'source' => '',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'number',
    ], $options['props']['price']);
    $this->assertEquals(['source' => 'text', 'field' => '', 'static_text' => 'Body text'], $options['slots']['body']);
  }

  /**
   * Submitting "Empty string" stores the empty source.
   */
  public function testSubmitEmptyString(): void {
    $options = $this->submitForm([
      'props' => [
        'subtitle' => ['source' => 'empty:', 'value' => ''],
      ],
    ]);
    $this->assertEquals([
      'source' => 'empty',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
      'nullable' => TRUE,
    ], $options['props']['subtitle']);
  }

  /**
   * Submitting a field for a slot clears static_text.
   */
  public function testSubmitSlotField(): void {
    $options = $this->submitForm([
      'slots' => [
        'body' => ['source' => 'field:name', 'value' => 'Ignored'],
      ],
    ]);
    $this->assertEquals(['source' => 'field', 'field' => 'name', 'static_text' => ''], $options['slots']['body']);
  }

  /**
   * Enum values containing colons are stored in full.
   */
  public function testSubmitEnumWithColon(): void {
    $options = $this->submitForm([
      'props' => [
        'ratio' => ['source' => 'static:16:9'],
      ],
    ]);
    $this->assertEquals([
      'source' => 'static',
      'field' => '',
      'static' => '16:9',
      'static_text' => '',
      'type' => 'string',
      'enum' => ['16:9', '4:3'],
    ], $options['props']['ratio']);
  }

  /**
   * Static values are validated against the prop schema.
   */
  #[DataProvider('validationProvider')]
  public function testValidation(string $element, string $name, string $source, string $value, bool $valid): void {
    $view = $this->getView();
    $row_plugin = $view->display_handler->getPlugin('row');
    $form = $this->buildForm($view);
    $form_state = new FormState();
    $form_state->setValues([
      'row_options' => [
        'component_id' => 'views_row_sdc_test:static_card',
        'sdc_wrapper' => array_replace_recursive(self::BLANK_SUBMISSION, [
          $element => [
            $name => ['source' => $source, 'value' => $value],
          ],
        ]),
      ],
    ]);

    $row_plugin->validateOptionsForm($form, $form_state);

    $errors = array_filter(
      $form_state->getErrors(),
      fn($key) => str_contains((string) $key, "[$element][$name]"),
      ARRAY_FILTER_USE_KEY,
    );
    if ($valid) {
      $this->assertEmpty($errors, "'$source' '$value' is valid for $name");
    }
    else {
      $this->assertNotEmpty($errors, "'$source' '$value' is invalid for $name");
    }
  }

  /**
   * Data provider for testValidation().
   */
  public static function validationProvider(): array {
    return [
      'integer valid' => ['props', 'count', 'text:', '42', TRUE],
      'integer negative' => ['props', 'count', 'text:', '-7', TRUE],
      'integer text' => ['props', 'count', 'text:', 'abc', FALSE],
      'integer decimal' => ['props', 'count', 'text:', '4.5', FALSE],
      'integer missing' => ['props', 'count', 'text:', '', FALSE],
      'integer not static' => ['props', 'count', 'field:name', 'abc', TRUE],
      'number valid' => ['props', 'price', 'text:', '2.5', TRUE],
      'number integer' => ['props', 'price', 'text:', '3', TRUE],
      'number text' => ['props', 'price', 'text:', 'cheap', FALSE],
      'string valid' => ['props', 'code', 'text:', 'ABC', TRUE],
      'string too long' => ['props', 'code', 'text:', 'ABCDEF', FALSE],
      'string pattern' => ['props', 'code', 'text:', 'abc', FALSE],
      'string unconstrained' => ['props', 'title', 'text:', 'Anything at all <3', TRUE],
      'string missing' => ['props', 'title', 'text:', '', FALSE],
      'empty string allowed' => ['props', 'title', 'empty:', '', TRUE],
      'empty string fails pattern' => ['props', 'code', 'empty:', '', FALSE],
      'null allowed' => ['props', 'subtitle', 'null:', '', TRUE],
      'slot valid' => ['slots', 'body', 'text:', 'Body text', TRUE],
      'slot missing' => ['slots', 'body', 'text:', '', FALSE],
    ];
  }

  /**
   * New keys are in the schema; static text is translatable, nothing else.
   */
  public function testSchema(): void {
    $view = View::load('test_view');
    $display = $view->get('display');
    $display['default']['display_options']['row']['options']['props']['title'] = [
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => 'My static title',
      'type' => 'string',
    ];
    $display['default']['display_options']['row']['options']['props']['subtitle'] = [
      'source' => 'null',
      'field' => '',
      'static' => '',
      'static_text' => '',
      'type' => 'string',
      'nullable' => TRUE,
    ];
    $display['default']['display_options']['row']['options']['slots']['body'] = [
      'source' => 'text',
      'field' => '',
      'static_text' => 'Body text',
    ];
    $view->set('display', $display);
    // Strict config schema checking fails here if any key isn't defined.
    $view->save();

    $typed_config = $this->container->get('config.typed')->get('views.view.test_view');
    $base = 'display.default.display_options.row.options';
    $this->assertTrue($typed_config->get("$base.props.title.static_text")->getDataDefinition()['translatable'] ?? FALSE);
    $this->assertTrue($typed_config->get("$base.slots.body.static_text")->getDataDefinition()['translatable'] ?? FALSE);
    $this->assertFalse($typed_config->get("$base.props.title.static")->getDataDefinition()['translatable'] ?? FALSE);
    $this->assertFalse($typed_config->get("$base.props.title.source")->getDataDefinition()['translatable'] ?? FALSE);
  }

  /**
   * Translated static text is rendered in the current language.
   */
  public function testStaticTextTranslated(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();

    $view = View::load('test_view');
    $display = $view->get('display');
    $display['default']['display_options']['row']['options']['props']['title'] = [
      'source' => 'text',
      'field' => '',
      'static' => '',
      'static_text' => 'My static title',
      'type' => 'string',
    ];
    $view->set('display', $display);
    $view->save();

    $language_manager = $this->container->get('language_manager');
    $language_manager->getLanguageConfigOverride('fr', 'views.view.test_view')
      ->set('display.default.display_options.row.options.props.title.static_text', 'Titre statique')
      ->save();
    $language_manager->setConfigOverrideLanguage($language_manager->getLanguage('fr'));

    $view = Views::getView('test_view');
    $view->setDisplay('default');
    $output = $this->renderView($view);
    $this->assertStringContainsString('Title: Titre statique', $output);
  }

}
