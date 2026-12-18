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
 * Finds products for the suggestions in the shop's search index (`search_word`, `search_index`), which stores
 * words without diacritics and holds names, references, EAN and the other fields weighted in Shop Parameters >
 * Search. Every word of the query must start an indexed word of the product.
 */
class M4pSearchsuggestFinder
{
    private const MAX_WORDS = 5;
    private const MAX_MATCHES = 2000;
    private const IMAGE_TYPE = 'small_default';

    /** @var Context */
    private $context;

    /** @var int */
    private $idPackFeature;

    /** @var int */
    private $idUnitFeature;

    /** @var bool */
    private $quickAdd;

    public function __construct(Context $context, int $idPackFeature, int $idUnitFeature, bool $quickAdd = true)
    {
        $this->context = $context;
        $this->idPackFeature = $idPackFeature;
        $this->idUnitFeature = $idUnitFeature;
        $this->quickAdd = $quickAdd;
    }

    /**
     * Product rows, categories with their counts and the number of all matching products.
     *
     * @return array{total: int, categories: array, products: array}
     */
    public function search(string $query, int $categoryRows, int $productRows): array
    {
        $scores = $this->matchScores($query);
        $visible = $scores === [] ? [] : $this->visibleProducts(array_keys($scores), ['both', 'search']);
        if ($visible === []) {
            return ['total' => 0, 'categories' => [], 'products' => []];
        }

        uksort($visible, static function (int $a, int $b) use ($scores, $visible): int {
            return [$scores[$b], $visible[$a]['name']] <=> [$scores[$a], $visible[$b]['name']];
        });

        return [
            'total' => count($visible),
            'categories' => $categoryRows > 0 ? $this->categories($visible, $categoryRows) : [],
            'products' => $this->rows(array_slice($visible, 0, $productRows, true)),
        ];
    }

    /** Products from the customer's latest orders that are still on sale, newest first. */
    public function orderedProducts(int $idCustomer, int $limit): array
    {
        if ($idCustomer <= 0 || $limit <= 0) {
            return [];
        }
        $query = new DbQuery();
        $query->select('od.product_id, MAX(o.date_add) AS last_order')
            ->from('orders', 'o')
            ->innerJoin('order_detail', 'od', 'od.id_order = o.id_order')
            ->where('o.id_customer = ' . $idCustomer)
            ->where('o.id_shop = ' . (int) $this->context->shop->id)
            ->groupBy('od.product_id')
            ->orderBy('last_order DESC')
            ->limit(30);
        $ids = array_map('intval', array_column(Db::getInstance()->executeS($query) ?: [], 'product_id'));
        if ($ids === []) {
            return [];
        }

        $visible = $this->visibleProducts($ids, ['both', 'catalog', 'search']);
        $ordered = [];
        foreach ($ids as $idProduct) {
            if (isset($visible[$idProduct]) && count($ordered) < $limit) {
                $ordered[$idProduct] = $visible[$idProduct];
            }
        }

        return $this->rows($ordered);
    }

    /** Query words in the index's form: lowercase, no diacritics, punctuation like the core search. */
    public static function words(string $query, int $idLang): array
    {
        $words = [];
        foreach (Search::extractKeyWords($query, $idLang, false) as $word) {
            $word = trim(str_replace('%', '', (string) $word));
            if ($word !== '') {
                $words[] = Tools::substr($word, 0, 30);
            }
        }
        // The blacklist drops stop words such as "ma", which are also the first letters of the word being typed.
        $tokens = preg_split('/\s+/u', trim($query)) ?: [];
        $typed = trim((string) preg_replace('/[^\p{L}\p{N}-]+/u', '', Tools::replaceAccentedChars(Tools::strtolower((string) end($tokens)))), '-');
        if ($typed !== '') {
            $words[] = Tools::substr($typed, 0, 30);
        }
        $words = array_values(array_unique($words));
        $minLength = max(1, (int) Configuration::get('PS_SEARCH_MINWORDLEN'));
        $long = array_values(array_filter($words, static function (string $word) use ($minLength): bool {
            return Tools::strlen($word) >= $minLength;
        }));

        // Short words are not in the index; they count only while nothing longer has been typed.
        return array_slice($long !== [] ? $long : $words, 0, self::MAX_WORDS);
    }

    /** Summed index weights by product id; only products matched by every word. */
    private function matchScores(string $query): array
    {
        $idLang = (int) $this->context->language->id;
        $words = self::words($query, $idLang);
        if ($words === []) {
            return [];
        }

        $scores = null;
        foreach ($words as $word) {
            $alternatives = array_unique([$word, str_replace('-', '', $word)]);
            $likes = array_map(static function (string $alternative): string {
                return 'sw.word LIKE \'' . pSQL(addcslashes($alternative, '%_\\')) . '%\'';
            }, array_filter($alternatives));
            $query = new DbQuery();
            $query->select('si.id_product, MAX(si.weight) AS weight')
                ->from('search_word', 'sw')
                ->innerJoin('search_index', 'si', 'si.id_word = sw.id_word')
                ->where('sw.id_lang = ' . $idLang)
                ->where('sw.id_shop = ' . (int) $this->context->shop->id)
                ->where('(' . implode(' OR ', $likes) . ')')
                ->groupBy('si.id_product')
                ->limit(self::MAX_MATCHES);
            $found = [];
            foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
                $found[(int) $row['id_product']] = (int) $row['weight'];
            }
            if ($scores === null) {
                $scores = $found;
                continue;
            }
            $scores = array_intersect_key($scores, $found);
            foreach ($scores as $idProduct => $score) {
                $scores[$idProduct] = $score + $found[$idProduct];
            }
            if ($scores === []) {
                break;
            }
        }

