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
    public const MIN_QUERY_LENGTH = 2;
    public const MAX_QUERY_LENGTH = 64;
    private const MAX_POPULAR = 12;

    /** Row counts: default, lowest and highest value accepted in the back office. */
    private const COUNTS = [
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
        $this->version = '1.0.1';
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
        foreach (array_merge(array_keys(self::COUNTS), self::FEATURE_KEYS, self::LANG_KEYS) as $key) {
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

    /** Count setting clamped to its allowed range. */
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
        );
    }

    // ---- Back office -------------------------------------------------------------------------

    public function getContent(): string
    {
        $output = Tools::isSubmit('submitM4pSearchsuggest') ? $this->save() : '';

        return $output . $this->renderForm();
    }

    private function save(): string
    {
        foreach (self::COUNTS as $key => [, $min, $max]) {
            $value = trim((string) Tools::getValue($key));
            if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                return $this->displayError($this->trans('Enter the number of rows as a whole number from %min% to %max%.', ['%min%' => $min, '%max%' => $max], 'Modules.M4psearchsuggest.Admin'));
            }
        }

        foreach (self::COUNTS as $key => $range) {
            Configuration::updateValue($key, (int) Tools::getValue($key));
        }
        foreach (self::FEATURE_KEYS as $key) {
            Configuration::updateValue($key, max(0, (int) Tools::getValue($key)));
        }
        foreach (self::LANG_KEYS as $key) {
            $values = [];
            foreach (Language::getIDs(false) as $idLang) {
                $values[$idLang] = trim(strip_tags((string) Tools::getValue($key . '_' . $idLang)));
            }
            Configuration::updateValue($key, $values);
        }

        return $this->displayConfirmation($this->trans('Settings saved.', [], 'Modules.M4psearchsuggest.Admin'));
    }

    private function renderForm(): string
    {
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitM4pSearchsuggest';
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->languages = $this->context->controller->getLanguages();
        foreach (array_merge(array_keys(self::COUNTS), self::FEATURE_KEYS) as $key) {
            $helper->fields_value[$key] = Tools::getValue($key, Configuration::get($key));
        }
        foreach (self::LANG_KEYS as $key) {
            foreach (Language::getIDs(false) as $idLang) {
                $helper->fields_value[$key][$idLang] = Tools::getValue($key . '_' . $idLang, (string) Configuration::get($key, $idLang));
            }
        }

        $features = [['id' => 0, 'name' => $this->trans('Do not show', [], 'Modules.M4psearchsuggest.Admin')]];
        foreach (Feature::getFeatures((int) $this->context->language->id) as $feature) {
            $features[] = ['id' => (int) $feature['id_feature'], 'name' => $feature['name']];
        }
        $save = ['title' => $this->trans('Save', [], 'Modules.M4psearchsuggest.Admin')];
        $rows = function (string $key, string $label, string $desc): array {
            [, $min, $max] = self::COUNTS[$key];

            return [
                'type' => 'text', 'name' => $key, 'class' => 'fixed-width-sm', 'label' => $label,
                'desc' => $desc . ' ' . $this->trans('From %min% to %max%.', ['%min%' => $min, '%max%' => $max], 'Modules.M4psearchsuggest.Admin'),
            ];
        };

        return $helper->generateForm([
            ['form' => [
                'legend' => ['title' => $this->trans('Search field', [], 'Modules.M4psearchsuggest.Admin'), 'icon' => 'icon-search'],
                'input' => [
                    [
                        'type' => 'text', 'name' => 'M4P_SS_PLACEHOLDER', 'lang' => true,
                        'label' => $this->trans('Text in the empty field', [], 'Modules.M4psearchsuggest.Admin'),
                        'desc' => $this->trans('E.g. "Name, reference or EAN, e.g. mozzarella, NB-4024".', [], 'Modules.M4psearchsuggest.Admin'),
                    ],
                    [
                        'type' => 'textarea', 'name' => 'M4P_SS_POPULAR', 'lang' => true, 'rows' => 7,
                        'label' => $this->trans('Popular phrases', [], 'Modules.M4psearchsuggest.Admin'),
                        'desc' => $this->trans('One phrase per line, at most %max%. Shown to visitors who are not logged in when they click the empty field, and under "No results".', ['%max%' => self::MAX_POPULAR], 'Modules.M4psearchsuggest.Admin'),
                    ],
                    [
                        'type' => 'text', 'name' => 'M4P_SS_NONE_HINT', 'lang' => true,
                        'label' => $this->trans('Hint under "No results"', [], 'Modules.M4psearchsuggest.Admin'),
                        'desc' => $this->trans('E.g. "Check the spelling or enter the reference from your invoice, e.g. NB-4024." Leave empty to hide it.', [], 'Modules.M4psearchsuggest.Admin'),
                    ],
                ],
                'submit' => $save,
            ]],
            ['form' => [
                'legend' => ['title' => $this->trans('Suggestions', [], 'Modules.M4psearchsuggest.Admin'), 'icon' => 'icon-list'],
                'input' => [
                    $rows('M4P_SS_CATEGORY_ROWS', $this->trans('Categories while typing', [], 'Modules.M4psearchsuggest.Admin'), $this->trans('Rows "phrase in: Category (number of products)". 0 hides the column.', [], 'Modules.M4psearchsuggest.Admin')),
                    $rows('M4P_SS_PRODUCT_ROWS', $this->trans('Products while typing', [], 'Modules.M4psearchsuggest.Admin'), $this->trans('The best matches; "Show all results" opens the search page with the rest.', [], 'Modules.M4psearchsuggest.Admin')),
                    $rows('M4P_SS_RECENT_ROWS', $this->trans('Recent searches', [], 'Modules.M4psearchsuggest.Admin'), $this->trans('Phrases a logged-in customer searched for on this device. 0 hides them.', [], 'Modules.M4psearchsuggest.Admin')),
                    $rows('M4P_SS_ORDERED_ROWS', $this->trans('Products from recent orders', [], 'Modules.M4psearchsuggest.Admin'), $this->trans('Shown to a logged-in customer in the empty field. 0 hides them.', [], 'Modules.M4psearchsuggest.Admin')),
                    [
                        'type' => 'select', 'name' => 'M4P_SS_FEATURE_PACK',
                        'label' => $this->trans('Packaging from the feature', [], 'Modules.M4psearchsuggest.Admin'),
                        'desc' => $this->trans('Its value is shown after the reference, e.g. "carton 12 pcs".', [], 'Modules.M4psearchsuggest.Admin'),
                        'options' => ['query' => $features, 'id' => 'id', 'name' => 'name'],
                    ],
                    [
                        'type' => 'select', 'name' => 'M4P_SS_FEATURE_UNIT',
                        'label' => $this->trans('Price unit from the feature', [], 'Modules.M4psearchsuggest.Admin'),
                        'desc' => $this->trans('Shown after the price, e.g. "/ kg". Without a value the unit from the product\'s price tab is used.', [], 'Modules.M4psearchsuggest.Admin'),
                        'options' => ['query' => $features, 'id' => 'id', 'name' => 'name'],
                    ],
                ],
                'submit' => $save,
            ]],
        ]);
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
            'min_length' => self::MIN_QUERY_LENGTH,
            'max_length' => self::MAX_QUERY_LENGTH,
            'theme_icons' => $this->context->smarty->templateExists('_partials/icon.tpl'),
        ]];
    }
}
