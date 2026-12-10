<?php
/**
 * Buhoc Shop Analyst · tools and prompts for the official PrestaShop MCP server.
 *
 * Loaded only by PrestaShop MCP Server (ps_mcp_server, PrestaShop 8.2+ with PHP 8.1), which adds
 * the module name before each name: clients see buhocshopanalyst-sales_summary, etc.
 * Every tool is read-only: they run SELECT queries and change nothing.
 *
 * @author    Buhoc <https://www.buhoc.com>
 * @copyright Buhoc
 * @license   MIT
 */

namespace Buhoc\Module\ShopAnalyst\Mcp;

use Buhocshopanalyst;
use BuhocAnalystData;
use Module;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpPrompt;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpSchema;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpTool;
use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpToolAnnotations;
use PrestaShop\Module\PsMcpServer\Server\Exceptions\PsMcpToolCallException;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AnalystTools
{
    private const PERIOD = [
        'date_from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD. Default: 29 days before date_to.'],
        'date_to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD, included. Default: today.'],
    ];
    private const SHOP = ['type' => ['integer', 'null'], 'description' => 'Multistore only: ID of one shop. Default: all shops.'];
    private const LIMIT = ['type' => 'integer', 'description' => 'Maximum rows to return, 1 to 100.'];

    #[PsMcpTool(
        name: 'shop_overview',
        title: 'Shop overview',
        description: 'Quick picture of the shop: sales and orders today, last 7 days, last 30 days, this month and this year; active products, items out of stock and stock value; abandoned carts of the last 7 days and paid orders waiting to be shipped. Call it first when the user asks how the shop is doing. Amounts in the default currency. Read-only.',
        annotations: new PsMcpToolAnnotations(title: 'Shop overview', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: ['shop_id' => self::SHOP])]
    public function overview(?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) {
            return $data->overview();
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'sales_summary',
        title: 'Sales summary',
        description: 'Sales of a period compared with the previous period or the same period of last year: orders, revenue with and without tax, average order, units, shipping, discounts, refunds, new and returning customers, and the evolution by day, week or month. Prefer it to plain sales totals whenever the user asks how sales changed or wants a comparison. Only valid (paid or accepted) orders count.',
        annotations: new PsMcpToolAnnotations(title: 'Sales summary', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: self::PERIOD + [
        'compare_to' => ['type' => 'string', 'enum' => ['previous_period', 'previous_year', 'none'], 'description' => 'Period to compare with. Default: previous_period (the same number of days just before).'],
        'group_by' => ['type' => 'string', 'enum' => ['auto', 'day', 'week', 'month'], 'description' => 'Granularity of the evolution. Default: auto.'],
        'shop_id' => self::SHOP,
    ])]
    public function salesSummary(string $date_from = '', string $date_to = '', string $compare_to = 'previous_period', string $group_by = 'auto', ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($date_from, $date_to, $compare_to, $group_by) {
            return $data->salesSummary($date_from, $date_to, $compare_to, $group_by);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'sales_breakdown',
        title: 'Sales breakdown',
        description: 'Sales of a period split by delivery country, carrier, payment method, default category of the products, manufacturer, customer group or shop, with orders, revenue without tax and share of the total. Use it for questions like "where do my sales come from" or "which payment method do customers use".',
        annotations: new PsMcpToolAnnotations(title: 'Sales breakdown', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(
        properties: self::PERIOD + [
            'dimension' => ['type' => 'string', 'enum' => ['country', 'carrier', 'payment', 'category', 'manufacturer', 'customer_group', 'shop'], 'description' => 'How to split the sales.'],
            'limit' => self::LIMIT,
            'shop_id' => self::SHOP,
        ],
        required: ['dimension']
    )]
    public function salesBreakdown(string $dimension, string $date_from = '', string $date_to = '', int $limit = 20, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($dimension, $date_from, $date_to, $limit) {
            return $data->salesBreakdown($date_from, $date_to, $dimension, $limit);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'top_products',
        title: 'Best selling products',
        description: 'Best selling products of a period by revenue, units or gross margin, with orders, margin, share of sales and current stock. Unlike plain best-seller lists, it can rank by gross margin and shows the stock left. Optionally by combination (size, colour...).',
        annotations: new PsMcpToolAnnotations(title: 'Best selling products', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: self::PERIOD + [
        'order_by' => ['type' => 'string', 'enum' => ['revenue', 'units', 'margin'], 'description' => 'Ranking. Default: revenue.'],
        'by_combination' => ['type' => 'boolean', 'description' => 'One row per combination instead of per product. Default: false.'],
        'limit' => self::LIMIT,
        'shop_id' => self::SHOP,
    ])]
    public function topProducts(string $date_from = '', string $date_to = '', string $order_by = 'revenue', bool $by_combination = false, int $limit = 10, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($date_from, $date_to, $order_by, $by_combination, $limit) {
            return $data->topProducts($date_from, $date_to, $order_by, $limit, $by_combination);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'margins',
        title: 'Gross margins',
        description: 'Gross margin of a period (sales without tax minus cost price): total, by category, products with the lowest margin and products sold without a cost price. Use it for any question about profit, margin or which products are worth selling.',
        annotations: new PsMcpToolAnnotations(title: 'Gross margins', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: self::PERIOD + ['limit' => self::LIMIT, 'shop_id' => self::SHOP])]
    public function margins(string $date_from = '', string $date_to = '', int $limit = 10, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($date_from, $date_to, $limit) {
            return $data->margins($date_from, $date_to, $limit);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'slow_products',
        title: 'Products that do not sell',
        description: 'Active products with stock and no sales in the last days, sorted by the money tied up in stock (at cost price), with the date of the last sale. Use it to decide what to put on sale or stop buying.',
        annotations: new PsMcpToolAnnotations(title: 'Products that do not sell', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: [
        'days' => ['type' => 'integer', 'description' => 'Days without sales. Default: 90.'],
        'limit' => self::LIMIT,
        'shop_id' => self::SHOP,
    ])]
    public function slowProducts(int $days = 90, int $limit = 20, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($days, $limit) {
            return $data->slowProducts($days, $limit);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'stock_forecast',
        title: 'Stock that will run out',
        description: 'Products and combinations that will run out of stock within the horizon at the current sales pace, including the ones already out of stock that keep selling, with the days left, the date and the quantity and cost of the order to cover the horizon. Use it for any question about what to reorder or what will run out; it measures the real sales pace, no reorder points need to be set.',
        annotations: new PsMcpToolAnnotations(title: 'Stock that will run out', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: [
        'history_days' => ['type' => 'integer', 'description' => 'Days of sales used to measure the pace, 7 to 365. Default: 30.'],
        'horizon_days' => ['type' => 'integer', 'description' => 'Look this many days ahead. Default: 30.'],
        'limit' => self::LIMIT,
        'shop_id' => self::SHOP,
    ])]
    public function stockForecast(int $history_days = 30, int $horizon_days = 30, int $limit = 20, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($history_days, $horizon_days, $limit) {
            return $data->stockForecast($history_days, $horizon_days, $limit);
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'abandoned_carts',
        title: 'Abandoned carts',
        description: 'Carts with products that did not become an order in a period: number, estimated value, abandonment rate and the products left most often in carts. No customer data.',
        annotations: new PsMcpToolAnnotations(title: 'Abandoned carts', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: self::PERIOD + ['limit' => self::LIMIT, 'shop_id' => self::SHOP])]
    public function abandonedCarts(string $date_from = '', string $date_to = '', int $limit = 10, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($date_from, $date_to, $limit) {
            return $data->abandonedCarts($date_from, $date_to, max(1, $limit));
        }, $shop_id);
    }

    #[PsMcpTool(
        name: 'customer_insights',
        title: 'Customer insights',
        description: 'New and returning customers of a period, repeat rate and average customer value, and the repeat customers who stopped buying, sorted by what they spent. Customers are given by ID; names and emails only if the merchant allowed it in the module.',
        annotations: new PsMcpToolAnnotations(title: 'Customer insights', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
        meta: ['category' => 'analytics']
    )]
    #[PsMcpSchema(properties: self::PERIOD + [
        'inactive_days' => ['type' => 'integer', 'description' => 'A repeat customer is inactive after this many days without ordering. Default: 120.'],
        'limit' => self::LIMIT,
        'shop_id' => self::SHOP,
    ])]
    public function customerInsights(string $date_from = '', string $date_to = '', int $inactive_days = 120, int $limit = 10, ?int $shop_id = null): array
    {
        return $this->run(function (BuhocAnalystData $data) use ($date_from, $date_to, $inactive_days, $limit) {
            return $data->customerInsights($date_from, $date_to, $inactive_days, $limit);
        }, $shop_id);
    }

    /* ------------------------------------------------------------- Prompts */

    #[PsMcpPrompt(
        name: 'weekly_report',
        title: 'Weekly report of my shop',
        description: 'Analyses the last 7 days of the shop and writes a short report with what went well, what went badly and what to do this week.',
        meta: ['category' => 'analytics']
    )]
    public function weeklyReport(): array
    {
        return [['role' => 'user', 'content' => 'Use the buhocshopanalyst tools on my shop: shop_overview, sales_summary for the last 7 days compared with the previous 7, top_products for the same days, stock_forecast with a 14 day horizon and abandoned_carts for the last 7 days. Then write a weekly report in my language, short and for a shop owner, not an analyst: 1) how the week went in three lines with the key numbers and their change, 2) what sold best and what changed, 3) stock to reorder now, 4) paid orders waiting to be shipped, 5) three concrete actions for this week. Use the currency of the shop and do not invent figures that the tools did not return.']];
    }

    #[PsMcpPrompt(
        name: 'restock_plan',
        title: 'What to reorder',
        description: 'Prepares the list of products to reorder from the sales pace, and the stock that is not selling.',
        meta: ['category' => 'analytics']
    )]
    public function restockPlan(): array
    {
        return [['role' => 'user', 'content' => 'Use buhocshopanalyst-stock_forecast with 60 days of history and a 30 day horizon, and buhocshopanalyst-slow_products with 90 days. Write in my language a purchase plan: a table with product, reference, stock, units per day, date it runs out and quantity to order, starting with what is already out of stock; the total cost of the order; and, separately, the products that do not sell with the money tied up in them and an idea for each one (promotion, bundle, stop buying it). Warn that the quantities do not include the supplier lead time.']];
    }

    #[PsMcpPrompt(
        name: 'monthly_review',
        title: 'Monthly business review',
        description: 'Reviews the last month: sales against the previous month and last year, margins, countries, payment methods and customers, with priorities for next month.',
        meta: ['category' => 'analytics']
    )]
    public function monthlyReview(): array
    {
        return [['role' => 'user', 'content' => 'Use the buhocshopanalyst tools for the last full calendar month: sales_summary compared with the previous period and again with previous_year, margins, sales_breakdown by country and by payment, top_products by margin and customer_insights. Write in my language a monthly review for the owner of the shop: results and trend, where the margin comes from and where it is lost, products without cost price to fix, customers (new, returning and the good ones who stopped buying) and five priorities for next month, ordered by expected impact. Do not invent figures.']];
    }

    /* ------------------------------------------------------------- Helpers */

    private function run(callable $callback, ?int $shopId): array
    {
        $module = Module::getInstanceByName('buhocshopanalyst');
        if (!$module instanceof Buhocshopanalyst || !$module->active) {
            throw new PsMcpToolCallException('The Buhoc Shop Analyst module is not installed or not enabled.', 503);
        }

        try {
            return $callback($module->analyst($shopId));
        } catch (\InvalidArgumentException $e) {
            throw new PsMcpToolCallException($e->getMessage(), 400, $e);
        } catch (\Throwable $e) {
            throw new PsMcpToolCallException('The analysis failed: ' . $e->getMessage(), 500, $e);
        }
    }
}