        return $scores ?: [];
    }

    /** Active products of the shop with the given visibility that the customer's groups may see, by id. */
    private function visibleProducts(array $ids, array $visibility): array
    {
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;
        $query = new DbQuery();
        $query->select('p.id_product, p.reference, p.ean13, ps.id_category_default, ps.minimal_quantity, ps.available_for_order, ps.show_price, ps.unity, pl.name, pl.link_rewrite')
            ->from('product', 'p')
            ->innerJoin('product_shop', 'ps', 'ps.id_product = p.id_product AND ps.id_shop = ' . $idShop)
            ->innerJoin('product_lang', 'pl', 'pl.id_product = p.id_product AND pl.id_shop = ' . $idShop . ' AND pl.id_lang = ' . $idLang)
            ->where('p.id_product IN (' . implode(',', array_map('intval', $ids)) . ')')
            ->where('ps.active = 1')
            ->where('ps.visibility IN (\'' . implode('\',\'', array_map('pSQL', $visibility)) . '\')');
        if (Group::isFeatureActive()) {
            $groups = array_map('intval', FrontController::getCurrentCustomerGroups() ?: [(int) Configuration::get('PS_UNIDENTIFIED_GROUP')]);
            $query->where('EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'category_group` cg ON cg.id_category = cp.id_category'
                . ' WHERE cp.id_product = p.id_product AND cg.id_group IN (' . implode(',', $groups) . '))');
        }

        $products = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $products[(int) $row['id_product']] = $row;
        }

        return $products;
    }

    /** Default categories of the matches with their counts, the largest first. */
    private function categories(array $products, int $limit): array
    {
        $counts = [];
        foreach ($products as $product) {
            $idCategory = (int) $product['id_category_default'];
            $counts[$idCategory] = ($counts[$idCategory] ?? 0) + 1;
        }
        arsort($counts);

        $idLang = (int) $this->context->language->id;
        $categories = [];
        foreach ($counts as $idCategory => $count) {
            $category = new Category($idCategory, $idLang, (int) $this->context->shop->id);
            if (!Validate::isLoadedObject($category) || !$category->active || $category->is_root_category || $idCategory === (int) Configuration::get('PS_ROOT_CATEGORY')) {
                continue;
            }
            $categories[] = [
                'name' => (string) $category->name,
                'url' => $this->context->link->getCategoryLink($category),
                'count' => $count,
            ];
            if (count($categories) >= $limit) {
                break;
            }
        }

        return $categories;
    }

    /** Prices for this visitor: logged in, or the consumer view of m4p_core "Sales model". */
    public static function visitorSeesPrices(Context $context): bool
    {
        if (Module::isEnabled('m4p_core') && Module::getInstanceByName('m4p_core') && class_exists('M4pCoreShopMode')) {
            return M4pCoreShopMode::showsPrices($context);
        }

        return $context->customer->isLogged();
    }

    /** The data of a suggestion row; prices only for a logged-in customer allowed to see them. */
    private function rows(array $products): array
    {
        $idLang = (int) $this->context->language->id;
        $showPrices = self::visitorSeesPrices($this->context) && (bool) Group::getCurrent()->show_prices
            && !Configuration::get('PS_CATALOG_MODE');
        $currency = $this->context->currency;
        $locale = Tools::getContextLocale($this->context);

        $rows = [];
        foreach ($products as $idProduct => $product) {
            $features = $this->featureValues($idProduct, $idLang);
            $cover = Product::getCover($idProduct);
            $row = [
                'id' => $idProduct,
                'id_attribute' => (int) Product::getDefaultAttribute($idProduct),
                'name' => (string) $product['name'],
                'reference' => (string) $product['reference'],
                'pack' => $features[$this->idPackFeature] ?? '',
                'url' => $this->context->link->getProductLink($idProduct, $product['link_rewrite']),
                'image' => $cover ? $this->context->link->getImageLink($product['link_rewrite'], (string) $cover['id_image'], self::IMAGE_TYPE) : '',
            ];
            if ($showPrices && $product['show_price']) {
                $price = (float) Product::getPriceStatic($idProduct, Product::getTaxCalculationMethod() === PS_TAX_INC, $row['id_attribute'] ?: null);
                $unit = $features[$this->idUnitFeature] ?? '';
                $row['price'] = $locale->formatPrice(Tools::convertPrice($price, $currency), $currency->iso_code);
                $row['unit'] = $unit !== '' ? $unit : (string) $product['unity'];
                $row['min_qty'] = max(1, (int) $product['minimal_quantity']);
                $row['can_buy'] = $this->quickAdd && (bool) $product['available_for_order'] && $this->inStockOrOrderable($idProduct, $row['id_attribute']);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function inStockOrOrderable(int $idProduct, int $idAttribute): bool
    {
        if (!Configuration::get('PS_STOCK_MANAGEMENT') || StockAvailable::getQuantityAvailableByProduct($idProduct, $idAttribute) > 0) {
            return true;
        }

        return (bool) Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock($idProduct));
    }

    /** The product's feature values by feature id; the first value wins for a feature with several. */
    private function featureValues(int $idProduct, int $idLang): array
    {
        if ($this->idPackFeature <= 0 && $this->idUnitFeature <= 0) {
            return [];
        }
        $values = [];
        foreach (Product::getFrontFeaturesStatic($idLang, $idProduct) as $feature) {
            $idFeature = (int) $feature['id_feature'];
            if (!isset($values[$idFeature])) {
                $values[$idFeature] = (string) $feature['value'];
            }
        }

        return $values;
    }
}
