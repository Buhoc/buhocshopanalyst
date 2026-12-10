<?php
/**
 * Buhoc Shop Analyst · business figures of the shop.
 *
 * Every method only reads the database and returns plain arrays, used both by the MCP tools
 * (src/Mcp) and by the preview of the configuration page. Amounts are converted to the default
 * currency with the conversion rate stored in each order, and are without tax unless the key
 * says otherwise. Only valid orders count (orders.valid = 1: paid or accepted states).
 *
 * @author    Buhoc <https://www.buhoc.com>
 * @copyright Buhoc
 * @license   MIT
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class BuhocAnalystData
{
    public const MAX_DAYS = 1100;
    public const MAX_LIMIT = 100;

    private const DIMENSIONS = ['country', 'carrier', 'payment', 'category', 'manufacturer', 'customer_group', 'shop'];

    /** @var Db */
    private $db;

    /** @var int|null Shop filter for orders and carts; null = every shop */
    private $shopId;

    /** @var int Shop used to read stock, prices and names */
    private $catalogShopId;

    /** @var int */
    private $langId;

    /** @var bool */
    private $personalData;

    public function __construct(?int $shopId = null, bool $personalData = false)
    {
        $this->db = Db::getInstance(_PS_USE_SQL_SLAVE_);
        if ($shopId !== null && $shopId > 0) {
            if (!Shop::getShop($shopId)) {
                throw new InvalidArgumentException(sprintf('There is no shop with ID %d.', $shopId));
            }
            $this->shopId = $shopId;
        }
        $this->catalogShopId = $this->shopId ?: (int) Configuration::get('PS_SHOP_DEFAULT');
        $this->langId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->personalData = $personalData;
    }

    /* ------------------------------------------------------------ Overview */

    public function overview(): array
    {
        $today = date('Y-m-d');
        $periods = [
            'today' => [$today, $today],
            'last_7_days' => [date('Y-m-d', strtotime('-6 days')), $today],
            'last_30_days' => [date('Y-m-d', strtotime('-29 days')), $today],
            'this_month' => [date('Y-m-01'), $today],
            'this_year' => [date('Y-01-01'), $today],
        ];
        $sales = [];
        foreach ($periods as $key => [$from, $to]) {
            $totals = $this->orderTotals($from, $to);
            $sales[$key] = [
                'from' => $from,
                'to' => $to,
                'orders' => $totals['orders'],
                'revenue_tax_excl' => $totals['revenue_tax_excl'],
                'revenue_tax_incl' => $totals['revenue_tax_incl'],
                'average_order_tax_incl' => $totals['average_order_tax_incl'],
            ];
        }

        $shop = $this->catalogShopId;
        $catalog = $this->db->getRow('
            SELECT COUNT(*) AS products, SUM(ps.active) AS active
            FROM ' . _DB_PREFIX_ . 'product_shop ps WHERE ps.id_shop = ' . $shop);
        $stock = $this->stockRows();
        $outOfStock = 0;
        $stockValue = 0.0;
        foreach ($stock as $row) {
            if ($row['active'] && $row['quantity'] <= 0) {
                ++$outOfStock;
            }
            if ($row['quantity'] > 0) {
                $stockValue += $row['quantity'] * $row['cost'];
            }
        }
        $carts = $this->abandonedCarts(date('Y-m-d', strtotime('-6 days')), $today, 0);

        return $this->envelope([
            'sales' => $sales,
            'catalog' => [
                'products' => (int) $catalog['products'],
                'active_products' => (int) $catalog['active'],
                'active_items_out_of_stock' => $outOfStock,
                'stock_value_at_cost' => round($stockValue, 2),
            ],
            'abandoned_carts_last_7_days' => [
                'carts' => $carts['abandoned_carts'],
                'estimated_value_tax_excl' => $carts['estimated_value_tax_excl'],
            ],
            'pending_orders' => $this->pendingOrders(),
        ]);
    }

    /* --------------------------------------------------------------- Sales */

    /**
     * Totals of a period, the same figures for a period to compare and the evolution by day,
     * week or month.
     */
    public function salesSummary(string $from, string $to, string $compareTo = 'previous_period', string $groupBy = 'auto'): array
    {
        [$from, $to] = $this->period($from, $to);
        $current = $this->orderTotals($from, $to);
        $current += $this->customerSplit($from, $to);

        $result = ['period' => ['from' => $from, 'to' => $to, 'days' => $this->days($from, $to)], 'totals' => $current];

        $compare = $this->comparePeriod($from, $to, $compareTo);
        if ($compare) {
            $previous = $this->orderTotals($compare[0], $compare[1]) + $this->customerSplit($compare[0], $compare[1]);
            $result['compared_with'] = ['from' => $compare[0], 'to' => $compare[1], 'totals' => $previous];
            $result['change_percent'] = [];
            foreach (['orders', 'revenue_tax_excl', 'revenue_tax_incl', 'average_order_tax_incl', 'customers', 'new_customers'] as $key) {
                $result['change_percent'][$key] = $this->change($current[$key], $previous[$key]);
            }
        }

        $result['evolution'] = $this->evolution($from, $to, $groupBy);

        return $this->envelope($result);
    }

    /**
     * Sales of a period split by country, carrier, payment method, category, manufacturer,
     * customer group or shop.
     */
    public function salesBreakdown(string $from, string $to, string $dimension = 'country', int $limit = 20): array
    {
        [$from, $to] = $this->period($from, $to);
        if (!in_array($dimension, self::DIMENSIONS, true)) {
            throw new InvalidArgumentException('dimension must be one of: ' . implode(', ', self::DIMENSIONS) . '.');
        }
        $limit = $this->limit($limit, 20);
        $lang = $this->langId;
        $where = $this->orderWhere($from, $to);

        if (in_array($dimension, ['category', 'manufacturer'], true)) {
            // Line level: an order with products of two categories counts in both.
            if ($dimension === 'category') {
                $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = od.product_id AND ps.id_shop = ' . $this->catalogShopId . '
                    LEFT JOIN ' . _DB_PREFIX_ . 'category_lang dl ON dl.id_category = ps.id_category_default AND dl.id_lang = ' . $lang . ' AND dl.id_shop = ' . $this->catalogShopId;
                $key = 'ps.id_category_default';
                $label = 'MAX(dl.name)';
            } else {
                $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'product p ON p.id_product = od.product_id
                    LEFT JOIN ' . _DB_PREFIX_ . 'manufacturer m ON m.id_manufacturer = p.id_manufacturer';
                $key = 'p.id_manufacturer';
                $label = 'MAX(m.name)';
            }
            $rows = $this->db->executeS('
                SELECT ' . $key . ' AS id, ' . $label . ' AS name,
                    COUNT(DISTINCT o.id_order) AS orders,
                    SUM(od.product_quantity - od.product_quantity_refunded) AS units,
                    SUM(od.total_price_tax_excl / o.conversion_rate) AS revenue
                FROM ' . _DB_PREFIX_ . 'orders o
                INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
                ' . $join . '
                WHERE ' . $where . '
                GROUP BY ' . $key . '
                ORDER BY revenue DESC') ?: [];
            $amountKey = 'product_sales_tax_excl';
        } else {
            switch ($dimension) {
                case 'country':
                    $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'address a ON a.id_address = o.id_address_delivery
                        LEFT JOIN ' . _DB_PREFIX_ . 'country_lang dl ON dl.id_country = a.id_country AND dl.id_lang = ' . $lang;
                    $key = 'a.id_country';
                    $label = 'MAX(dl.name)';
                    break;
                case 'carrier':
                    $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'carrier c ON c.id_carrier = o.id_carrier';
                    $key = 'c.id_reference';
                    $label = 'MAX(c.name)';
                    break;
                case 'payment':
                    $join = '';
                    $key = 'o.module';
                    $label = 'MAX(o.payment)';
                    break;
                case 'customer_group':
                    $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'customer cu ON cu.id_customer = o.id_customer
                        LEFT JOIN ' . _DB_PREFIX_ . 'group_lang dl ON dl.id_group = cu.id_default_group AND dl.id_lang = ' . $lang;
                    $key = 'cu.id_default_group';
                    $label = 'MAX(dl.name)';
                    break;
                default:
                    $join = 'LEFT JOIN ' . _DB_PREFIX_ . 'shop s ON s.id_shop = o.id_shop';
                    $key = 'o.id_shop';
                    $label = 'MAX(s.name)';
            }
            $rows = $this->db->executeS('
                SELECT ' . $key . ' AS id, ' . $label . ' AS name, COUNT(*) AS orders,
                    SUM(o.total_paid_tax_excl / o.conversion_rate) AS revenue
                FROM ' . _DB_PREFIX_ . 'orders o
                ' . $join . '
                WHERE ' . $where . '
                GROUP BY ' . $key . '
                ORDER BY revenue DESC') ?: [];
            $amountKey = 'revenue_tax_excl';
        }

        $total = array_sum(array_map(function ($row) { return (float) $row['revenue']; }, $rows));
        $items = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $item = [
                'name' => $row['name'] !== null && $row['name'] !== '' ? $row['name'] : ($dimension === 'payment' ? (string) $row['id'] : 'Unknown'),
                'orders' => (int) $row['orders'],
            ];
            if (isset($row['units'])) {
                $item['units'] = (int) $row['units'];
            }
            $item[$amountKey] = round((float) $row['revenue'], 2);
            $item['share_percent'] = $total > 0 ? round($row['revenue'] * 100 / $total, 1) : 0;
            $items[] = $item;
        }

        return $this->envelope([
            'period' => ['from' => $from, 'to' => $to],
            'dimension' => $dimension,
            'total_' . $amountKey => round($total, 2),
            'groups' => count($rows),
            'items' => $items,
        ]);
    }

    /* ------------------------------------------------------------ Products */

    /**
     * Best selling products of a period, by revenue, units or gross margin.
     */
    public function topProducts(string $from, string $to, string $orderBy = 'revenue', int $limit = 10, bool $byCombination = false): array
    {
        [$from, $to] = $this->period($from, $to);
        if (!in_array($orderBy, ['revenue', 'units', 'margin'], true)) {
            throw new InvalidArgumentException('order_by must be revenue, units or margin.');
        }
        $limit = $this->limit($limit, 10);
        $lines = $this->productLines($from, $to, $byCombination);
        $sortKey = ['revenue' => 'revenue_tax_excl', 'units' => 'units', 'margin' => 'gross_margin'][$orderBy];
        usort($lines, function ($a, $b) use ($sortKey) {
            return $b[$sortKey] <=> $a[$sortKey];
        });
        $totalRevenue = array_sum(array_column($lines, 'revenue_tax_excl'));

        $stock = $this->stockIndex();
        $items = [];
        foreach (array_slice($lines, 0, $limit) as $line) {
            $key = $line['id_product'] . '-' . ($byCombination ? $line['id_product_attribute'] : 0);
            $line['current_stock'] = $stock[$key] ?? null;
            $line['share_of_revenue_percent'] = $totalRevenue > 0 ? round($line['revenue_tax_excl'] * 100 / $totalRevenue, 1) : 0;
            $items[] = $line;
        }

        return $this->envelope([
            'period' => ['from' => $from, 'to' => $to],
            'order_by' => $orderBy,
            'products_sold' => count($lines),
            'total_product_sales_tax_excl' => round($totalRevenue, 2),
            'items' => $items,
            'notes' => [
                'gross_margin = sales without tax - cost price. The cost is the one saved in each order line (purchase price); when it is 0, the current cost price of the product is used and cost_estimated is true.',
            ],
        ]);
    }

    /**
     * Gross margin of a period by category, the products with the lowest margin and the products
     * sold without a cost price.
     */
    public function margins(string $from, string $to, int $limit = 10): array
    {
        [$from, $to] = $this->period($from, $to);
        $limit = $this->limit($limit, 10);
        $lines = $this->productLines($from, $to, false);

        $revenue = 0.0;
        $cost = 0.0;
        $categories = [];
        $withoutCost = [];
        foreach ($lines as $line) {
            $revenue += $line['revenue_tax_excl'];
            $cost += $line['cost'];
            $id = $line['id_category_default'];
            if (!isset($categories[$id])) {
                $categories[$id] = ['category' => $line['category'], 'revenue_tax_excl' => 0.0, 'cost' => 0.0];
            }
            $categories[$id]['revenue_tax_excl'] += $line['revenue_tax_excl'];
            $categories[$id]['cost'] += $line['cost'];
            if ($line['cost_missing']) {
                $withoutCost[] = ['id_product' => $line['id_product'], 'name' => $line['name'], 'reference' => $line['reference'], 'revenue_tax_excl' => $line['revenue_tax_excl']];
            }
        }
        foreach ($categories as &$category) {
            $category['gross_margin'] = round($category['revenue_tax_excl'] - $category['cost'], 2);
            $category['margin_percent'] = $category['revenue_tax_excl'] > 0 ? round($category['gross_margin'] * 100 / $category['revenue_tax_excl'], 1) : null;
            $category['revenue_tax_excl'] = round($category['revenue_tax_excl'], 2);
            unset($category['cost']);
        }
        unset($category);
        usort($categories, function ($a, $b) {
            return $b['gross_margin'] <=> $a['gross_margin'];
        });

        $withCost = array_values(array_filter($lines, function ($line) {
            return !$line['cost_missing'] && $line['revenue_tax_excl'] > 0;
        }));
        usort($withCost, function ($a, $b) {
            return $a['margin_percent'] <=> $b['margin_percent'];
        });
        usort($withoutCost, function ($a, $b) {
            return $b['revenue_tax_excl'] <=> $a['revenue_tax_excl'];
        });

        return $this->envelope([
            'period' => ['from' => $from, 'to' => $to],
            'product_sales_tax_excl' => round($revenue, 2),
            'cost' => round($cost, 2),
            'gross_margin' => round($revenue - $cost, 2),
            'margin_percent' => $revenue > 0 ? round(($revenue - $cost) * 100 / $revenue, 1) : null,
            'by_category' => array_slice($categories, 0, $limit),
            'lowest_margin_products' => array_map(function ($line) {
                return array_intersect_key($line, array_flip(['id_product', 'name', 'reference', 'units', 'revenue_tax_excl', 'gross_margin', 'margin_percent', 'cost_estimated']));
            }, array_slice($withCost, 0, $limit)),
            'products_without_cost_price' => array_slice($withoutCost, 0, $limit),
            'products_without_cost_price_count' => count($withoutCost),
            'notes' => [
                'Margins are gross: sales without tax minus the cost price, before shipping, payment fees and discounts on the whole order.',
                'Products without any cost price count with cost 0, so they raise the margin: fill in the cost price (wholesale price) in the product page.',
            ],
        ]);
    }

    /**
     * Products with stock that have not sold in the last days, sorted by the money tied up in them.
     */
    public function slowProducts(int $days = 90, int $limit = 20): array
    {
        $days = max(7, min(self::MAX_DAYS, $days));
        $limit = $this->limit($limit, 20);
        $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

        $sold = [];
        foreach ($this->db->executeS('
            SELECT od.product_id, MAX(o.date_add) AS last_sale
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
            WHERE o.valid = 1' . $this->shopFilter('o') . '
            GROUP BY od.product_id') ?: [] as $row) {
            $sold[(int) $row['product_id']] = $row['last_sale'];
        }

        $products = [];
        foreach ($this->stockRows() as $row) {
            if (!$row['active']) {
                continue;
            }
            $id = $row['id_product'];
            if (!isset($products[$id])) {
                $products[$id] = ['id_product' => $id, 'name' => $row['name'], 'reference' => $row['product_reference'], 'stock' => 0, 'stock_value_at_cost' => 0.0, 'date_add' => $row['date_add']];
            }
            if ($row['quantity'] > 0) {
                $products[$id]['stock'] += $row['quantity'];
                $products[$id]['stock_value_at_cost'] += $row['quantity'] * $row['cost'];
            }
        }

        $items = [];
        $tiedUp = 0.0;
        foreach ($products as $id => $product) {
            $lastSale = $sold[$id] ?? null;
            if ($product['stock'] <= 0 || substr($product['date_add'], 0, 10) > $since || ($lastSale !== null && substr($lastSale, 0, 10) >= $since)) {
                continue;
            }
            $product['last_sale'] = $lastSale ? substr($lastSale, 0, 10) : null;
            $product['stock_value_at_cost'] = round($product['stock_value_at_cost'], 2);
            unset($product['date_add']);
            $tiedUp += $product['stock_value_at_cost'];
            $items[] = $product;
        }
        usort($items, function ($a, $b) {
            return [$b['stock_value_at_cost'], $b['stock']] <=> [$a['stock_value_at_cost'], $a['stock']];
        });

        return $this->envelope([
            'without_sales_since' => $since,
            'days' => $days,
            'products' => count($items),
            'stock_value_at_cost' => round($tiedUp, 2),
            'items' => array_slice($items, 0, $limit),
            'notes' => ['Only active products with stock, created before the period. last_sale null means it has never sold.'],
        ]);
    }

    /**
     * Products and combinations that will run out of stock soon at the current sales pace,
     * with the quantity to order to cover the coming days.
     */
    public function stockForecast(int $historyDays = 30, int $horizonDays = 30, int $limit = 20): array
    {
        $historyDays = max(7, min(365, $historyDays));
        $horizonDays = max(1, min(365, $horizonDays));
        $limit = $this->limit($limit, 20);
        $since = date('Y-m-d', strtotime('-' . ($historyDays - 1) . ' days'));

        $sales = [];
        foreach ($this->db->executeS('
            SELECT od.product_id, od.product_attribute_id, SUM(od.product_quantity - od.product_quantity_refunded) AS units
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
            WHERE o.valid = 1 AND o.date_add >= \'' . pSQL($since) . ' 00:00:00\'' . $this->shopFilter('o') . '
            GROUP BY od.product_id, od.product_attribute_id') ?: [] as $row) {
            $sales[(int) $row['product_id'] . '-' . (int) $row['product_attribute_id']] = (int) $row['units'];
        }

        $items = [];
        $outOfStockSelling = 0;
        foreach ($this->stockRows() as $row) {
            $key = $row['id_product'] . '-' . $row['id_product_attribute'];
            $units = $sales[$key] ?? 0;
            if (!$row['active'] || $units <= 0) {
                continue;
            }
            $perDay = $units / $historyDays;
            $daysLeft = $row['quantity'] > 0 ? $row['quantity'] / $perDay : 0;
            if ($daysLeft > $horizonDays) {
                continue;
            }
            if ($row['quantity'] <= 0) {
                ++$outOfStockSelling;
            }
            $items[] = [
                'id_product' => $row['id_product'],
                'id_product_attribute' => $row['id_product_attribute'],
                'name' => $row['name'] . ($row['combination'] ? ' (' . $row['combination'] . ')' : ''),
                'reference' => $row['reference'],
                'stock' => $row['quantity'],
                'units_sold' => $units,
                'units_per_day' => round($perDay, 2),
                'days_of_stock_left' => round($daysLeft, 1),
                'runs_out_on' => $row['quantity'] > 0 ? date('Y-m-d', (int) strtotime('+' . (int) floor($daysLeft) . ' days')) : 'already out of stock',
                'suggested_order_quantity' => max(0, (int) ceil($perDay * $horizonDays) - max(0, $row['quantity'])),
                'cost_of_suggested_order' => round(max(0, (int) ceil($perDay * $horizonDays) - max(0, $row['quantity'])) * $row['cost'], 2),
            ];
        }
        usort($items, function ($a, $b) {
            return [$a['days_of_stock_left'], -$a['units_per_day']] <=> [$b['days_of_stock_left'], -$b['units_per_day']];
        });

        return $this->envelope([
            'sales_history' => ['from' => $since, 'to' => date('Y-m-d'), 'days' => $historyDays],
            'horizon_days' => $horizonDays,
            'items_at_risk' => count($items),
            'already_out_of_stock_and_selling' => $outOfStockSelling,
            'total_cost_of_suggested_orders' => round(array_sum(array_column($items, 'cost_of_suggested_order')), 2),
            'items' => array_slice($items, 0, $limit),
            'notes' => ['The pace is the average of the history period; seasonal products, launches and promotions can change it. suggested_order_quantity covers horizon_days of sales and does not include the supplier lead time.'],
        ]);
    }

    /* ----------------------------------------------------------- Customers */

    /**
     * Carts with products that did not become an order.
     */
    public function abandonedCarts(string $from, string $to, int $limit = 10): array
    {
        [$from, $to] = $this->period($from, $to);
        $shop = $this->shopId ? ' AND c.id_shop = ' . (int) $this->shopId : '';
        // A cart untouched for an hour is considered abandoned.
        $until = min($to . ' 23:59:59', date('Y-m-d H:i:s', time() - 3600));
        $base = _DB_PREFIX_ . 'cart c
            INNER JOIN ' . _DB_PREFIX_ . 'cart_product cp ON cp.id_cart = c.id_cart
            LEFT JOIN ' . _DB_PREFIX_ . 'orders o ON o.id_cart = c.id_cart
            LEFT JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = cp.id_product AND ps.id_shop = c.id_shop
            LEFT JOIN ' . _DB_PREFIX_ . 'product_attribute_shop pas ON pas.id_product_attribute = cp.id_product_attribute AND pas.id_shop = c.id_shop
            WHERE o.id_order IS NULL
            AND c.date_upd BETWEEN \'' . pSQL($from) . ' 00:00:00\' AND \'' . pSQL($until) . '\'' . $shop;

        $totals = $this->db->getRow('
            SELECT COUNT(DISTINCT c.id_cart) AS carts,
                COUNT(DISTINCT IF(c.id_customer > 0, c.id_cart, NULL)) AS with_customer,
                SUM(cp.quantity) AS units,
                SUM(cp.quantity * (IFNULL(ps.price, 0) + IFNULL(pas.price, 0))) AS value
            FROM ' . $base);
        $ordered = (int) $this->db->getValue('
            SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'orders o WHERE ' . $this->orderWhere($from, $to, false));
        $carts = (int) $totals['carts'];

        $result = [
            'period' => ['from' => $from, 'to' => $to],
            'abandoned_carts' => $carts,
            'carts_of_logged_in_customers' => (int) $totals['with_customer'],
            'units' => (int) $totals['units'],
            'estimated_value_tax_excl' => round((float) $totals['value'], 2),
            'orders_in_period' => $ordered,
            'abandonment_rate_percent' => $carts + $ordered > 0 ? round($carts * 100 / ($carts + $ordered), 1) : null,
        ];

        if ($limit > 0) {
            $limit = $this->limit($limit, 10);
            $rows = $this->db->executeS('
                SELECT cp.id_product, COUNT(DISTINCT c.id_cart) AS carts, SUM(cp.quantity) AS units,
                    SUM(cp.quantity * (IFNULL(ps.price, 0) + IFNULL(pas.price, 0))) AS value
                FROM ' . $base . '
                GROUP BY cp.id_product
                ORDER BY carts DESC, value DESC
                LIMIT ' . $limit);
            $result['most_abandoned_products'] = [];
            foreach ($rows ?: [] as $row) {
                $result['most_abandoned_products'][] = [
                    'id_product' => (int) $row['id_product'],
                    'name' => $this->productName((int) $row['id_product']),
                    'carts' => (int) $row['carts'],
                    'units' => (int) $row['units'],
                    'estimated_value_tax_excl' => round((float) $row['value'], 2),
                ];
            }
            $result['notes'] = ['A cart is abandoned when it has products, no order and no change for at least one hour. The value uses the base price of each product, without discounts or specific prices.'];
        }

        return $limit > 0 ? $this->envelope($result) : $result;
    }

    /**
     * New and returning customers, repeat rate and the good customers who stopped buying.
     */
    public function customerInsights(string $from, string $to, int $inactiveDays = 120, int $limit = 10): array
    {
        [$from, $to] = $this->period($from, $to);
        $inactiveDays = max(30, min(self::MAX_DAYS, $inactiveDays));
        $limit = $this->limit($limit, 10);
        $shop = $this->shopFilter('o');

        $split = $this->customerSplit($from, $to);
        $buyers = $this->db->executeS('
            SELECT o.id_customer, COUNT(*) AS orders, SUM(o.total_paid_tax_excl / o.conversion_rate) AS spent
            FROM ' . _DB_PREFIX_ . 'orders o
            WHERE ' . $this->orderWhere($from, $to) . '
            GROUP BY o.id_customer') ?: [];
        $repeatInPeriod = count(array_filter($buyers, function ($row) { return $row['orders'] > 1; }));

        $lifetime = $this->db->getRow('
            SELECT COUNT(*) AS customers, SUM(t.orders > 1) AS repeat_customers, AVG(t.orders) AS orders_per_customer, AVG(t.spent) AS value
            FROM (
                SELECT o.id_customer, COUNT(*) AS orders, SUM(o.total_paid_tax_excl / o.conversion_rate) AS spent
                FROM ' . _DB_PREFIX_ . 'orders o WHERE o.valid = 1' . $shop . '
                GROUP BY o.id_customer
            ) t');

        $cutoff = date('Y-m-d', strtotime('-' . $inactiveDays . ' days'));
        $inactive = $this->db->executeS('
            SELECT o.id_customer, COUNT(*) AS orders, SUM(o.total_paid_tax_excl / o.conversion_rate) AS spent, MAX(o.date_add) AS last_order
            FROM ' . _DB_PREFIX_ . 'orders o
            WHERE o.valid = 1' . $shop . '
            GROUP BY o.id_customer
            HAVING orders >= 2 AND last_order < \'' . pSQL($cutoff) . ' 00:00:00\'
            ORDER BY spent DESC') ?: [];

        $items = [];
        foreach (array_slice($inactive, 0, $limit) as $row) {
            $item = [
                'id_customer' => (int) $row['id_customer'],
                'orders' => (int) $row['orders'],
                'total_spent_tax_excl' => round((float) $row['spent'], 2),
                'last_order' => substr($row['last_order'], 0, 10),
            ];
            if ($this->personalData) {
                $customer = $this->db->getRow('SELECT firstname, lastname, email FROM ' . _DB_PREFIX_ . 'customer WHERE id_customer = ' . (int) $row['id_customer']);
                if ($customer) {
                    $item['name'] = trim($customer['firstname'] . ' ' . $customer['lastname']);
                    $item['email'] = $customer['email'];
                }
            }
            $items[] = $item;
        }

        return $this->envelope([
            'period' => ['from' => $from, 'to' => $to],
            'customers_who_ordered' => $split['customers'],
            'new_customers' => $split['new_customers'],
            'returning_customers' => $split['returning_customers'],
            'customers_with_more_than_one_order_in_period' => $repeatInPeriod,
            'all_time' => [
                'customers_with_orders' => (int) $lifetime['customers'],
                'repeat_customers' => (int) $lifetime['repeat_customers'],
                'repeat_rate_percent' => $lifetime['customers'] > 0 ? round($lifetime['repeat_customers'] * 100 / $lifetime['customers'], 1) : null,
                'orders_per_customer' => round((float) $lifetime['orders_per_customer'], 2),
                'average_customer_value_tax_excl' => round((float) $lifetime['value'], 2),
            ],
            'inactive_repeat_customers' => [
                'definition' => sprintf('At least 2 orders and none since %s (%d days).', $cutoff, $inactiveDays),
                'count' => count($inactive),
                'value_tax_excl' => round(array_sum(array_column($inactive, 'spent')), 2),
                'top' => $items,
            ],
            'notes' => [$this->personalData
                ? 'Names and emails are included because the merchant allowed it in the module settings.'
                : 'Customers are identified only by ID: the merchant has not allowed names and emails in the module settings. The ID opens the customer in the back office.'],
        ]);
    }

    /* ------------------------------------------------------------- Helpers */

    /**
     * Normalises a period. Empty values give the last 30 days.
     *
     * @return string[] [from, to] as Y-m-d
     */
    public function period(string $from, string $to): array
    {
        $to = trim($to) === '' ? date('Y-m-d') : $this->date($to, 'date_to');
        $from = trim($from) === '' ? date('Y-m-d', strtotime($to . ' -29 days')) : $this->date($from, 'date_from');
        if ($from > $to) {
            throw new InvalidArgumentException('date_from must be before date_to.');
        }
        if ($this->days($from, $to) > self::MAX_DAYS) {
            throw new InvalidArgumentException(sprintf('The period cannot be longer than %d days.', self::MAX_DAYS));
        }

        return [$from, $to];
    }

    private function date(string $value, string $name): string
    {
        $value = substr(trim($value), 0, 10);
        $parsed = DateTime::createFromFormat('!Y-m-d', $value);
        if (!$parsed || $parsed->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf('%s must be a date in YYYY-MM-DD format.', $name));
        }

        return $value;
    }

    private function days(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    }

    private function limit(int $limit, int $default): int
    {
        return $limit <= 0 ? $default : min(self::MAX_LIMIT, $limit);
    }

    private function shopFilter(string $alias): string
    {
        return $this->shopId ? ' AND ' . $alias . '.id_shop = ' . (int) $this->shopId : '';
    }

    private function orderWhere(string $from, string $to, bool $validOnly = true): string
    {
        return ($validOnly ? 'o.valid = 1 AND ' : '')
            . 'o.date_add BETWEEN \'' . pSQL($from) . ' 00:00:00\' AND \'' . pSQL($to) . ' 23:59:59\''
            . $this->shopFilter('o');
    }

    private function orderTotals(string $from, string $to): array
    {
        $row = $this->db->getRow('
            SELECT COUNT(*) AS orders,
                SUM(o.total_paid_tax_excl / o.conversion_rate) AS revenue_tax_excl,
                SUM(o.total_paid_tax_incl / o.conversion_rate) AS revenue_tax_incl,
                SUM(o.total_products / o.conversion_rate) AS products_tax_excl,
                SUM(o.total_shipping_tax_excl / o.conversion_rate) AS shipping_tax_excl,
                SUM(o.total_discounts_tax_excl / o.conversion_rate) AS discounts_tax_excl
            FROM ' . _DB_PREFIX_ . 'orders o
            WHERE ' . $this->orderWhere($from, $to));
        $orders = (int) $row['orders'];
        $units = (int) $this->db->getValue('
            SELECT SUM(od.product_quantity - od.product_quantity_refunded)
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
            WHERE ' . $this->orderWhere($from, $to));
        $refunds = (float) $this->db->getValue('
            SELECT SUM(od.total_refunded_tax_excl / o.conversion_rate)
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
            WHERE ' . $this->orderWhere($from, $to));

        return [
            'orders' => $orders,
            'revenue_tax_excl' => round((float) $row['revenue_tax_excl'], 2),
            'revenue_tax_incl' => round((float) $row['revenue_tax_incl'], 2),
            'products_tax_excl' => round((float) $row['products_tax_excl'], 2),
            'shipping_tax_excl' => round((float) $row['shipping_tax_excl'], 2),
            'discounts_tax_excl' => round((float) $row['discounts_tax_excl'], 2),
            'refunded_tax_excl' => round($refunds, 2),
            'units' => $units,
            'average_order_tax_incl' => $orders ? round($row['revenue_tax_incl'] / $orders, 2) : 0,
            'units_per_order' => $orders ? round($units / $orders, 2) : 0,
        ];
    }

    /**
     * Customers who ordered in the period, split into new (first valid order in the period)
     * and returning.
     */
    private function customerSplit(string $from, string $to): array
    {
        $row = $this->db->getRow('
            SELECT COUNT(*) AS customers, SUM(f.first_order >= \'' . pSQL($from) . ' 00:00:00\') AS new_customers
            FROM (SELECT DISTINCT o.id_customer FROM ' . _DB_PREFIX_ . 'orders o WHERE ' . $this->orderWhere($from, $to) . ') b
            INNER JOIN (
                SELECT o.id_customer, MIN(o.date_add) AS first_order
                FROM ' . _DB_PREFIX_ . 'orders o WHERE o.valid = 1' . $this->shopFilter('o') . '
                GROUP BY o.id_customer
            ) f ON f.id_customer = b.id_customer');

        return [
            'customers' => (int) $row['customers'],
            'new_customers' => (int) $row['new_customers'],
            'returning_customers' => (int) $row['customers'] - (int) $row['new_customers'],
        ];
    }

    private function comparePeriod(string $from, string $to, string $compareTo): ?array
    {
        if ($compareTo === 'none') {
            return null;
        }
        if ($compareTo === 'previous_year') {
            return [date('Y-m-d', strtotime($from . ' -1 year')), date('Y-m-d', strtotime($to . ' -1 year'))];
        }
        if ($compareTo !== 'previous_period') {
            throw new InvalidArgumentException('compare_to must be previous_period, previous_year or none.');
        }
        $days = $this->days($from, $to);

        return [date('Y-m-d', strtotime($from . ' -' . $days . ' days')), date('Y-m-d', strtotime($from . ' -1 day'))];
    }

    private function change(float $now, float $before): ?float
    {
        if ($before == 0) {
            return $now == 0 ? 0.0 : null;
        }

        return round(($now - $before) * 100 / $before, 1);
    }

    private function evolution(string $from, string $to, string $groupBy): array
    {
        $days = $this->days($from, $to);
        if ($groupBy === 'auto') {
            $groupBy = $days <= 31 ? 'day' : ($days <= 182 ? 'week' : 'month');
        }
        $formats = ['day' => '%Y-%m-%d', 'week' => '%x-W%v', 'month' => '%Y-%m'];
        if (!isset($formats[$groupBy])) {
            throw new InvalidArgumentException('group_by must be auto, day, week or month.');
        }
        $rows = $this->db->executeS('
            SELECT DATE_FORMAT(o.date_add, \'' . $formats[$groupBy] . '\') AS bucket, COUNT(*) AS orders,
                SUM(o.total_paid_tax_excl / o.conversion_rate) AS revenue
            FROM ' . _DB_PREFIX_ . 'orders o
            WHERE ' . $this->orderWhere($from, $to) . '
            GROUP BY bucket ORDER BY bucket') ?: [];
        $found = [];
        foreach ($rows as $row) {
            $found[$row['bucket']] = $row;
        }

        // Every bucket of the period, also the ones without sales.
        $series = [];
        $phpFormats = ['day' => 'Y-m-d', 'week' => 'o-\WW', 'month' => 'Y-m'];
        $step = ['day' => '+1 day', 'week' => '+1 week', 'month' => 'first day of next month'][$groupBy];
        $cursor = strtotime($groupBy === 'month' ? date('Y-m-01', strtotime($from)) : $from);
        $end = strtotime($to);
        $guard = 0;
        while ($cursor <= $end && $guard++ < 1200) {
            $bucket = date($phpFormats[$groupBy], $cursor);
            if (!isset($series[$bucket])) {
                $series[$bucket] = [
                    $groupBy => $bucket,
                    'orders' => isset($found[$bucket]) ? (int) $found[$bucket]['orders'] : 0,
                    'revenue_tax_excl' => isset($found[$bucket]) ? round((float) $found[$bucket]['revenue'], 2) : 0,
                ];
            }
            $cursor = strtotime($step, $cursor);
        }
        if ($groupBy === 'week' && !isset($series[date('o-\WW', $end)])) {
            $bucket = date('o-\WW', $end);
            $series[$bucket] = [$groupBy => $bucket, 'orders' => isset($found[$bucket]) ? (int) $found[$bucket]['orders'] : 0, 'revenue_tax_excl' => isset($found[$bucket]) ? round((float) $found[$bucket]['revenue'], 2) : 0];
        }

        return ['group_by' => $groupBy, 'series' => array_values($series)];
    }

    /**
     * Sales of each product (or combination) in a period with revenue, units and cost.
     */
    private function productLines(string $from, string $to, bool $byCombination): array
    {
        $shop = $this->catalogShopId;
        $group = $byCombination ? 'od.product_id, od.product_attribute_id' : 'od.product_id';
        $rows = $this->db->executeS('
            SELECT od.product_id, ' . ($byCombination ? 'od.product_attribute_id' : '0') . ' AS product_attribute_id,
                MAX(od.product_name) AS line_name, MAX(od.product_reference) AS line_reference,
                SUM(od.product_quantity - od.product_quantity_refunded) AS units,
                COUNT(DISTINCT o.id_order) AS orders,
                SUM((od.total_price_tax_excl - od.total_refunded_tax_excl) / o.conversion_rate) AS revenue,
                SUM(IF(od.purchase_supplier_price > 0, od.purchase_supplier_price * (od.product_quantity - od.product_quantity_refunded), 0)) AS cost_saved,
                SUM(IF(od.purchase_supplier_price > 0, 0, (IFNULL(NULLIF(pas.wholesale_price, 0), ps.wholesale_price)) * (od.product_quantity - od.product_quantity_refunded))) AS cost_current,
                SUM(IF(od.purchase_supplier_price > 0, 0, 1)) AS lines_without_saved_cost,
                SUM(IF(od.purchase_supplier_price > 0 OR IFNULL(NULLIF(pas.wholesale_price, 0), ps.wholesale_price) > 0, 0, 1)) AS lines_without_cost,
                MAX(ps.id_category_default) AS id_category_default
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON od.id_order = o.id_order
            LEFT JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = od.product_id AND ps.id_shop = ' . $shop . '
            LEFT JOIN ' . _DB_PREFIX_ . 'product_attribute_shop pas ON pas.id_product_attribute = od.product_attribute_id AND pas.id_shop = ' . $shop . '
            WHERE ' . $this->orderWhere($from, $to) . '
            GROUP BY ' . $group) ?: [];

        $categories = [];
        $lines = [];
        $combinations = $byCombination ? $this->combinationNames() : [];
        foreach ($rows as $row) {
            $id = (int) $row['product_id'];
            $category = (int) $row['id_category_default'];
            if ($category && !isset($categories[$category])) {
                $categories[$category] = (string) $this->db->getValue('SELECT name FROM ' . _DB_PREFIX_ . 'category_lang WHERE id_category = ' . $category . ' AND id_lang = ' . $this->langId . ' AND id_shop = ' . $shop);
            }
            $revenue = (float) $row['revenue'];
            $cost = (float) $row['cost_saved'] + (float) $row['cost_current'];
            $name = $this->productName($id) ?: (string) $row['line_name'];
            $line = [
                'id_product' => $id,
                'name' => $byCombination && !empty($combinations[(int) $row['product_attribute_id']])
                    ? $name . ' (' . $combinations[(int) $row['product_attribute_id']] . ')'
                    : ($byCombination ? (string) $row['line_name'] : $name),
                'reference' => (string) $row['line_reference'],
                'category' => $category ? $categories[$category] : null,
                'id_category_default' => $category,
                'units' => (int) $row['units'],
                'orders' => (int) $row['orders'],
                'revenue_tax_excl' => round($revenue, 2),
                'gross_margin' => round($revenue - $cost, 2),
                'margin_percent' => $revenue > 0 ? round(($revenue - $cost) * 100 / $revenue, 1) : null,
                'cost' => round($cost, 2),
                'cost_estimated' => (int) $row['lines_without_saved_cost'] > 0,
                'cost_missing' => (int) $row['lines_without_cost'] > 0,
            ];
            if ($byCombination) {
                $line['id_product_attribute'] = (int) $row['product_attribute_id'];
            } else {
                $line['id_product_attribute'] = 0;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * One row per sellable item (simple product or combination) of the catalog shop, with stock,
     * cost and names.
     */
    private function stockRows(): array
    {
        static $cache = [];
        $shop = $this->catalogShopId;
        if (isset($cache[$shop])) {
            return $cache[$shop];
        }
        $group = (int) Shop::getGroupFromShop($shop, false);
        $shared = (bool) $this->db->getValue('SELECT share_stock FROM ' . _DB_PREFIX_ . 'shop_group WHERE id_shop_group = ' . $group);
        $stockWhere = $shared ? 'sa.id_shop = 0 AND sa.id_shop_group = ' . $group : 'sa.id_shop = ' . $shop;
        $lang = $this->langId;

        $rows = $this->db->executeS('
            SELECT ps.id_product, IFNULL(pa.id_product_attribute, 0) AS id_product_attribute, ps.active, ps.date_add,
                pl.name, p.reference AS product_reference, IFNULL(NULLIF(pa.reference, \'\'), p.reference) AS reference,
                IFNULL(sa.quantity, 0) AS quantity,
                IFNULL(NULLIF(pas.wholesale_price, 0), ps.wholesale_price) AS cost
            FROM ' . _DB_PREFIX_ . 'product_shop ps
            INNER JOIN ' . _DB_PREFIX_ . 'product p ON p.id_product = ps.id_product
            LEFT JOIN ' . _DB_PREFIX_ . 'product_lang pl ON pl.id_product = ps.id_product AND pl.id_lang = ' . $lang . ' AND pl.id_shop = ' . $shop . '
            LEFT JOIN ' . _DB_PREFIX_ . 'product_attribute pa ON pa.id_product = ps.id_product
            LEFT JOIN ' . _DB_PREFIX_ . 'product_attribute_shop pas ON pas.id_product_attribute = pa.id_product_attribute AND pas.id_shop = ' . $shop . '
            LEFT JOIN ' . _DB_PREFIX_ . 'stock_available sa ON sa.id_product = ps.id_product
                AND sa.id_product_attribute = IFNULL(pa.id_product_attribute, 0) AND ' . $stockWhere . '
            WHERE ps.id_shop = ' . $shop . ' AND p.is_virtual = 0 AND p.product_type <> \'pack\'
            AND (pa.id_product_attribute IS NULL OR pas.id_product_attribute IS NOT NULL)') ?: [];

        $combinations = $this->combinationNames();
        $result = [];
        foreach ($rows as $row) {
            $attribute = (int) $row['id_product_attribute'];
            $result[] = [
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => $attribute,
                'active' => (bool) $row['active'],
                'date_add' => (string) $row['date_add'],
                'name' => (string) $row['name'],
                'combination' => $attribute ? ($combinations[$attribute] ?? '') : '',
                'product_reference' => (string) $row['product_reference'],
                'reference' => (string) $row['reference'],
                'quantity' => (int) $row['quantity'],
                'cost' => (float) $row['cost'],
            ];
        }

        return $cache[$shop] = $result;
    }

    /** @return array<string, int> stock by "id_product-id_product_attribute"; "id-0" is the product total */
    private function stockIndex(): array
    {
        $index = [];
        foreach ($this->stockRows() as $row) {
            $key = $row['id_product'] . '-' . $row['id_product_attribute'];
            $index[$key] = $row['quantity'];
            $total = $row['id_product'] . '-0';
            if ($row['id_product_attribute']) {
                $index[$total] = ($index[$total] ?? 0) + max(0, $row['quantity']);
            }
        }

        return $index;
    }

    private function combinationNames(): array
    {
        $names = [];
        foreach ($this->db->executeS('
            SELECT pac.id_product_attribute, GROUP_CONCAT(CONCAT(agl.name, \': \', al.name) ORDER BY ag.position SEPARATOR \', \') AS name
            FROM ' . _DB_PREFIX_ . 'product_attribute_combination pac
            INNER JOIN ' . _DB_PREFIX_ . 'attribute a ON a.id_attribute = pac.id_attribute
            INNER JOIN ' . _DB_PREFIX_ . 'attribute_group ag ON ag.id_attribute_group = a.id_attribute_group
            LEFT JOIN ' . _DB_PREFIX_ . 'attribute_lang al ON al.id_attribute = a.id_attribute AND al.id_lang = ' . $this->langId . '
            LEFT JOIN ' . _DB_PREFIX_ . 'attribute_group_lang agl ON agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = ' . $this->langId . '
            GROUP BY pac.id_product_attribute') ?: [] as $row) {
            $names[(int) $row['id_product_attribute']] = (string) $row['name'];
        }

        return $names;
    }

    private function productName(int $id): string
    {
        static $names = [];
        if (!isset($names[$id])) {
            $names[$id] = (string) $this->db->getValue('
                SELECT name FROM ' . _DB_PREFIX_ . 'product_lang
                WHERE id_product = ' . $id . ' AND id_lang = ' . $this->langId . ' AND id_shop = ' . $this->catalogShopId);
        }

        return $names[$id];
    }

    private function pendingOrders(): array
    {
        $rows = $this->db->executeS('
            SELECT o.current_state, MAX(osl.name) AS name, COUNT(*) AS orders
            FROM ' . _DB_PREFIX_ . 'orders o
            INNER JOIN ' . _DB_PREFIX_ . 'order_state os ON os.id_order_state = o.current_state
            LEFT JOIN ' . _DB_PREFIX_ . 'order_state_lang osl ON osl.id_order_state = os.id_order_state AND osl.id_lang = ' . $this->langId . '
            WHERE os.shipped = 0 AND os.delivery = 0 AND os.paid = 1 AND o.valid = 1
            AND o.date_add >= \'' . date('Y-m-d', strtotime('-90 days')) . ' 00:00:00\'' . $this->shopFilter('o') . '
            GROUP BY o.current_state ORDER BY orders DESC') ?: [];

        return [
            'definition' => 'Paid orders of the last 90 days that are not shipped yet, by order status.',
            'orders' => array_sum(array_column($rows, 'orders')),
            'by_status' => array_map(function ($row) {
                return ['status' => $row['name'], 'orders' => (int) $row['orders']];
            }, $rows),
        ];
    }

    /**
     * Adds the context every answer needs: shop, currency and the meaning of amounts.
     */
    private function envelope(array $data): array
    {
        $currency = Currency::getDefaultCurrency();

        return [
            'shop' => $this->shopId ? Shop::getShop($this->shopId)['name'] : (Shop::isFeatureActive() ? 'All shops' : Configuration::get('PS_SHOP_NAME')),
            'currency' => $currency ? $currency->iso_code : '',
            'generated_at' => date('Y-m-d H:i'),
        ] + $data;
    }
}
