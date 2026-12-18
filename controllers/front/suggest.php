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

/**
 * Suggestions as JSON: ?q=phrase for matches, an empty q for the logged-in customer's ordered products.
 * Read-only catalogue data, so there is no token; prices depend on the customer, so nothing is cached.
 */
class M4p_SearchsuggestSuggestModuleFrontController extends ModuleFrontController
{
    /** @var M4p_Searchsuggest */
    public $module;

    public function init(): void
    {
        $this->ajax = true;
        parent::init();
    }

    public function displayAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-LiteSpeed-Cache-Control: no-cache');
        header('X-Robots-Tag: noindex');

        $this->ajaxRender((string) json_encode($this->payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function payload(): array
    {
        $query = trim((string) Tools::getValue('q'));
        $query = Tools::substr($query, 0, M4p_Searchsuggest::MAX_QUERY_LENGTH);
        $finder = $this->module->newFinder();

        if (Tools::strlen($query) < $this->module->count('M4P_SS_MIN_LENGTH')) {
            return [
                'query' => '',
                'ordered' => $this->context->customer->isLogged()
                    ? $finder->orderedProducts((int) $this->context->customer->id, $this->module->count('M4P_SS_ORDERED_ROWS'))
                    : [],
            ];
        }

        $result = $finder->search($query, $this->module->count('M4P_SS_CATEGORY_ROWS'), $this->module->count('M4P_SS_PRODUCT_ROWS'));

        return ['query' => $query] + $result + [
            'all_url' => $this->context->link->getPageLink('search', true, null, ['s' => $query]),
        ];
    }
}
