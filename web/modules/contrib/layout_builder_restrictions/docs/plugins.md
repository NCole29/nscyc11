---
hide:
  - toc
---

# Adding new restrictions via plugins

Developers can add their own plugins using the `LayoutBuilderRestriction` attribute or annotation.

A separate plugin could, for example:

*   Restrict block placement based on the selected layout section or region
*   Supplement the UI for restricting blocks based on, say, machine name regular expression matching

Developers looking to implement their own restriction should be able to start from the default `EntityViewModeRestriction` plugin and modify as needed.

New plugins are expected to implement the following methods:

*   `alterBlockDefinitions(array $definitions, array $context)`: given a list of available block definitions, and a context for where the block is being placed, return an array of allowed block definitions.
*   `alterSectionDefinitions(array $definitions, array $context)`: given a list of available layouts, and a context for where the layout is being placed, return an array of allowed layouts.
*   `blockAllowedinContext()`: validate the proposed move and return `TRUE` or a translated restriction message.
*   `inlineBlocksAllowedinContext()`: return the permitted inline block plugin IDs for the selected section and region.

The block chooser, keyboard Move form, and drag-and-drop use the enabled plugins in the order set in Layout Builder Restrictions Configuration.

Plugins are responsible for storing configuration associated with the plugin. The default plugin stores its configuration as a third-party-setting on Drupal's entity view mode configuration. Plugins whose restrictions aren't specific to entity view modes, for example, would use a different storage location.

Plugins are also expected to provide their own UI for settings restrictions. The default plugin uses a form alter to modify each entity view mode's settings form. New plugins could use a similar alter, or provide their own standalone configuration form.

Helper methods for plugins are provided by `PluginHelperTrait`:

*   `getBlockDefinitions(LayoutEntityDisplayInterface $display)`: Returns a list of all registered blocks by provider, as well as a list of custom block types, where $display specifies which entity type is requesting the available blocks
*   `getLayoutDefinitions()`: Returns a list of all registered layouts

## Combine rules in a site-specific plugin

Use the `section_storage`, `delta`, and `region` values from the block chooser context to identify the target layout and its runtime region. The layout plugin ID is available from `$section_storage->getSection($delta)->getLayoutId()`. Apply the same destination rule in `blockAllowedinContext()` and, when the rule covers inline blocks, `inlineBlocksAllowedinContext()`.

For example, a tabs layout can have an `intro` region and any number of generated tabs. A custom plugin can narrow the available blocks for the entire tabs layout. The By Region submodule can then narrow the selection further in `intro`.

When a category is allowed only in selected destinations, define the category rule and its exceptions together in one plugin. Keep the category available in the display settings where those exceptions should apply. Filter the definitions passed into the plugin so the independent restrictions applied by other plugins continue to hold.
