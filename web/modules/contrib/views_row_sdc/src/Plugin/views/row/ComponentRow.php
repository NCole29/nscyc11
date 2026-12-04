<?php

namespace Drupal\views_row_sdc\Plugin\views\row;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ComponentPluginManager;
use Drupal\Core\Url;
use Drupal\views\Attribute\ViewsRow;
use Drupal\views\Plugin\views\row\RowPluginBase;
use Drupal\views\Plugin\views\style\StylePluginBase;
use Drupal\views\ResultRow;
use Drupal\views_row_sdc\ComponentRowSourceInterface;
use JsonSchema\Validator;

/**
 * Views Row plugin to display each row in a Single Directory Component.
 */
#[ViewsRow(
  id: "sdc_component",
  title: new TranslatableMarkup("Single Directory Component"),
  help: new TranslatableMarkup("Display each row of the result in a Single Directory Component"),
  display_types: ["normal"]
)]
class ComponentRow extends RowPluginBase {

  /**
   * Does the row plugin support to add fields to its output.
   *
   * @var bool
   */
  protected $usesFields = TRUE;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ComponentPluginManager $componentManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions(): array {
    $options = parent::defineOptions();
    $options['component_id'] = ['default' => ''];
    $options['props'] = ['default' => []];
    $options['slots'] = ['default' => []];
    return $options;
  }

  /**
   * Creates the menu path for a standard AJAX form given the form state.
   *
   * Note: In future we should use `ViewsFormHelperTrait`, which provides this
   * function, but it's new in 11.4, which makes backwards compatibility
   * challenging. When 11.5 releases we should drop 11.3 support, implement the
   * trait, and delete this function.
   *
   * @return \Drupal\Core\Url
   *   The URL object pointing to the form URL.
   */
  protected function buildFormUrl(FormStateInterface $formState): Url {
    $ajax = !$formState->get('ajax') ? 'nojs' : 'ajax';
    $name = $formState->get('view')->id();
    $formKey = $formState->get('form_key');
    $displayId = $formState->get('display_id');

    $formKey = str_replace('-', '_', $formKey);
    $routeName = "views_ui.form_$formKey";
    $routeParameters = [
      'js' => $ajax,
      'view' => $name,
      'display_id' => $displayId,
    ];
    $url = Url::fromRoute($routeName, $routeParameters);
    if ($type = $formState->get('type')) {
      $url->setRouteParameter('type', $type);
    }
    if ($id = $formState->get('id')) {
      $url->setRouteParameter('id', $id);
    }
    return $url;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);

    // Get the previously saved component.
    $component_id = $this->options['component_id'] ?? '';

    if (!is_null($form_state->get('view'))) {
      $url = $this->buildFormUrl($form_state);
    }

