<?php

/**
 * m4p_searchsuggest
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/M4pSearchsuggestFinder.php';

use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

class M4p_Searchsuggest extends Module implements WidgetInterface
{
    public const MAX_QUERY_LENGTH = 64;
    private const MAX_POPULAR = 12;
    private const CONFIG_QUICK_ADD = 'M4P_SS_QUICK_ADD';
    private const PAGE_ID = 'm4p-searchsuggest';
    private const SUBMIT = 'submitM4pSearchsuggest';
    private const CORE_MODULE = 'm4p_core';

    /** Numbers: default, lowest and highest value accepted in the back office. */
    private const COUNTS = [
        'M4P_SS_MIN_LENGTH' => [2, 1, 5],
        'M4P_SS_CATEGORY_ROWS' => [3, 0, 10],
        'M4P_SS_PRODUCT_ROWS' => [5, 1, 20],
        'M4P_SS_RECENT_ROWS' => [5, 0, 10],
        'M4P_SS_ORDERED_ROWS' => [3, 0, 10],
    ];
    private const FEATURE_KEYS = ['M4P_SS_FEATURE_PACK', 'M4P_SS_FEATURE_UNIT'];
    private const FEATURE_NAMES = [
        'M4P_SS_FEATURE_PACK' => ['packaging', 'opakowanie'],
        'M4P_SS_FEATURE_UNIT' => ['unit', 'jednostka'],
    ];
    private const LANG_KEYS = ['M4P_SS_PLACEHOLDER', 'M4P_SS_POPULAR', 'M4P_SS_NONE_HINT'];

    /** @var int */
    private static $instances = 0;

    public function __construct()
    {
        $this->name = 'm4p_searchsuggest';
        $this->tab = 'front_office_features';
        $this->version = '1.1.0';
        $this->author = 'Modules4Presta';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('Search suggestions', [], 'Modules.M4psearchsuggest.Admin');
        $this->description = $this->trans('A search field with suggestions while typing: matching categories and products with photo, reference, price and quantity, popular phrases and recent searches.', [], 'Modules.M4psearchsuggest.Admin');
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        if (!parent::install() || !$this->registerHook('actionFrontControllerSetMedia')) {
            return false;
        }
        foreach (self::COUNTS as $key => [$default]) {
            Configuration::updateValue($key, $default);
        }
        Configuration::updateValue(self::CONFIG_QUICK_ADD, 1);
        foreach ($this->defaultFeatureIds() as $key => $idFeature) {
            Configuration::updateValue($key, $idFeature);
        }
        foreach ($this->defaultLangValues() as $key => $values) {
            Configuration::updateValue($key, $values);
        }

        return true;
    }

    public function uninstall(): bool
    {
        foreach (array_merge(array_keys(self::COUNTS), self::FEATURE_KEYS, self::LANG_KEYS, [self::CONFIG_QUICK_ADD]) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    private function defaultLangValues(): array
    {
        $values = array_fill_keys(self::LANG_KEYS, []);
        foreach (Language::getLanguages(false) as $language) {
            $idLang = (int) $language['id_lang'];
            $locale = $language['locale'];
            $values['M4P_SS_PLACEHOLDER'][$idLang] = $this->trans('Name, reference or EAN', [], 'Modules.M4psearchsuggest.Shop', $locale);
            $values['M4P_SS_POPULAR'][$idLang] = '';
            $values['M4P_SS_NONE_HINT'][$idLang] = $this->trans('Check the spelling or enter the reference from your invoice.', [], 'Modules.M4psearchsuggest.Shop', $locale);
        }

        return $values;
    }

    /** The shop's "Packaging" and "Unit" features, found by their English or Polish name; 0 when missing. */
    private function defaultFeatureIds(): array
    {
        $ids = array_fill_keys(self::FEATURE_KEYS, 0);
        foreach (Feature::getFeatures((int) Configuration::get('PS_LANG_DEFAULT')) as $feature) {
            $name = Tools::strtolower(trim((string) $feature['name']));
            foreach (self::FEATURE_NAMES as $key => $accepted) {
                if ($ids[$key] === 0 && in_array($name, $accepted, true)) {
                    $ids[$key] = (int) $feature['id_feature'];
                }
            }
        }

        return $ids;
    }

    /** Number setting clamped to its allowed range. */
    public function count(string $key): int
    {
        [$default, $min, $max] = self::COUNTS[$key];
        $value = Configuration::get($key);

        return $value === false ? $default : min($max, max($min, (int) $value));
    }

    /** Popular phrases of the language, one per line in the back office. */
    public function popularPhrases(int $idLang): array
    {
        $lines = preg_split('/\R/u', (string) Configuration::get('M4P_SS_POPULAR', $idLang)) ?: [];
        $phrases = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $phrases, true)) {
                $phrases[] = Tools::substr($line, 0, self::MAX_QUERY_LENGTH);
            }
        }

        return array_slice($phrases, 0, self::MAX_POPULAR);
    }

    public function newFinder(): M4pSearchsuggestFinder
    {
        return new M4pSearchsuggestFinder(
            $this->context,
            (int) Configuration::get('M4P_SS_FEATURE_PACK'),
            (int) Configuration::get('M4P_SS_FEATURE_UNIT'),
            $this->quickAdd(),
        );
    }

    // ---- Back office -------------------------------------------------------------------------

    public function getContent(): string
    {
        $alerts = [];
        if (Tools::isSubmit(self::SUBMIT)) {
            $error = $this->validate();
            if ($error === '') {
                $this->saveSettings();
                Tools::redirectAdmin($this->adminUrl(['saved' => 1]));
            }
            $alerts[] = ['type' => 'danger', 'text' => $error];
        }
        if (Tools::getValue('saved')) {
            $alerts[] = ['type' => 'success', 'text' => $this->trans('Settings saved.', [], 'Modules.M4psearchsuggest.Admin')];
        }

        $controller = $this->context->controller;
        $controller->addCSS($this->_path . 'views/css/m4p-admin.css?v=' . filemtime(__DIR__ . '/views/css/m4p-admin.css'), 'all');
        $controller->addJS($this->_path . 'views/js/m4p-admin.js?v=' . filemtime(__DIR__ . '/views/js/m4p-admin.js'));
        $this->context->smarty->assign('m4p_page', $this->adminPage($alerts));

        return $this->context->smarty->fetch(__DIR__ . '/views/templates/admin/m4p-admin/page.tpl');
    }

    private function adminUrl(array $params = []): string
    {
        return $this->context->link->getAdminLink('AdminModules', true, [], array_merge(['configure' => $this->name], $params));
    }

    /** Error text for the first number out of its range, empty when everything is fine. */
    private function validate(): string
    {
        foreach (self::COUNTS as $key => [, $min, $max]) {
            $value = trim((string) Tools::getValue($key));
            if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                return $this->trans('Enter "%field%" as a whole number from %min% to %max%.', ['%field%' => $this->countLabel($key), '%min%' => $min, '%max%' => $max], 'Modules.M4psearchsuggest.Admin');
            }
        }

        return '';
    }

    private function saveSettings(): void
    {
        foreach (array_keys(self::COUNTS) as $key) {
            Configuration::updateValue($key, (int) Tools::getValue($key));
        }
        foreach (self::FEATURE_KEYS as $key) {
            Configuration::updateValue($key, max(0, (int) Tools::getValue($key)));
        }
        Configuration::updateValue(self::CONFIG_QUICK_ADD, (int) (bool) Tools::getValue(self::CONFIG_QUICK_ADD));
        foreach (self::LANG_KEYS as $key) {
            $values = [];
            foreach (Language::getIDs(false) as $idLang) {
                $values[(int) $idLang] = trim(strip_tags((string) Tools::getValue($key . '_' . $idLang)));
            }
            Configuration::updateValue($key, $values);
        }
    }

    public function quickAdd(): bool
    {
        $value = Configuration::get(self::CONFIG_QUICK_ADD);

        return $value === false || (bool) $value;
    }

    private function countLabel(string $key): string
    {
        switch ($key) {
            case 'M4P_SS_MIN_LENGTH':
                return $this->trans('Suggestions from', [], 'Modules.M4psearchsuggest.Admin');
            case 'M4P_SS_CATEGORY_ROWS':
                return $this->trans('Categories while typing', [], 'Modules.M4psearchsuggest.Admin');
            case 'M4P_SS_PRODUCT_ROWS':
                return $this->trans('Products while typing', [], 'Modules.M4psearchsuggest.Admin');
            case 'M4P_SS_RECENT_ROWS':
                return $this->trans('Recent searches', [], 'Modules.M4psearchsuggest.Admin');
            default:
                return $this->trans('Products from recent orders', [], 'Modules.M4psearchsuggest.Admin');
        }
    }

    private function countField(string $key, string $unit, string $help): array
    {
        [, $min, $max] = self::COUNTS[$key];

        return [
            'type' => 'number', 'name' => $key, 'value' => (string) Tools::getValue($key, (string) $this->count($key)),
            'label' => $this->countLabel($key), 'unit' => $unit, 'min' => $min, 'max' => $max, 'help' => $help,
        ];
    }

    /** @return array<int, string> [id_lang => text] */
    private function langValues(string $key): array
    {
        $values = [];
        foreach (Language::getIDs(false) as $idLang) {
            $values[(int) $idLang] = (string) Tools::getValue($key . '_' . $idLang, (string) Configuration::get($key, (int) $idLang));
        }

        return $values;
    }

    private function adminPage(array $alerts): array
    {
        $languages = [];
        foreach (Language::getLanguages(false) as $language) {
            $languages[] = ['id' => (int) $language['id_lang'], 'iso' => (string) $language['iso_code'], 'name' => (string) $language['name']];
        }
        $enabled = Module::isEnabled($this->name);
        $repository = 'https://github.com/modules4presta/' . $this->name;

        return [
            'id' => self::PAGE_ID,
            'action' => $this->adminUrl(),
            'submit_name' => self::SUBMIT,
            'lang_id' => (int) $this->context->language->id,
            'languages' => $languages,
            'header' => [
                'logo' => $this->_path . 'views/img/brand/m4p-free.svg',
                'mark' => 'SS',
                'name' => $this->displayName,
                'purpose' => $this->trans('A search field with suggestions of categories and products while typing.', [], 'Modules.M4psearchsuggest.Admin'),
                'version' => $this->version,
                'enabled' => $enabled,
                'status' => $enabled ? $this->trans('Enabled', [], 'Modules.M4psearchsuggest.Admin') : $this->trans('Disabled', [], 'Modules.M4psearchsuggest.Admin'),
                'update' => $this->updateState(),
                'links' => [
                    ['label' => $this->trans('Documentation', [], 'Modules.M4psearchsuggest.Admin'), 'url' => $repository . '#readme'],
                    ['label' => $this->trans('Changes', [], 'Modules.M4psearchsuggest.Admin'), 'url' => $repository . '/blob/main/CHANGELOG.md'],
                    ['label' => $this->trans('Help', [], 'Modules.M4psearchsuggest.Admin'), 'url' => $repository . '/issues'],
                ],
            ],
            'tiles' => $this->stateTiles(),
            'alerts' => $alerts,
            'tabs' => [
                ['id' => 'field', 'label' => $this->trans('Search field', [], 'Modules.M4psearchsuggest.Admin'), 'cards' => $this->fieldCards()],
                ['id' => 'suggestions', 'label' => $this->trans('Suggestions', [], 'Modules.M4psearchsuggest.Admin'), 'cards' => $this->suggestionCards()],
                ['id' => 'product', 'label' => $this->trans('Product row', [], 'Modules.M4psearchsuggest.Admin'), 'cards' => $this->productCards()],
            ],
            'i18n' => [
                'state' => $this->trans('Module state', [], 'Modules.M4psearchsuggest.Admin'),
                'tasks' => $this->trans('Settings', [], 'Modules.M4psearchsuggest.Admin'),
                'changed' => $this->trans('Changed fields: %count%', [], 'Modules.M4psearchsuggest.Admin'),
                'saving' => $this->trans('Saving…', [], 'Modules.M4psearchsuggest.Admin'),
                'discard' => $this->trans('Discard changes', [], 'Modules.M4psearchsuggest.Admin'),
                'save' => $this->trans('Save changes', [], 'Modules.M4psearchsuggest.Admin'),
                'select_all' => $this->trans('Select all', [], 'Modules.M4psearchsuggest.Admin'),
                'selected' => $this->trans('Selected %checked% of %total%', [], 'Modules.M4psearchsuggest.Admin'),
                'field_language' => $this->trans('Field language', [], 'Modules.M4psearchsuggest.Admin'),
                'filled' => $this->trans('Filled in', [], 'Modules.M4psearchsuggest.Admin'),
                'empty' => $this->trans('Empty', [], 'Modules.M4psearchsuggest.Admin'),
                'empty_languages' => $this->trans('Empty languages: %count%', [], 'Modules.M4psearchsuggest.Admin'),
                'on' => $this->trans('Yes', [], 'Modules.M4psearchsuggest.Admin'),
                'off' => $this->trans('No', [], 'Modules.M4psearchsuggest.Admin'),
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function fieldCards(): array
    {
        return [
            [
                'title' => $this->trans('Field in the header', [], 'Modules.M4psearchsuggest.Admin'),
                'fields' => [[
                    'type' => 'ml_text', 'name' => 'M4P_SS_PLACEHOLDER', 'value' => $this->langValues('M4P_SS_PLACEHOLDER'),
                    'label' => $this->trans('Text in the empty field', [], 'Modules.M4psearchsuggest.Admin'),
                    'help' => $this->trans('Tell what can be searched for, e.g. "Name, reference or EAN".', [], 'Modules.M4psearchsuggest.Admin'),
                ]],
            ],
            [
                'title' => $this->trans('Popular phrases', [], 'Modules.M4psearchsuggest.Admin'),
                'fields' => [[
                    'type' => 'ml_textarea', 'name' => 'M4P_SS_POPULAR', 'value' => $this->langValues('M4P_SS_POPULAR'), 'rows' => 7,
                    'label' => $this->trans('Phrases', [], 'Modules.M4psearchsuggest.Admin'),
                    'help' => $this->trans('One phrase per line, at most %max%. Shown when a visitor who is not logged in clicks the empty field, and under "No results". Empty: nothing is shown there.', ['%max%' => self::MAX_POPULAR], 'Modules.M4psearchsuggest.Admin'),
                ]],
            ],
            [
                'title' => $this->trans('No results', [], 'Modules.M4psearchsuggest.Admin'),
                'fields' => [[
                    'type' => 'ml_text', 'name' => 'M4P_SS_NONE_HINT', 'value' => $this->langValues('M4P_SS_NONE_HINT'),
                    'label' => $this->trans('Hint under "No results"', [], 'Modules.M4psearchsuggest.Admin'),
                    'help' => $this->trans('E.g. "Check the spelling or enter the reference from your invoice." Empty: no hint.', [], 'Modules.M4psearchsuggest.Admin'),
                ]],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function suggestionCards(): array
    {
        $characters = $this->trans('characters', [], 'Modules.M4psearchsuggest.Admin');
        $rows = $this->trans('rows', [], 'Modules.M4psearchsuggest.Admin');

        return [
            [
                'title' => $this->trans('While typing', [], 'Modules.M4psearchsuggest.Admin'),
                'layout' => 'rows',
                'fields' => [
                    $this->countField('M4P_SS_MIN_LENGTH', $characters, $this->trans('Suggestions appear once the phrase has this many characters.', [], 'Modules.M4psearchsuggest.Admin')),
                    $this->countField('M4P_SS_CATEGORY_ROWS', $rows, $this->trans('Rows "phrase in: Category (number of products)". 0: no categories.', [], 'Modules.M4psearchsuggest.Admin')),
                    $this->countField('M4P_SS_PRODUCT_ROWS', $rows, $this->trans('The best matches; "Show all results" opens the search page with the rest.', [], 'Modules.M4psearchsuggest.Admin')),
                ],
            ],
            [
                'title' => $this->trans('Empty field of a logged-in customer', [], 'Modules.M4psearchsuggest.Admin'),
                'layout' => 'rows',
                'fields' => [
                    $this->countField('M4P_SS_RECENT_ROWS', $rows, $this->trans('Phrases the customer searched for on this device. 0: not shown.', [], 'Modules.M4psearchsuggest.Admin')),
                    $this->countField('M4P_SS_ORDERED_ROWS', $rows, $this->trans('Products from the customer\'s latest orders. 0: not shown.', [], 'Modules.M4psearchsuggest.Admin')),
                ],
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function productCards(): array
    {
        $features = [['value' => '0', 'label' => $this->trans('Do not show', [], 'Modules.M4psearchsuggest.Admin')]];
        foreach (Feature::getFeatures((int) $this->context->language->id) as $feature) {
            $features[] = ['value' => (string) $feature['id_feature'], 'label' => (string) $feature['name']];
        }

        return [
            [
                'title' => $this->trans('Details under the name', [], 'Modules.M4psearchsuggest.Admin'),
                'fields' => [
                    [
                        'type' => 'select', 'name' => 'M4P_SS_FEATURE_PACK', 'value' => (string) (int) Configuration::get('M4P_SS_FEATURE_PACK'), 'options' => $features,
                        'label' => $this->trans('Packaging from the feature', [], 'Modules.M4psearchsuggest.Admin'),
                        'help' => $this->trans('Its value is shown after the reference, e.g. "carton 12 pcs".', [], 'Modules.M4psearchsuggest.Admin'),
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_SS_FEATURE_UNIT', 'value' => (string) (int) Configuration::get('M4P_SS_FEATURE_UNIT'), 'options' => $features,
                        'label' => $this->trans('Price unit from the feature', [], 'Modules.M4psearchsuggest.Admin'),
                        'help' => $this->trans('Shown after the price, e.g. "/ kg". A product without this feature shows the unit from its price tab.', [], 'Modules.M4psearchsuggest.Admin'),
                    ],
                ],
            ],
            [
                'title' => $this->trans('Ordering from the list', [], 'Modules.M4psearchsuggest.Admin'),
                'layout' => 'rows',
                'fields' => [[
                    'type' => 'switch', 'name' => self::CONFIG_QUICK_ADD, 'value' => $this->quickAdd(),
                    'label' => $this->trans('Quantity and "Add" button', [], 'Modules.M4psearchsuggest.Admin'),
                    'help' => $this->trans('Shown next to the price of a product that can be ordered. Off: the customer opens the product page to order.', [], 'Modules.M4psearchsuggest.Admin'),
                ]],
            ],
        ];
    }

    /**
     * Update line of the header from m4p_core's update check; null hides it when m4p_core is not there.
     *
     * @return array{type: string, label: string, url: string}|null
     */
    private function updateState(): ?array
    {
        if (!Module::isEnabled(self::CORE_MODULE)) {
            return null;
        }
        Module::getInstanceByName(self::CORE_MODULE);
        if (!class_exists('M4pCoreUpdates')) {
            return null;
        }
        foreach (M4pCoreUpdates::components() as $row) {
            if ($row['theme'] || $row['name'] !== $this->name) {
                continue;
            }
            if ($row['state'] === M4pCoreUpdates::STATE_UPDATE) {
                return ['type' => 'info', 'label' => $this->trans('Version %version% available', ['%version%' => $row['available']], 'Modules.M4psearchsuggest.Admin'), 'url' => (string) $row['url']];
            }
            if ($row['state'] === M4pCoreUpdates::STATE_CURRENT) {
                return ['type' => 'success', 'label' => $this->trans('Up to date', [], 'Modules.M4psearchsuggest.Admin'), 'url' => ''];
            }
        }

        return ['type' => 'neutral', 'label' => $this->trans('Updates: not checked', [], 'Modules.M4psearchsuggest.Admin'), 'url' => ''];
    }

    /** @return array<int, array<string, mixed>> */
    private function stateTiles(): array
    {
        $idShop = (int) $this->context->shop->id;
        $active = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `active` = 1 AND `id_shop` = ' . $idShop);
        $indexed = (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `active` = 1 AND `indexed` = 1 AND `id_shop` = ' . $idShop);
        $missing = $active - $indexed;
        $popular = count($this->popularPhrases((int) $this->context->language->id));
        $info = $this->trans('Information', [], 'Modules.M4psearchsuggest.Admin');

        return [
            [
                'label' => $this->trans('Search index', [], 'Modules.M4psearchsuggest.Admin'),
                'value' => $indexed,
                'suffix' => $this->trans('of %total%', ['%total%' => $active], 'Modules.M4psearchsuggest.Admin'),
                'note' => $missing > 0 ? $this->trans('Add the missing products to the index', [], 'Modules.M4psearchsuggest.Admin') : '',
                'url' => $missing > 0 ? $this->context->link->getAdminLink('AdminSearchConf') : '',
                'state' => $missing > 0 ? 'warning' : 'ok',
                'state_label' => $missing > 0 ? $this->trans('Products outside the index are not suggested', [], 'Modules.M4psearchsuggest.Admin') : $this->trans('Fine', [], 'Modules.M4psearchsuggest.Admin'),
            ],
            [
                'label' => $this->trans('Products while typing', [], 'Modules.M4psearchsuggest.Admin'),
                'value' => $this->count('M4P_SS_PRODUCT_ROWS'),
                'note' => $this->trans('Categories: %amount%', ['%amount%' => $this->count('M4P_SS_CATEGORY_ROWS')], 'Modules.M4psearchsuggest.Admin'),
                'state' => 'ok', 'state_label' => $info,
            ],
            [
                'label' => $this->trans('Popular phrases', [], 'Modules.M4psearchsuggest.Admin'),
                'value' => $popular,
                'suffix' => $this->trans('of %total%', ['%total%' => self::MAX_POPULAR], 'Modules.M4psearchsuggest.Admin'),
                'note' => $popular ? '' : $this->trans('Visitors see nothing in the empty field', [], 'Modules.M4psearchsuggest.Admin'),
                'state' => $popular ? 'ok' : 'empty', 'state_label' => $info,
            ],
            [
                'label' => $this->trans('Ordering from the list', [], 'Modules.M4psearchsuggest.Admin'),
                'value' => $this->quickAdd() ? $this->trans('On', [], 'Modules.M4psearchsuggest.Admin') : $this->trans('Off', [], 'Modules.M4psearchsuggest.Admin'),
                'state' => $this->quickAdd() ? 'ok' : 'empty', 'state_label' => $info,
            ],
        ];
    }

    // ---- Front office ------------------------------------------------------------------------

    public function hookActionFrontControllerSetMedia(): void
    {
        $base = 'modules/' . $this->name . '/views/';
        $this->context->controller->registerStylesheet('m4p-searchsuggest', $base . 'css/front.css', [
            'media' => 'all', 'priority' => 150, 'version' => (string) filemtime(__DIR__ . '/views/css/front.css'),
        ]);
        // In the head with defer: the theme may delay bottom scripts until the first interaction.
        $this->context->controller->registerJavascript('m4p-searchsuggest', $base . 'js/front.js', [
            'position' => 'head', 'priority' => 150, 'attributes' => 'defer', 'version' => (string) filemtime(__DIR__ . '/views/js/front.js'),
        ]);
    }

    public function renderWidget($hookName, array $configuration)
    {
        $this->context->smarty->assign($this->getWidgetVariables($hookName, $configuration));

        return $this->fetch('module:' . $this->name . '/views/templates/widget/search.tpl');
    }

    public function getWidgetVariables($hookName, array $configuration)
    {
        $idLang = (int) $this->context->language->id;
        $link = $this->context->link;
        $query = $this->context->controller instanceof SearchController ? (string) Tools::getValue('s', Tools::getValue('search_query', '')) : '';

        return ['m4pSearch' => [
            'uid' => 'm4p-ss' . (++self::$instances > 1 ? '-' . self::$instances : ''),
            'action' => $link->getPageLink('search', true),
            'rewrite' => (bool) Configuration::get('PS_REWRITING_SETTINGS'),
            'query' => Tools::substr($query, 0, self::MAX_QUERY_LENGTH),
            'placeholder' => (string) Configuration::get('M4P_SS_PLACEHOLDER', $idLang),
            'endpoint' => $link->getModuleLink($this->name, 'suggest', [], true),
            'cart_url' => $link->getPageLink('cart', true),
            'login_url' => $link->getPageLink('authentication', true),
            'logged' => (bool) $this->context->customer->isLogged(),
            'prices' => M4pSearchsuggestFinder::visitorSeesPrices($this->context),
            'popular' => (string) json_encode($this->popularPhrases($idLang), JSON_UNESCAPED_UNICODE),
            'none_hint' => (string) Configuration::get('M4P_SS_NONE_HINT', $idLang),
            'recent_rows' => $this->count('M4P_SS_RECENT_ROWS'),
            'ordered_rows' => $this->count('M4P_SS_ORDERED_ROWS'),
            'min_length' => $this->count('M4P_SS_MIN_LENGTH'),
            'max_length' => self::MAX_QUERY_LENGTH,
            'theme_icons' => $this->context->smarty->templateExists('_partials/icon.tpl'),
        ]];
    }
}
