# Search Suggestions for PrestaShop 8 & 9

**A search field that answers while the customer types: matching categories, products with photo, reference,
packaging and net price, and an "Add" button – so a repeat order takes a few keystrokes.**

> **Meta description (155 chars):** PrestaShop search suggestions: categories and products with price, quantity and add to cart while typing, popular and recent searches. Free, MIT.

---

## Why suggestions matter for a B2B store

Business customers search by what is on their invoice: a reference, an EAN or the first letters of a name.
A search that only answers after a full page load makes them guess the spelling and wait. Suggestions while
typing show the right product after two or three characters and let a logged-in customer add it to the cart
without leaving the page.

- **Found by reference, EAN or name** – with or without Polish diacritics and hyphens
- **Ordered straight from the list** – quantity and "Add" next to the net price
- **A start before typing** – popular phrases for visitors, recent searches and recently ordered products for customers

## What the module does

The module renders the search field as a widget and adds a JSON endpoint for the suggestions. The theme
places it with `{widget name='m4p_searchsuggest'}` where the search field belongs. The module ships its
template, a stylesheet and a script; colours and fonts come from the theme's custom properties, with
fallbacks.

### Key features

- **Two columns while typing** – categories "phrase in: Category (count)" on the left, products on the right,
  "Show all results (count)" under them opens the shop's search page
- **Prices for customers only** – a visitor sees "Price after logging in"; a logged-in customer sees the net
  price of the customer's group per unit (a product feature or the unit from the price tab)
- **Add to cart from the list** – the quantity starts at the product's minimum; the cart block refreshes
  through the standard `updateCart` event
- **Empty field** – popular phrases (visitors), recent searches kept on the device with a "Clear" button and
  up to 3 products from the latest orders (customers)
- **No results** – a message, a hint and the popular phrases
- **Fast** – one query per word on the search index, 150 ms after the last key; a newer request cancels the
  older one; answers are reused for the page view
- **Accessible** – the WAI-ARIA combobox pattern: arrows, Enter, Escape, `aria-activedescendant`
- **Phones** – below 720 px the list opens full width under the field and the "Search" button hides

### Without the script, uninstalling

The field is a plain form: without the script, or when the suggestions do not answer, Enter and "Search" open
the shop's search page as usual. Uninstalling removes the widget and deletes the module settings; the
search index of the shop is left as it is.

## Compatibility

| | |
|---|---|
| PrestaShop | 8.0 – 9.x |
| PHP | 7.4+ |
| Requirements | search indexing on (Shop Parameters → Search) |
| Multistore | Settings are saved in the shop context of the back office; the search reads the index of the current shop |
| Themes | Works with any theme; uses the theme's `_partials/icon.tpl` sprite when it exists, otherwise its own icons |

The module performs no core overrides and adds no database tables; its settings are rows in
`configuration` named `M4P_SS_*`.

## Installation

1. Upload and install the module from **Modules → Module Manager**.
2. Place `{widget name='m4p_searchsuggest'}` in the theme's header template, in place of the old search field.
3. Open **Configure**: enter the text in the empty field and the popular phrases, check the features of
   packaging and unit.

## Configuration options

The page opens with the state of the module: products in the search index (with a link to the index settings
when some are missing), the number of suggested products and categories, the popular phrases of the language and
ordering from the list.

| Tab | Fields |
|---|---|
| **Search field** | Text in the empty field, popular phrases (one per line, at most 12), hint under "No results" – per language. |
| **Suggestions** | Phrase length that opens the suggestions (1–5 characters, default 2); category rows (0–10) and product rows (1–20) while typing; recent searches (0–10) and products from recent orders (0–10) in the empty field of a logged-in customer. |
| **Product row** | Features with the packaging and the price unit; quantity and "Add" next to the price (on by default). |

## Frequently asked questions

**Why does a new product not show up?**
The suggestions read the shop's search index. With indexing on, PrestaShop indexes a product when it is
saved; after an import, rebuild the index in **Shop Parameters → Search**.

**Where are the recent searches stored?**
In the customer's browser (`localStorage`), on that device only. They are never sent to the shop.

**Does the list show prices to visitors?**
No. The endpoint returns prices only to a logged-in customer whose group may see prices.

---

**Keywords:** PrestaShop search suggestions, autocomplete, instant search, search by reference, B2B quick add to cart

## License

MIT – see [LICENSE](LICENSE). Free to use commercially, fork and modify; keep the copyright notice.

## Contributing

Bug reports and pull requests are welcome – see [CONTRIBUTING.md](CONTRIBUTING.md). For security
issues, follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

---

Built by [Nice Code](https://nice-code.com/pl/produkty/sklep-b2b-prestashop) – we build and maintain PrestaShop stores.

© Nice Code sp. z o.o. (Modules4Presta) – released under the MIT license.
