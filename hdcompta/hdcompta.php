<?php
/**
 * HDCompta — Module PrestaShop générique d'extractions comptables & TVA (Commandes + Produits par TVA).
 * Compatible PrestaShop 1.7.7 à 9.x.x (PHP 7.2 à 8.5+, Smarty 3/4/5, Bootstrap 3/4/5), zéro override.
 * Filtrage comptable rigoureux : o.valid = 1, statuts comptables (os.logable = 1) et ventilation des encaissements.
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/HdComptaService.php';

class HDCompta extends Module
{
    const ADMIN_TAB_CLASS = 'AdminHdCompta';

    public function __construct()
    {
        $this->name = 'hdcompta';
        $this->tab = 'billing_invoicing';
        $this->version = '1.0.1';
        $this->author = 'Hervé D';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.7.0',
            'max' => '9.99.99',
        );

        parent::__construct();

        // Raw UTF-8 strings (no $this->l() HTML-entity encoding) to avoid Twig double-escaping "&" as "&amp;" in PS 1.7/8/9 BO
        $this->displayName = 'HDCompta — Extractions Comptables & TVA';
        $this->description = 'Extractions comptables prêtes pour Excel sur créneau de dates libre : (1) Extraction comptable des commandes et (2) Extraction des produits par taux de TVA, avec contrôle o.valid = 1, filtrage des statuts comptables (logable) et ventilation des encaissements. Compatible PS 1.7.7 à 9.x et PHP 7.2 à 8.5.';
        $this->confirmUninstall = 'Voulez-vous vraiment désinstaller HDCompta ? Aucune donnée de commande ne sera affectée.';
    }

    /**
     * @return bool
     */
    public function install()
    {
        return parent::install()
            && $this->installDefaultConfig()
            && $this->installAdminTab()
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        $this->uninstallAdminTab();

        $keys = array(
            HdComptaService::CFG_DATE_FIELD,
            HdComptaService::CFG_REQUIRE_VALID,
            HdComptaService::CFG_REQUIRE_LOGABLE,
            HdComptaService::CFG_INCLUDED_STATES,
            HdComptaService::CFG_CSV_DELIMITER,
            HdComptaService::CFG_DECIMAL_SEP,
            HdComptaService::CFG_UTF8_BOM,
            HdComptaService::CFG_AUDIT_COLUMNS,
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /**
     * @return bool
     */
    private function installDefaultConfig()
    {
        $defaultStates = HdComptaService::getDefaultAccountingStateIds();
        $defaults = array(
            HdComptaService::CFG_DATE_FIELD => 'invoice_date',
            HdComptaService::CFG_REQUIRE_VALID => '1',
            HdComptaService::CFG_REQUIRE_LOGABLE => '1',
            HdComptaService::CFG_INCLUDED_STATES => implode(',', $defaultStates),
            HdComptaService::CFG_CSV_DELIMITER => ';',
            HdComptaService::CFG_DECIMAL_SEP => ',',
            HdComptaService::CFG_UTF8_BOM => '1',
            HdComptaService::CFG_AUDIT_COLUMNS => '0',
        );

        foreach ($defaults as $k => $v) {
            if (Configuration::get($k) === false) {
                Configuration::updateValue($k, $v);
            }
        }

        return true;
    }

    /**
     * @return bool
     */
    private function installAdminTab()
    {
        $existingId = (int) Tab::getIdFromClassName(self::ADMIN_TAB_CLASS);
        if ($existingId > 0) {
            return true;
        }

        $parentId = (int) Tab::getIdFromClassName('AdminParentOrders');
        if ($parentId <= 0) {
            $parentId = (int) Tab::getIdFromClassName('SELL');
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = self::ADMIN_TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $parentId > 0 ? $parentId : 0;
        if (property_exists($tab, 'icon')) {
            $tab->icon = 'assessment';
        }

        foreach (Language::getLanguages(false) as $lang) {
            $iso = strtolower((string) $lang['iso_code']);
            $tab->name[(int) $lang['id_lang']] = ($iso === 'en') ? 'Accounting Exports' : 'Extractions comptables';
        }

        return (bool) $tab->add();
    }

    private function uninstallAdminTab()
    {
        $id = (int) Tab::getIdFromClassName(self::ADMIN_TAB_CLASS);
        if ($id > 0) {
            $tab = new Tab($id);
            $tab->delete();
        }
    }

    public function hookActionAdminControllerSetMedia()
    {
        $ctrl = (string) Tools::getValue('controller');
        $conf = (string) Tools::getValue('configure');
        $modName = (string) Tools::getValue('module_name');
        $reqUri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

        if (
            $ctrl === self::ADMIN_TAB_CLASS
            || $conf === $this->name
            || $modName === $this->name
            || stripos($reqUri, $this->name) !== false
        ) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
        }
    }

    /**
     * Entry point from Module Manager -> Configure (works on PS 1.7.7, 8.x & PS 9 Symfony routes).
     *
     * @return string
     */
    public function getContent()
    {
        $baseUrl = $this->context->link->getAdminLink(
            'AdminModules',
            true,
            array(),
            array(
                'configure' => $this->name,
                'tab_module' => $this->tab,
                'module_name' => $this->name,
            )
        );

        return $this->renderAdminPanel($baseUrl);
    }

    /**
     * Handle direct CSV/ZIP downloads before any Back-Office layout output (PS 9 safe).
     *
     * @return bool
     */
    public function maybeHandleDirectExport()
    {
        $exportType = (string) Tools::getValue('hdc_export', '');
        if ($exportType === '') {
            return false;
        }

        $cfg = HdComptaService::getConfig();
        $presets = HdComptaService::getPeriodPresets();
        $defaultFrom = $presets['prev_month']['from'];
        $defaultTo = $presets['prev_month']['to'];

        $dateFrom = HdComptaService::sanitizeDate((string) Tools::getValue('date_from', $defaultFrom), $defaultFrom);
        $dateTo = HdComptaService::sanitizeDate((string) Tools::getValue('date_to', $defaultTo), $defaultTo);
        if ($dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        $reqDateField = (string) Tools::getValue('date_field', '');
        if (in_array($reqDateField, array('invoice_date', 'date_add'), true)) {
            $cfg['date_field'] = $reqDateField;
        }

        $idLang = (int) $this->context->language->id;
        if ($idLang <= 0) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT') ?: 1;
        }

        $idShop = Shop::isFeatureActive() ? max(0, (int) Tools::getValue('hdc_id_shop', 0)) : 0;

        $this->handleExportDownload($exportType, $dateFrom, $dateTo, $idLang, $cfg, $idShop);
        exit;
    }

    /**
     * Render the full Back-Office accounting extraction dashboard (shared by AdminModules & AdminHdCompta).
     *
     * @param string $baseUrl
     * @return string
     */
    public function renderAdminPanel($baseUrl)
    {
        $this->maybeHandleDirectExport();

        $messages = array();
        $errors = array();

        $activeTab = (string) Tools::getValue('hdc_tab', 'summary');
        if (!in_array($activeTab, array('summary', 'orders', 'products', 'settings'), true)) {
            $activeTab = 'summary';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && Tools::getValue('hdc_action')) {
            $this->handleAdminPost((string) Tools::getValue('hdc_action'), $messages, $errors, $activeTab);
        }

        $cfg = HdComptaService::getConfig();
        $presets = HdComptaService::getPeriodPresets();
        $defaultFrom = $presets['prev_month']['from'];
        $defaultTo = $presets['prev_month']['to'];

        $dateFrom = HdComptaService::sanitizeDate((string) Tools::getValue('date_from', $defaultFrom), $defaultFrom);
        $dateTo = HdComptaService::sanitizeDate((string) Tools::getValue('date_to', $defaultTo), $defaultTo);
        if ($dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        $reqDateField = (string) Tools::getValue('date_field', '');
        if (in_array($reqDateField, array('invoice_date', 'date_add'), true)) {
            $cfg['date_field'] = $reqDateField;
        }

        $idLang = (int) $this->context->language->id;
        if ($idLang <= 0) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT') ?: 1;
        }

        $multistore = Shop::isFeatureActive();
        $shops = $multistore ? Shop::getShops(true) : array();
        $idShop = $multistore ? max(0, (int) Tools::getValue('hdc_id_shop', 0)) : 0;

        $filterParams = array(
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'date_field' => $cfg['date_field'],
        );
        if ($multistore) {
            $filterParams['hdc_id_shop'] = $idShop;
        }

        foreach ($presets as &$preset) {
            $pParams = array(
                'hdc_tab' => $activeTab,
                'date_from' => $preset['from'],
                'date_to' => $preset['to'],
                'date_field' => $cfg['date_field'],
            );
            if ($multistore) {
                $pParams['hdc_id_shop'] = $idShop;
            }
            $preset['url'] = HdComptaService::appendUrlParams($baseUrl, $pParams);
            $preset['is_active'] = ($dateFrom === $preset['from'] && $dateTo === $preset['to']);
        }
        unset($preset);

        $tabUrls = array(
            'summary' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_tab' => 'summary'), $filterParams)),
            'orders' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_tab' => 'orders'), $filterParams)),
            'products' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_tab' => 'products'), $filterParams)),
            'settings' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_tab' => 'settings'), $filterParams)),
        );

        $exportUrls = array(
            'orders' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_export' => 'orders'), $filterParams)),
            'products_vat' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_export' => 'products_vat'), $filterParams)),
            'payments' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_export' => 'payments'), $filterParams)),
            'bundle_zip' => HdComptaService::appendUrlParams($baseUrl, array_merge(array('hdc_export' => 'bundle_zip'), $filterParams)),
        );

        $formParts = HdComptaService::splitUrlForForm($baseUrl);
        foreach (array('hdc_tab', 'date_from', 'date_to', 'date_field', 'hdc_id_shop', 'hdc_export') as $stripKey) {
            unset($formParts['params'][$stripKey]);
        }

        // Fetch datasets
        $ordersData = HdComptaService::getOrdersExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
        $productsData = HdComptaService::getProductsByVatExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
        $paymentsData = HdComptaService::getPaymentReconciliation($dateFrom, $dateTo, $cfg, $idShop);
        $excludedOrders = HdComptaService::getExcludedOrdersSummary($dateFrom, $dateTo, $idLang, $cfg, $idShop);
        $allOrderStates = HdComptaService::getAllOrderStates($idLang);
        foreach ($allOrderStates as &$st) {
            $st['is_checked'] = in_array((int) $st['id_order_state'], $cfg['included_states'], true);
            $st['color_safe'] = !empty($st['color']) ? (string) $st['color'] : '#777777';
        }
        unset($st);

        $ordersNetProdHt = round($ordersData['totals']['products_ht'] - $ordersData['totals']['discount_ht'], 2);
        $ordersNetProdTva = round($ordersData['totals']['products_tva'] - $ordersData['totals']['discount_tva'], 2);
        $productsDeltaHt = round($productsData['totals']['total_ht_after'] - $ordersNetProdHt, 2);
        $productsDeltaTva = round($productsData['totals']['total_tva_after'] - $ordersNetProdTva, 2);

        $fromTs = strtotime($dateFrom);
        $toTs = strtotime($dateTo);

        $this->context->smarty->assign(array(
            'hdc_tab_urls' => $tabUrls,
            'hdc_export_urls' => $exportUrls,
            'hdc_form_action' => $formParts['action'],
            'hdc_form_hidden' => $formParts['params'],
            'hdc_active_tab' => $activeTab,
            'hdc_messages' => $messages,
            'hdc_errors' => $errors,
            'hdc_cfg' => $cfg,
            'hdc_date_from' => $dateFrom,
            'hdc_date_to' => $dateTo,
            'hdc_date_from_fr' => $fromTs !== false ? date('d/m/Y', $fromTs) : $dateFrom,
            'hdc_date_to_fr' => $toTs !== false ? date('d/m/Y', $toTs) : $dateTo,
            'hdc_presets' => $presets,
            'hdc_multistore' => $multistore,
            'hdc_shops' => $shops,
            'hdc_id_shop' => $idShop,
            'hdc_orders' => $ordersData['rows'],
            'hdc_orders_totals' => $ordersData['totals'],
            'hdc_products' => $productsData['rows'],
            'hdc_products_by_rate' => $productsData['by_rate'],
            'hdc_products_totals' => $productsData['totals'],
            'hdc_payments' => $paymentsData['rows'],
            'hdc_payments_total_fmt' => $paymentsData['total_amount_fmt'],
            'hdc_payments_count' => (int) $paymentsData['total_count'],
            'hdc_excluded_orders' => $excludedOrders,
            'hdc_all_states' => $allOrderStates,
            'hdc_zip_available' => class_exists('ZipArchive'),
            'hdc_orders_net_prod_ht_fmt' => HdComptaService::formatDisplayNumber($ordersNetProdHt, ' '),
            'hdc_orders_net_prod_tva_fmt' => HdComptaService::formatDisplayNumber($ordersNetProdTva, ' '),
            'hdc_delta_ht_fmt' => HdComptaService::formatDisplayNumber($productsDeltaHt, ' '),
            'hdc_delta_tva_fmt' => HdComptaService::formatDisplayNumber($productsDeltaTva, ' '),
            'hdc_logo_url' => $this->_path . 'logo.png',
            'hdc_css_url' => $this->_path . 'views/css/admin.css',
            'hdc_version' => $this->version,
            'hdc_ps_version' => _PS_VERSION_,
        ));

        return $this->display(__FILE__, 'views/templates/admin/panel.tpl');
    }

    /**
     * Handle Back-Office POST actions (save settings / reset accounting defaults).
     *
     * @param string $action
     * @param array  $messages
     * @param array  $errors
     * @param string $activeTab
     */
    private function handleAdminPost($action, array &$messages, array &$errors, &$activeTab)
    {
        if ($action === 'reset_defaults') {
            $activeTab = 'settings';
            $defaultStates = HdComptaService::getDefaultAccountingStateIds();
            Configuration::updateValue(HdComptaService::CFG_DATE_FIELD, 'invoice_date');
            Configuration::updateValue(HdComptaService::CFG_REQUIRE_VALID, '1');
            Configuration::updateValue(HdComptaService::CFG_REQUIRE_LOGABLE, '1');
            Configuration::updateValue(HdComptaService::CFG_INCLUDED_STATES, implode(',', $defaultStates));
            Configuration::updateValue(HdComptaService::CFG_CSV_DELIMITER, ';');
            Configuration::updateValue(HdComptaService::CFG_DECIMAL_SEP, ',');
            Configuration::updateValue(HdComptaService::CFG_UTF8_BOM, '1');
            Configuration::updateValue(HdComptaService::CFG_AUDIT_COLUMNS, '0');
            $messages[] = 'Paramètres comptables réinitialisés aux valeurs recommandées (o.valid = 1 + statuts comptables logable = 1).';
            return;
        }

        if ($action === 'save_settings') {
            $activeTab = 'settings';

            $dateField = (string) Tools::getValue('cfg_date_field', 'invoice_date');
            if (!in_array($dateField, array('invoice_date', 'date_add'), true)) {
                $dateField = 'invoice_date';
            }

            $requireValid = (int) Tools::getValue('cfg_require_valid') === 1 ? '1' : '0';
            $requireLogable = (int) Tools::getValue('cfg_require_logable') === 1 ? '1' : '0';

            $delim = (string) Tools::getValue('cfg_csv_delimiter', ';');
            if (!in_array($delim, array(';', ','), true)) {
                $delim = ';';
            }

            $decSep = (string) Tools::getValue('cfg_decimal_sep', ',');
            if (!in_array($decSep, array(',', '.'), true)) {
                $decSep = ',';
            }

            $utf8Bom = (int) Tools::getValue('cfg_utf8_bom') === 1 ? '1' : '0';
            $auditCols = (int) Tools::getValue('cfg_audit_columns') === 1 ? '1' : '0';

            $selectedStates = Tools::getValue('cfg_included_states', array());
            $cleanStates = array();
            if (is_array($selectedStates)) {
                foreach ($selectedStates as $sid) {
                    $sid = (int) $sid;
                    if ($sid > 0) {
                        $cleanStates[] = $sid;
                    }
                }
            }
            $cleanStates = array_values(array_unique($cleanStates));

            if (empty($cleanStates)) {
                $errors[] = 'Merci de sélectionner au moins un statut de commande comptable.';
                return;
            }

            Configuration::updateValue(HdComptaService::CFG_DATE_FIELD, $dateField);
            Configuration::updateValue(HdComptaService::CFG_REQUIRE_VALID, $requireValid);
            Configuration::updateValue(HdComptaService::CFG_REQUIRE_LOGABLE, $requireLogable);
            Configuration::updateValue(HdComptaService::CFG_INCLUDED_STATES, implode(',', $cleanStates));
            Configuration::updateValue(HdComptaService::CFG_CSV_DELIMITER, $delim);
            Configuration::updateValue(HdComptaService::CFG_DECIMAL_SEP, $decSep);
            Configuration::updateValue(HdComptaService::CFG_UTF8_BOM, $utf8Bom);
            Configuration::updateValue(HdComptaService::CFG_AUDIT_COLUMNS, $auditCols);

            $messages[] = 'Paramètres comptables enregistrés avec succès.';
        }
    }

    /**
     * Stream requested CSV or ZIP export directly to browser.
     *
     * @param string $exportType orders | products_vat | payments | bundle_zip
     * @param string $dateFrom
     * @param string $dateTo
     * @param int    $idLang
     * @param array  $cfg
     * @param int    $idShop
     */
    private function handleExportDownload($exportType, $dateFrom, $dateTo, $idLang, array $cfg, $idShop)
    {
        $periodSlug = str_replace('-', '', $dateFrom) . '_' . str_replace('-', '', $dateTo);

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        if ($exportType === 'orders') {
            $data = HdComptaService::getOrdersExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
            $csv = HdComptaService::buildOrdersCsvString($data['rows'], $cfg);
            $filename = 'extraction-comptable-commandes_' . $periodSlug . '.csv';
            $this->sendDownload($csv, $filename, 'text/csv; charset=utf-8');
            return;
        }

        if ($exportType === 'products_vat') {
            $data = HdComptaService::getProductsByVatExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
            $csv = HdComptaService::buildProductsVatCsvString($data['rows'], $cfg);
            $filename = 'extraction-produits-tva_' . $periodSlug . '.csv';
            $this->sendDownload($csv, $filename, 'text/csv; charset=utf-8');
            return;
        }

        if ($exportType === 'payments') {
            $data = HdComptaService::getPaymentReconciliation($dateFrom, $dateTo, $cfg, $idShop);
            $csv = HdComptaService::buildPaymentsCsvString($data['rows'], $cfg);
            $filename = 'ventilation-paiements_' . $periodSlug . '.csv';
            $this->sendDownload($csv, $filename, 'text/csv; charset=utf-8');
            return;
        }

        if ($exportType === 'bundle_zip' && class_exists('ZipArchive')) {
            $ordersData = HdComptaService::getOrdersExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
            $productsData = HdComptaService::getProductsByVatExtraction($dateFrom, $dateTo, $idLang, $cfg, $idShop);
            $paymentsData = HdComptaService::getPaymentReconciliation($dateFrom, $dateTo, $cfg, $idShop);

            $tmpFile = tempnam(sys_get_temp_dir(), 'hdcompta_');
            $zip = new ZipArchive();
            if ($tmpFile !== false && $zip->open($tmpFile, ZipArchive::OVERWRITE) === true) {
                $zip->addFromString(
                    '01_extraction-comptable-commandes_' . $periodSlug . '.csv',
                    HdComptaService::buildOrdersCsvString($ordersData['rows'], $cfg)
                );
                $zip->addFromString(
                    '02_extraction-produits-tva_' . $periodSlug . '.csv',
                    HdComptaService::buildProductsVatCsvString($productsData['rows'], $cfg)
                );
                $zip->addFromString(
                    '03_ventilation-paiements_' . $periodSlug . '.csv',
                    HdComptaService::buildPaymentsCsvString($paymentsData['rows'], $cfg)
                );
                $zip->close();

                $content = @file_get_contents($tmpFile);
                @unlink($tmpFile);
                if ($content !== false) {
                    $this->sendDownload($content, 'dossier-comptable_' . $periodSlug . '.zip', 'application/zip');
                    return;
                }
            }
        }
    }

    /**
     * Send file headers and body.
     *
     * @param string $content
     * @param string $filename
     * @param string $contentType
     */
    private function sendDownload($content, $filename, $contentType)
    {
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo $content;
    }
}
