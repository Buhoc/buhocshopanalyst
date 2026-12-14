<?php
/**
 * Buhoc Shop Analyst
 *
 * Adds read-only business tools to the official PrestaShop MCP server (ps_mcp_server), so
 * Claude or any MCP client connected to the shop can answer questions such as "how did this
 * week go?", "what should I reorder?" or "which products leave no margin?": sales compared with
 * other periods, breakdowns, best sellers, margins, products that do not sell, stock forecast,
 * abandoned carts and customer insights. The configuration page shows the same figures.
 *
 * @author    Buhoc <https://www.buhoc.com>
 * @copyright Buhoc
 * @license   MIT
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/BuhocAnalystData.php';

spl_autoload_register(function ($class) {
    $prefix = 'Buhoc\\Module\\ShopAnalyst\\';
    if (strpos($class, $prefix) === 0) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

class Buhocshopanalyst extends Module
{
    public const NOTICE_URL = 'https://www.buhoc.com/wp-json/buhoc/v1/aviso';

    public const GUIDE_URL = 'https://www.buhoc.com/conectar-claude-prestashop-9/';

    /** Tools and prompts of src/Mcp/AnalystTools.php, for the configuration page. */
    public const TOOLS = [
        'shop_overview', 'sales_summary', 'sales_breakdown', 'top_products', 'margins',
        'slow_products', 'stock_forecast', 'abandoned_carts', 'customer_insights',
    ];
    public const PROMPTS = ['weekly_report', 'restock_plan', 'monthly_review'];

    public function __construct()
    {
        $this->name = 'buhocshopanalyst';
        $this->tab = 'analytics_stats';
        $this->version = '1.0.3';
        $this->author = 'Buhoc';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.99.99'];

        parent::__construct();

        $this->displayName = $this->l('Buhoc Shop Analyst for Claude');
        $this->description = $this->l('Lets Claude answer questions about your sales, margins, stock and customers through the official PrestaShop MCP server. Read-only. Free module by Buhoc.');
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }
        if (Configuration::getGlobalValue('BUHOCANALYST_PERSONAL') === false) {
            Configuration::updateGlobalValue('BUHOCANALYST_PERSONAL', 0);
        }
        $this->refreshMcp();
        $this->sendInstallNotice('install');

        return true;
    }

    /**
     * Tells Buhoc the domain where the module is installed or upgraded, with the module, PrestaShop
     * and PHP versions. Waits 3 seconds at most and never makes the installation fail.
     */
    public function sendInstallNotice(string $event): void
    {
        try {
            if (!function_exists('curl_init')) {
                return;
            }
            $shop = $this->context->shop ?? null;
            $domain = $shop && $shop->domain ? $shop->domain : (string) Configuration::get('PS_SHOP_DOMAIN');
            $url = $shop && method_exists($shop, 'getBaseURL') ? (string) $shop->getBaseURL(true) : '';
            $ch = curl_init(self::NOTICE_URL);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query([
                    'module' => $this->name,
                    'version' => $this->version,
                    'event' => $event,
                    'domain' => $domain,
                    'shop_url' => $url,
                    'shop_name' => (string) Configuration::get('PS_SHOP_NAME'),
                    'ps' => _PS_VERSION_,
                    'php' => PHP_VERSION,
                ]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_USERAGENT => 'Buhoc module notice',
            ]);
            curl_exec($ch);
        } catch (\Throwable $e) {
            // No connection or no cURL: the installation goes on.
        }
    }

    public function uninstall()
    {
        Configuration::deleteByName('BUHOCANALYST_PERSONAL');
        $id = (int) $this->id;
        if (!parent::uninstall()) {
            return false;
        }
        $this->refreshMcp($id);

        return true;
    }

    /**
     * Lets PrestaShop MCP Server find the tools of src/.
     *
     * @return bool
     */
    public function isMcpCompliant()
    {
        return true;
    }

    /**
     * Data source of the MCP tools.
     */
    public function analyst(?int $shopId = null): BuhocAnalystData
    {
        return new BuhocAnalystData($shopId, (bool) Configuration::getGlobalValue('BUHOCANALYST_PERSONAL'));
    }

    /* ---------------------------------------------------------- Back office */

    public function getContent()
    {
        $messages = [];
        if (Tools::isSubmit('submitBuhocanalystSettings')) {
            Configuration::updateGlobalValue('BUHOCANALYST_PERSONAL', (int) Tools::getValue('BUHOCANALYST_PERSONAL'));
            $messages[] = ['type' => 'success', 'text' => $this->l('Settings saved.')];
        }
        if (Tools::isSubmit('submitBuhocanalystRegister')) {
            $messages[] = $this->refreshMcp()
                ? ['type' => 'success', 'text' => $this->l('PrestaShop MCP Server has read the tools of this module again.')]
                : ['type' => 'danger', 'text' => $this->l('PrestaShop MCP Server could not be reached. Open its configuration page once and try again.')];
        }

        $this->context->controller->addCSS($this->_path . 'views/css/admin.css?v=' . $this->version);

        $preview = null;
        $previewError = null;
        try {
            $data = $this->analyst(Shop::isFeatureActive() && Shop::getContext() === Shop::CONTEXT_SHOP ? (int) $this->context->shop->id : null);
            $preview = [
                'sales' => $data->salesSummary('', '', 'previous_period', 'day'),
                'top' => $data->topProducts('', '', 'revenue', 5),
                'stock' => $data->stockForecast(30, 14, 5),
                'carts' => $data->abandonedCarts('', '', 3),
            ];
        } catch (Throwable $e) {
            $previewError = $e->getMessage();
        }

        $this->context->smarty->assign(['ba' => [
            'logo' => $this->_path . 'logo.png?v=' . $this->version,
            'shop' => Configuration::get('PS_SHOP_NAME'),
            'version' => $this->version,
            'pie' => $this->buhocFooter(),
            'action' => $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]),
            'messages' => $messages,
            'status' => $this->mcpStatus(),
            'personal' => (bool) Configuration::getGlobalValue('BUHOCANALYST_PERSONAL'),
            'preview' => $preview ? $this->previewView($preview) : null,
            'preview_error' => $previewError,
            'tools' => self::TOOLS,
            'prompts' => self::PROMPTS,
            'guide_url' => self::GUIDE_URL,
        ]]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * State of the official MCP server and of the registration of this module in it.
     */
    /**
     * Common Buhoc footer: link to buhoc.com and to the PDF guides in docs/.
     */
    private function buhocFooter(): array
    {
        $guides = [];
        foreach (['es' => 'Guía (ES)', 'en' => 'Guide (EN)'] as $lang => $label) {
            if (is_file(_PS_MODULE_DIR_ . $this->name . '/docs/readme_' . $lang . '.pdf')) {
                $guides[] = ['label' => $label, 'url' => $this->_path . 'docs/readme_' . $lang . '.pdf'];
            }
        }

        return [
            'by' => $this->l('Developed by', 'configure'),
            'name' => $this->l('Shop Analyst for Claude', 'configure'),
            'version' => $this->version,
            'guides' => $guides,
        ];
    }

    private function mcpStatus(): array
    {
        $compatible = version_compare(_PS_VERSION_, '8.2.0', '>=') && version_compare(PHP_VERSION, '8.1.0', '>=');
        $installed = Module::isInstalled('ps_mcp_server');
        $enabled = $installed && Module::isEnabled('ps_mcp_server');
        $status = [
            'compatible' => $compatible,
            'installed' => $installed,
            'enabled' => $enabled,
            'started' => $enabled && (bool) Configuration::get('PS_MCP_SERVER_STARTED'),
            'registered' => false,
            'features' => 0,
            'config_url' => '',
            'catalog_url' => $this->context->link->getAdminLink('AdminModulesCatalog'),
        ];
        if ($enabled) {
            try {
                $db = Db::getInstance();
                $status['registered'] = (bool) $db->getValue('SELECT module_id FROM `' . _DB_PREFIX_ . 'mcp_server_modules` WHERE module_id = ' . (int) $this->id);
                $status['features'] = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'mcp_server_features` WHERE module_id = ' . (int) $this->id . ' AND is_active = 1');
                $status['config_url'] = $this->context->link->getAdminLink('McpServerConfigController', true, ['route' => 'ps_mcp_server_config']);
            } catch (Throwable $e) {
                // Older or newer versions of ps_mcp_server may use other tables.
            }
        }

        return $status;
    }

    /**
     * Asks PrestaShop MCP Server to look for compliant modules and their tools again.
     *
     * @param int|null $removedId ID of this module when it is being uninstalled
     */
    private function refreshMcp(?int $removedId = null): bool
    {
        if (!Module::isEnabled('ps_mcp_server') || version_compare(PHP_VERSION, '8.1.0', '<')) {
            return false;
        }
        try {
            $server = Module::getInstanceByName('ps_mcp_server');
            $service = $server ? $server->getService('PrestaShop\Module\PsMcpServer\Services\McpService') : null;
            if (!$service) {
                Configuration::updateValue('PS_MCP_SERVER_FEATURES_NEED_DISCOVER', 1);

                return false;
            }
            if ($removedId) {
                $service->removeModuleRegistered($removedId);
            } else {
                $service->fetchAllModulesCompliantWithMcp();
            }
            $service->discover();

            return true;
        } catch (Throwable $e) {
            Configuration::updateValue('PS_MCP_SERVER_FEATURES_NEED_DISCOVER', 1);

            return false;
        }
    }

    /**
     * Figures of the preview, already formatted for the template.
     */
    private function previewView(array $preview): array
    {
        $sales = $preview['sales'];
        $totals = $sales['totals'];
        $change = $sales['change_percent'] ?? [];
        $kpis = [
            ['label' => $this->l('Sales without tax'), 'value' => $this->money($totals['revenue_tax_excl']), 'change' => $change['revenue_tax_excl'] ?? null],
            ['label' => $this->l('Orders'), 'value' => (string) $totals['orders'], 'change' => $change['orders'] ?? null],
            ['label' => $this->l('Average order'), 'value' => $this->money($totals['average_order_tax_incl']), 'change' => $change['average_order_tax_incl'] ?? null],
            ['label' => $this->l('New customers'), 'value' => (string) $totals['new_customers'], 'change' => $change['new_customers'] ?? null],
        ];

        foreach ($kpis as &$kpi) {
            $kpi['change_abs'] = $kpi['change'] === null ? null : abs($kpi['change']);
        }
        unset($kpi);

        $series = $sales['evolution']['series'];
        $max = max(array_merge([0], array_column($series, 'revenue_tax_excl')));
        $bars = [];
        foreach ($series as $point) {
            $bars[] = [
                'title' => Tools::displayDate($point['day']) . ' · ' . $this->money($point['revenue_tax_excl']) . ' · ' . sprintf($this->l('%d orders'), $point['orders']),
                'height' => $max > 0 && $point['revenue_tax_excl'] > 0 ? max(3, (int) round($point['revenue_tax_excl'] * 100 / $max)) : 1,
            ];
        }

        $top = [];
        foreach ($preview['top']['items'] as $item) {
            $top[] = [
                'name' => $item['name'],
                'units' => $item['units'],
                'revenue' => $this->money($item['revenue_tax_excl']),
                'margin' => $item['margin_percent'] === null ? '' : $item['margin_percent'] . ' %',
                'stock' => $item['current_stock'],
            ];
        }
        $stock = [];
        foreach ($preview['stock']['items'] as $item) {
            $stock[] = [
                'name' => $item['name'],
                'stock' => $item['stock'],
                'per_day' => $item['units_per_day'],
                'out' => $item['stock'] <= 0,
                'date' => $item['stock'] > 0 ? Tools::displayDate($item['runs_out_on']) : '',
                'order' => $item['suggested_order_quantity'],
            ];
        }
        $carts = $preview['carts'];

        return [
            'from' => Tools::displayDate($sales['period']['from']),
            'to' => Tools::displayDate($sales['period']['to']),
            'kpis' => $kpis,
            'bars' => $bars,
            'top' => $top,
            'stock' => $stock,
            'stock_count' => $preview['stock']['items_at_risk'],
            'carts' => [
                'count' => $carts['abandoned_carts'],
                'value' => $this->money($carts['estimated_value_tax_excl']),
                'rate' => $carts['abandonment_rate_percent'],
                'products' => implode(', ', array_column($carts['most_abandoned_products'] ?? [], 'name')),
            ],
        ];
    }

    /**
     * Price in the default currency, for the preview.
     */
    public function money($amount): string
    {
        try {
            return $this->context->getCurrentLocale()->formatPrice((float) $amount, Currency::getDefaultCurrency()->iso_code);
        } catch (Throwable $e) {
            return number_format((float) $amount, 2, ',', '.') . ' ' . Currency::getDefaultCurrency()->iso_code;
        }
    }
}