    $form['component_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Component'),
      '#options' => $this->getComponentList(),
      '#default_value' => $component_id,
      '#required' => TRUE,
      '#description' => $this->t('Select the component to render for each row.'),
      '#empty_option' => $this->t('- Select component -'),
      '#ajax' => [
        'callback' => '::updateSdcProps',
        'event' => 'change',
        'wrapper' => 'sdc-wrapper',
        'url' => $url ?? NULL,
      ],
    ];

    // Check if user input, probably from AJAX.
    $input = $form_state->getUserInput();
    if (isset($input['row_options'])) {
      $component_id = $input['row_options']['component_id'];
    }

    $form['sdc_wrapper'] = [
      '#prefix' => '<div id="sdc-wrapper">',
      '#suffix' => '</div>',
    ];

    if ($component_id) {
      $definition = $this->componentManager->getDefinition($component_id);
      $props = $definition['props']['properties'] ?? [];
      $slots = $definition['slots'] ?? [];

      if (!empty($props)) {
        $form['sdc_wrapper']['props'] = [
          '#type' => 'details',
          '#title' => $this->t('Props'),
          '#open' => TRUE,
        ];

        foreach ($props as $prop_name => $info) {
          $form['sdc_wrapper']['props'][$prop_name] = $this->buildMappingElement($component_id, 'props', $prop_name, $info, $this->options['props'][$prop_name] ?? NULL);
        }
      }

      if (!empty($slots)) {
        $form['sdc_wrapper']['slots'] = [
          '#type' => 'details',
          '#title' => $this->t('Slots'),
          '#open' => TRUE,
        ];

        foreach ($slots as $slot_name => $info) {
          $form['sdc_wrapper']['slots'][$slot_name] = $this->buildMappingElement($component_id, 'slots', $slot_name, $info, $this->options['slots'][$slot_name] ?? NULL);
        }
      }
    }
  }

  /**
   * Build the form element mapping a prop or slot to a field or static value.
   *
   * @param string $component_id
   *   The component plugin ID.
   * @param string $props_or_slots
   *   Either "props" or "slots".
   * @param string $name
   *   Name of the prop or slot.
   * @param array $info
   *   Info from SDC schema.
   * @param array|null $detail
   *   The stored prop or slot config, if any.
   *
   * @return array
   *   A container holding a "source" select, plus a "value" textfield if the
   *   prop or slot accepts static text.
   */
  protected function buildMappingElement(string $component_id, string $props_or_slots, string $name, array $info, ?array $detail): array {
    $label = $info['title'] ?? $name;
    $element = [
      '#type' => 'container',
      'source' => [
        '#type' => 'select',
        '#title' => $label,
        '#description' => $info['description'] ?? '',
        '#options' => $this->getFieldOptions($info, $props_or_slots == 'slots', $component_id, $name),
        '#default_value' => $this->getDefaultValue($detail),
        '#empty_option' => $this->t('- None -'),
      ],
    ];

    if ($props_or_slots == 'slots' || $this->acceptsStaticText($info)) {
      $condition = [
        ':input[name="row_options[sdc_wrapper][' . $props_or_slots . '][' . $name . '][source]"]' => ['value' => 'text:'],
      ];
      $element['value'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Static text for @name', ['@name' => $label]),
        '#title_display' => 'invisible',
        '#default_value' => $detail['static_text'] ?? '',
        '#states' => [
          'visible' => $condition,
          'required' => $condition,
        ],
      ];
      $example = $info['examples'][0] ?? NULL;
      if (is_scalar($example)) {
        $element['value']['#placeholder'] = (string) $example;
      }
    }

    return $element;
  }

  /**
   * Get the non-null type of a prop.
   *
   * @param array $info
   *   Info from SDC schema, or stored prop config.
   *
   * @return string
   *   The prop type. For multi-type props, the first type that isn't "null".
   */
  protected function getBaseType(array $info): string {
    foreach ((array) ($info['type'] ?? []) as $type) {
      if ($type !== 'null') {
        return (string) $type;
      }
    }
    return '';
  }

  /**
   * Check whether a prop accepts NULL.
   *
   * @param array $info
   *   Info from SDC schema.
   *
   * @return bool
   *   TRUE if "null" is one of the prop's types.
   */
  protected function isNullable(array $info): bool {
    return in_array('null', (array) ($info['type'] ?? []), TRUE);
  }

  /**
   * Check whether a prop can be given free static text.
   *
   * @param array $info
   *   Info from SDC schema.
   *
   * @return bool
   *   TRUE for string, integer and number props without an enum.
   */
  protected function acceptsStaticText(array $info): bool {
    return !array_key_exists('enum', $info)
      && in_array($this->getBaseType($info), ['string', 'integer', 'number'], TRUE);
  }

  /**
   * Get a list of single directory components, filtering out unwanted ones.
   *
   * @return array
   *   Array of components with machine names as keys.
   */
  protected function getComponentList(): array {
    $components = [];
    // Build list of components, using descriptive names where available.
    foreach ($this->componentManager->getDefinitions() as $id => $definition) {
      // Only add to component selector if `noUi` not set.
      if (
        (!array_key_exists('noUi', $definition) || $definition['noUi'] != TRUE) &&
        (!array_key_exists('status', $definition) || in_array($definition['status'], [
          'stable',
          'deprecated',
          'experimental',
        ]))
      ) {
        $components[$id] = $definition['name'] ? $this->t('%name (%id)', ['%name' => $definition['name'], '%id' => $id]) : $id;
      }
    }
    // Sort preserving keys.
    uasort($components, fn($a, $b) => strnatcmp($a, $b));

    return $components;
  }

  /**
   * Return default value for stored field.
   *
   * @param array|null $detail
   *   The stored prop or slot detail.
   *
   * @return string
   *   The #default_value for the source select.
   */
  protected function getDefaultValue(?array $detail): string {
    return match ($this->getSource($detail ?? [])) {
      'field' => 'field:' . $detail['field'],
      'static' => 'static:' . $detail['static'],
      'style' => 'style:' . ($detail['style'] ?? ''),
      'text' => 'text:',
      'empty' => 'empty:',
      'null' => 'null:',
      default => '',
    };
  }

  /**
   * Get the source of a stored prop or slot mapping.
   *
   * Config saved before the "source" key existed is handled by checking which
   * of the other keys is set.
   *
   * @param array $detail
   *   The stored prop or slot detail.
   *
   * @return string
   *   One of "field", "static", "style", "text", "empty", "null", or "" if
   *   unmapped.
   */
  protected function getSource(array $detail): string {
    if (isset($detail['source'])) {
      return (string) $detail['source'];
    }
    foreach (['field' => 'field', 'static' => 'static', 'static_text' => 'text'] as $key => $source) {
      if (isset($detail[$key]) && $detail[$key] !== '') {
        return $source;
      }
    }
    return '';
  }

  /**
   * Return the AJAX form elements.
   */
  public function updateSdcProps(array &$form, FormStateInterface $form_state): array {
    return $form['sdc_wrapper'];
  }

  /**
   * {@inheritdoc}
   */
  public function validateOptionsForm(&$form, FormStateInterface $form_state) {
    parent::validateOptionsForm($form, $form_state);

    $values = $form_state->getValue(['row_options']);
    $component_id = $values['component_id'] ?? '';
    if (!$component_id) {
      return;
    }
    $definition = $this->componentManager->getDefinition($component_id);

    foreach ($definition['props']['properties'] ?? [] as $prop_name => $info) {
      [$method, , $text] = $this->getSubmittedSelection($values['sdc_wrapper']['props'][$prop_name] ?? NULL);
      $error_name = 'row_options][sdc_wrapper][props][' . $prop_name;
      $label = $info['title'] ?? $prop_name;

      switch ($method) {
        case 'text':
          if ($text === '') {
            $form_state->setErrorByName("$error_name][value", $this->t('Static text for %name is required.', ['%name' => $label]));
            break;
          }
          $type = $this->getBaseType($info);
          $value = $this->castStaticText($type, $text);
          if (is_null($value)) {
            $form_state->setErrorByName("$error_name][value", $this->t('%value is not a valid @type for %name.', [
              '%value' => $text,
              '@type' => $type,
              '%name' => $label,
            ]));
            break;
          }
          $this->validateStaticValue($form_state, "$error_name][value", $label, $info, $value);
          break;

        case 'empty':
          $this->validateStaticValue($form_state, "$error_name][source", $label, $info, '');
          break;

        case 'null':
          $this->validateStaticValue($form_state, "$error_name][source", $label, $info, NULL);
          break;
      }
    }

    foreach ($definition['slots'] ?? [] as $slot_name => $info) {
      [$method, , $text] = $this->getSubmittedSelection($values['sdc_wrapper']['slots'][$slot_name] ?? NULL);
      if ($method == 'text' && $text === '') {
        $form_state->setErrorByName(
          'row_options][sdc_wrapper][slots][' . $slot_name . '][value',
          $this->t('Static text for %name is required.', ['%name' => $info['title'] ?? $slot_name]),
        );
      }
    }
  }

  /**
   * Cast static text to the prop type.
   *
   * @param string $type
   *   The prop type.
   * @param string $text
   *   The text entered.
   *
   * @return int|float|string|null
   *   The cast value, or NULL if the text isn't valid for the type.
   */
  protected function castStaticText(string $type, string $text): int|float|string|NULL {
    return match ($type) {
      'integer' => filter_var($text, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
      'number' => is_numeric($text) ? (float) $text : NULL,
      default => $text,
    };
  }

  /**
   * Validate a static value against the prop's JSON schema.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $error_name
   *   Name of the form element to flag on error.
   * @param string $label
   *   The prop label, for the error message.
   * @param array $info
   *   Info from SDC schema.
   * @param mixed $value
   *   The value to validate.
   */
  protected function validateStaticValue(FormStateInterface $form_state, string $error_name, string $label, array $info, mixed $value): void {
    $schema = json_decode(json_encode($info));
    $validator = new Validator();
    $validator->validate($value, $schema);
    if (!$validator->isValid()) {
      $messages = array_map(fn($error) => $error['message'], $validator->getErrors());
      $form_state->setErrorByName($error_name, $this->t('Invalid static value for %name: @errors', [
        '%name' => $label,
        '@errors' => implode('; ', $messages),
      ]));
    }
  }

  /**
   * Split a submitted prop or slot element into its parts.
   *
   * @param mixed $submitted
   *   The submitted value: an array with "source" and optionally "value".
   *
   * @return array
   *   The method ("field", "static", "style", "text", "empty", "null" or ""),
   *   the value
   *   after the colon in the source, and the trimmed textfield text.
   */
  protected function getSubmittedSelection(mixed $submitted): array {
    $selection = is_array($submitted) ? (string) ($submitted['source'] ?? '') : (string) $submitted;
    $text = is_array($submitted) ? trim((string) ($submitted['value'] ?? '')) : '';
    if ($selection === '') {
      return ['', '', $text];
    }
    // Limit to two parts, as static values (e.g. enums) may contain colons.
    [$method, $value] = explode(':', $selection, 2) + [1 => ''];
    return [$method, $value, $text];
  }

  /**
   * {@inheritdoc}
   */
  public function submitOptionsForm(&$form, FormStateInterface $form_state) {
    parent::submitOptionsForm($form, $form_state);

    // Get the form data - all values will be under "row_options".
    $values = $form_state->getValue(['row_options']);

    // Rearrange props so they are stored in the format we need.
    $component_id = $values['component_id'];

    if ($component_id) {
      // Get the component definition so we can store property types.
      $definition = $this->componentManager->getDefinition($component_id);
      $props = $definition['props']['properties'] ?? [];
      $slots = $definition['slots'] ?? [];

      // First delete the sdc_wrapper, as it will fail the schema check.
      $form_state->unsetValue(['row_options', 'sdc_wrapper']);
      // Rearrange props.
      foreach ($props as $prop_name => $info) {
        $this->setStateValue($form_state, 'props', $prop_name, $info, $values['sdc_wrapper']['props'][$prop_name] ?? NULL);
      }

      // Rearrange slots.
      foreach ($slots as $slot_name => $info) {
        $this->setStateValue($form_state, 'slots', $slot_name, $info, $values['sdc_wrapper']['slots'][$slot_name] ?? NULL);
      }
    }

  }

  /**
   * Store the prop or slot config, ensuring that no selection handled.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $props_or_slots
   *   Either "props" or "slots".
   * @param string $name
   *   Name of the prop or slot.
   * @param array $info
   *   Info from SDC schema.
   * @param mixed $submitted
   *   Submitted values from the prop or slot container.
   */
  protected function setStateValue(FormStateInterface $form_state, string $props_or_slots, string $name, array $info, mixed $submitted): void {
    [$method, $value, $text] = $this->getSubmittedSelection($submitted);
    if (!in_array($method, ['field', 'static', 'style', 'text', 'empty', 'null'], TRUE)) {
      // Nothing (or something unrecognized) selected, so store as unmapped.
      $method = '';
    }

    $config = [
      'source' => $method,
      'field' => $method == 'field' ? $value : '',
    ];
    if ($props_or_slots == 'props') {
      $config['static'] = $method == 'static' ? $value : '';
    }
    $config['static_text'] = $method == 'text' ? $text : '';
    if ($method == 'style') {
      // Only stored when used, so config without the key keeps working.
      $config['style'] = $value;
    }

    if ($props_or_slots == 'props') {
      // Store the non-null type, flagging multi-type props that allow null.
      $config['type'] = $this->getBaseType($info);
      if ($this->isNullable($info)) {
        $config['nullable'] = TRUE;
      }
      if (array_key_exists('enum', $info)) {
        $config['enum'] = $info['enum'];
      }
    }

    $form_state->setValue(['row_options', $props_or_slots, $name], $config);
  }

  /**
   * Get the options for a prop or slot source select.
   *
   * @param array $prop_slot
   *   Info from SDC schema.
   * @param bool $is_slot
   *   TRUE if building options for a slot.
   * @param string $component_id
   *   The component plugin ID, passed to the style plugin.
   * @param string $name
   *   The prop or slot name, passed to the style plugin.
   *
   * @return array
   *   Options grouped into "Static values", the style plugin's sources (if
   *   any), and "Fields". Field IDs are prefixed with "field:", style sources
   *   with "style:", enum and boolean values with "static:", and the other
   *   static options are "null:", "empty:" and "text:".
   */
  protected function getFieldOptions(array $prop_slot, bool $is_slot = FALSE, string $component_id = '', string $name = ''): array {
    $static_options = [];
    if ($is_slot) {
      // Null or empty would be the same as no mapping, so text only.
      $static_options['text:'] = $this->t('Static text…');
    }
    else {
      if ($this->isNullable($prop_slot)) {
        $static_options['null:'] = $this->t('Null');
      }

      if (array_key_exists('enum', $prop_slot)) {
        // Add static entries for each enum value.
        foreach ($prop_slot['enum'] as $enum_item) {
          $static_options["static:$enum_item"] = $prop_slot['meta:enum'][$enum_item] ?? $enum_item;
        }
      }
      elseif ($this->getBaseType($prop_slot) == 'boolean') {
        $static_options['static:1'] = $this->t('True');
        $static_options['static:0'] = $this->t('False');
      }
      else {
        if ($this->getBaseType($prop_slot) == 'string') {
          $static_options['empty:'] = $this->t('Empty string');
        }
        if ($this->acceptsStaticText($prop_slot)) {
          $static_options['text:'] = $this->t('Static text…');
        }
      }
    }

    $options = [(string) $this->t('Static values') => $static_options];

    // Sources provided by the display's style plugin.
    $style = $this->getSourceStyle();
    if ($style) {
      $style_options = [];
      foreach ($style->getComponentRowSources($component_id, $name, $prop_slot) as $key => $label) {
        $style_options["style:$key"] = $label;
      }
      $options[(string) $style->pluginTitle()] = $style_options;
    }

    $field_options = [];
    foreach ($this->view->display_handler->getFieldLabels() as $id => $label) {
      $field_options["field:$id"] = $label;
    }
    $options[(string) $this->t('Fields')] = $field_options;

    // Leave out empty groups.
    return array_filter($options);
  }

  /**
   * Get the display's style plugin, if it provides component row sources.
   *
   * @return \Drupal\views\Plugin\views\style\StylePluginBase&\Drupal\views_row_sdc\ComponentRowSourceInterface|null
   *   The style plugin, or NULL if it doesn't implement the interface.
   */
  protected function getSourceStyle(): (StylePluginBase&ComponentRowSourceInterface)|null {
    // The view's style plugin isn't always initialized when building the
    // options form, so fall back to the display's.
    $style = $this->view->style_plugin ?? $this->view->display_handler?->getPlugin('style');
    return $style instanceof StylePluginBase && $style instanceof ComponentRowSourceInterface ? $style : NULL;
  }

  /**
   * Get a style source value for a row.
   *
   * @param array $detail
   *   The stored prop or slot detail.
   * @param \Drupal\views\ResultRow $row
   *   The result row being rendered.
   *
   * @return mixed
   *   The value, or NULL if there is none, or the display's style plugin no
   *   longer provides sources (e.g. the style was changed).
   */
  protected function getStyleValue(array $detail, ResultRow $row): mixed {
    $key = $detail['style'] ?? '';
    $style = $this->getSourceStyle();
    if ($key === '' || !$style) {
      return NULL;
    }
    return $style->getComponentRowSourceValue($key, $row);
  }

  /**
   * {@inheritdoc}
   */
  public function render($row): array {

    if (empty($this->options['component_id'])) {
      // No component selected, so return empty render array.
      return [];
    }

    if (!isset($this->view)) {
      // View not set, so return the component with no props or slots defined.
      return [
        '#type' => 'component',
        '#component' => $this->options['component_id'],
        '#props' => [],
        '#slots' => [],
      ];
    }

    $row_index = $this->view->row_index;

    // Props.
    $props = [];
    foreach ($this->options['props'] ?? [] as $prop_name => $prop_info) {
      switch ($this->getSource($prop_info)) {
        case 'field':
          // Get the rendered value for the mapped views field.
          $field_id = $prop_info['field'];
          $value = $this->view->style_plugin->getField($row_index, $field_id);
          $raw_value = $this->view->field[$field_id]->getValue($row);
          break;

        case 'static':
          // Enum or boolean value, so just pass to output.
          $value = $prop_info['static'];
          $raw_value = $value;
          break;

        case 'style':
          $value = $this->getStyleValue($prop_info, $row);
          if (is_null($value)) {
            // No value, so skip it to let the component's default apply.
            continue 2;
          }
          if (!is_scalar($value) && !$value instanceof MarkupInterface) {
            // Arrays (e.g. render arrays) and objects are passed as is.
            $props[$prop_name] = $value;
            continue 2;
          }
          // Scalars get the same type handling as field values.
          if (is_scalar($value)) {
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
          }
          $raw_value = is_string($value) ? $value : NULL;
          break;

        case 'text':
          // Static text is passed as a plain string, so it will be escaped.
          $value = (string) ($prop_info['static_text'] ?? '');
          $raw_value = $value;
          break;

        case 'empty':
          $props[$prop_name] = '';
          continue 2;

        case 'null':
          $props[$prop_name] = NULL;
          continue 2;

        default:
          // The prop is not mapped: skip it so the component falls back to its
          // declared default. Passing an empty string breaks class-typed props
          // (e.g. Drupal Attribute objects) and enum-constrained props under
          // SDC schema validation.
          continue 2;
      }
      // Type specific processing.
      $props[$prop_name] = match($this->getBaseType($prop_info)) {
        'boolean' => $this->booleanProp($value),
        'integer' => $this->integerProp($value),
        'number' => $this->numberProp($value),
        'string' => $this->stringProp($prop_info, $value, $raw_value),
        'object' => $this->objectProp($prop_info, $value),
        default => $value,
      };
    }

    // Slots.
    $slots = [];
    foreach ($this->options['slots'] ?? [] as $slot_name => $slot_info) {
      switch ($this->getSource($slot_info)) {
        case 'field':
          $slots[$slot_name] = ['#markup' => $this->view->style_plugin->getField($row_index, $slot_info['field'])];
          break;

        case 'style':
          $value = $this->getStyleValue($slot_info, $row);
          if (is_array($value)) {
            $slots[$slot_name] = $value;
          }
          elseif (!is_null($value)) {
            $slots[$slot_name] = ['#markup' => $value];
          }
          break;

        case 'text':
          // Static text is output as escaped plain text.
          $slots[$slot_name] = ['#plain_text' => $slot_info['static_text']];
          break;
      }
    }

    // Return the mapped component with view fields mapped to props and slots.
    return [
      '#type' => 'component',
      '#component' => $this->options['component_id'],
      '#props' => $props,
      '#slots' => $slots,
    ];
  }

  /**
   * Check if property contains identifiable boolean.
   *
   * @param string $rendered
   *   The rendered property value.
   *
   * @return bool
   *   True if identifiable true value, otherwise false.
   */
  protected function booleanProp(string $rendered):bool {
    // Get rendered value and strip out tags.
    $value = trim(strip_tags($rendered ?? ''));
    if (is_numeric($value)) {
      // If rendered value is numeric, 0 is FALSE, anything else is TRUE.
      if ((int) $value == 0) {
        return FALSE;
      }
      return TRUE;
    }
    // Check for common text boolean true values.
    if (strcasecmp($value, 'true') == 0) {
      return TRUE;
    }
    if (strcasecmp($value, 'yes') == 0) {
      return TRUE;
    }
    if (strcasecmp($value, 'on') == 0) {
      return TRUE;
    }
    // Nothing that could be identified as true found, so evaluate false.
    return FALSE;
  }

  /**
   * Check if property contains identifiable boolean.
   *
   * @param string $rendered
   *   The rendered property value.
   *
   * @return int
   *   If a number was found, return it. If not return zero.
   */
  protected function integerProp(string $rendered):int {
    // Get rendered value and strip out tags.
    $value = trim(strip_tags($rendered ?? ''));
    if (is_numeric($value)) {
      // If rendered value is numeric, 0 is FALSE, anything else is TRUE.
      return (int) $value;
    }
    // No number in string, so return zero.
    return 0;
  }

  /**
   * Convert property to a number.
   *
   * @param string $rendered
   *   The rendered property value.
   *
   * @return float
   *   If a number was found, return it. If not return zero.
   */
  protected function numberProp(string $rendered): float {
    // Get rendered value and strip out tags.
    $value = trim(strip_tags($rendered));
    if (is_numeric($value)) {
      return (float) $value;
    }
    // No number in string, so return zero.
    return 0.0;
  }

  /**
   * For string props, check type of field expected.
   *
   * @param array $prop_info
   *   An array describing the property.
   * @param \Drupal\Component\Render\MarkupInterface|string $rendered
   *   The rendered property value.
   * @param string $raw
   *   The unrendered value of the property.
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   The appropriate string value for the prop type.
   */
  protected function stringProp(array $prop_info, MarkupInterface|string $rendered, string|NULL $raw):MarkupInterface|string {
    // If prop type is enum, return the raw string value.
    if (array_key_exists('enum', $prop_info) && is_array($prop_info['enum'])) {
      // If no raw value provided, such as a custom text field, use stripped
      // version of rendered value.
      if (is_null($raw)) {
        return trim(strip_tags($rendered));
      }
      // Return raw value for enum props.
      return $raw;
    }
    // No special treatment required, so return the rendered value.
    return $rendered;
  }

  /**
   * For string props, check type of field expected.
   *
   * @param array $prop_info
   *   An array describing the property.
   * @param \Drupal\Component\Render\MarkupInterface|string $rendered
   *   The rendered property value.
   *
   * @return array
   *   The a render array.
   */
  protected function objectProp(array $prop_info, MarkupInterface|string $rendered):array {
    // If rendered field is empty, return an empty array.
    if (trim($rendered) == '') {
      return [];
    }
    // Currently we just wrap the rendered element in a render array, but in
    // future we might require additional processing.
    return ['#markup' => $rendered];
  }

}
