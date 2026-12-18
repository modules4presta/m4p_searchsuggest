# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[semantic versioning](https://semver.org/).

## [1.1.0] - 2026-12-15

### Changed
- The configuration page has the layout of the other Modules4Presta modules: module state at the top (products in
  the search index, suggested products and categories, popular phrases, ordering from the list) and the settings in
  the tabs Search field, Suggestions and Product row, saved with the bar at the bottom of the page.

### Added
- Phrase length that opens the suggestions, 1–5 characters (default 2).
- Switch for the quantity and "Add" button next to the price; off, the customer orders on the product page.

## [1.0.1] - 2026-12-06

### Changed
- From 720 px the suggestion list stays inside the content box of the header row (the nearest container with
  side padding around the field, else the window less 16 px): it keeps its width up to that box and starts left of
  the search field as far as needed, with the same margin on the left and on the right.
- On phones (up to 719 px) the panel reaches the bottom of the visible window, also with the on-screen keyboard
  open: the rows scroll inside it and "Show all results" stays in view at its bottom. A shadow under the field and
  above the button shows only while there are more rows in that direction.

## [1.0.0] - 2026-11-19

### Added
- Prices in the suggestions follow the m4p_core "Sales model": in the consumer view visitors see gross prices without logging in.
- Search field as a widget (`{widget name='m4p_searchsuggest'}`): search icon, text in the empty field set per
  language, clear button and "Search" button; the form opens the shop's search page.
- Suggestions while typing from 2 characters: up to 3 categories "phrase in: Category (count)" and up to 5
  products with photo, reference, packaging, net price per unit, quantity and "Add" for logged-in customers or
  "Price after logging in" for visitors, and "Show all results (count)".
- Matching in the shop's search index: words without Polish diacritics, prefixes of every word, references with
  or without the hyphen and EAN; only active products visible in search for the customer's groups.
- Empty field: popular phrases for visitors; recent searches (kept on the device, clearable) and products from
  the customer's latest orders for logged-in customers.
- No results: a message, a hint set per language and the popular phrases.
- Requests wait 150 ms after the last key, a newer request cancels the older one and answers are kept for the
  page view; the endpoint sends `Cache-Control: no-store`.
- Combobox keyboard pattern: arrows move through the rows (`aria-activedescendant`), Enter opens the row,
  Escape closes the list.
- On phones the list opens full width under the field.
- Settings: text in the empty field, popular phrases and the hint per language, the number of rows of each
  kind, and the features that hold the packaging and the price unit.
- English and Polish catalogues.
- Sizes from the theme's tokens: the field `--control-h`; the clear button, "Search" button, quantity field,
  "Add" and the recent search chips `--control-h-sm`; buttons, the quantity field and chips with the small
  radius `--r-sm`.
- An add-to-cart error shows under the product as an error message with an icon; it takes the theme's `m4p-msg`
  component and falls back to its own tinted block.
