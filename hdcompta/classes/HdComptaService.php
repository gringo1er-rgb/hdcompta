<?php
/**
 * HDCompta — Service générique d'extraction comptable & TVA (Commandes + Produits par TVA).
 * Compatible PrestaShop 1.7.7 à 9.x.x (PHP 7.2 à 8.5+, Smarty 3/4/5, MySQL 5.7/8.x & MariaDB).
 * Filtrage comptable rigoureux : o.valid = 1, statuts comptables (logable / payés) et ventilation
 * exacte des règlements (ps_order_payment), indépendant de tout autre module.
 *
 * @author    Hervé D
 * @copyright Hervé D
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class HdComptaService
{
    const CFG_DATE_FIELD = 'HDCOMPTA_DATE_FIELD';
    const CFG_REQUIRE_VALID = 'HDCOMPTA_REQUIRE_VALID';
    const CFG_REQUIRE_LOGABLE = 'HDCOMPTA_REQUIRE_LOGABLE';
    const CFG_INCLUDED_STATES = 'HDCOMPTA_INCLUDED_STATES';
    const CFG_CSV_DELIMITER = 'HDCOMPTA_CSV_DELIMITER';
    const CFG_DECIMAL_SEP = 'HDCOMPTA_DECIMAL_SEP';
    const CFG_UTF8_BOM = 'HDCOMPTA_UTF8_BOM';
    const CFG_AUDIT_COLUMNS = 'HDCOMPTA_AUDIT_COLUMNS';

    /**
     * Format a monetary or rate value for French HTML display (Smarty 5 safe — no Smarty PHP modifiers needed).
     *
     * @param float  $value
     * @param string $thousandsSep
     * @return string
     */
    public static function formatDisplayNumber($value, $thousandsSep = ' ')
    {
        return number_format((float) $value, 2, ',', $thousandsSep);
    }

    /**
     * Build a URL safely appending query parameters whether $baseUrl already contains '?' or not
     * (handles both PrestaShop 1.7 legacy URLs and PrestaShop 8/9 Symfony routes).
     *
     * @param string $baseUrl
     * @param array  $params
     * @return string
     */
    public static function appendUrlParams($baseUrl, array $params)
    {
        if (empty($params)) {
            return (string) $baseUrl;
        }
        $sep = (strpos((string) $baseUrl, '?') === false) ? '?' : '&';
        return (string) $baseUrl . $sep . http_build_query($params);
    }

    /**
     * Split an admin URL into its base action path and associative array of existing query parameters
     * so GET filter forms preserve both legacy `token` and PS 8/9 Symfony `_token`.
     *
     * @param string $baseUrl
     * @return array{action: string, params: array<string, string>}
     */
    public static function splitUrlForForm($baseUrl)
    {
        $url = (string) $baseUrl;
        $qPos = strpos($url, '?');
        if ($qPos === false) {
            return array('action' => $url, 'params' => array());
        }

        $action = substr($url, 0, $qPos);
        $queryStr = substr($url, $qPos + 1);
        $parsed = array();
        parse_str($queryStr, $parsed);

        $flat = array();
        foreach ($parsed as $k => $v) {
            if (!is_array($v)) {
                $flat[(string) $k] = (string) $v;
            }
        }

        return array('action' => $action, 'params' => $flat);
    }

    /**
     * Return module configuration with generic accounting-safe defaults.
     *
     * @return array
     */
    public static function getConfig()
    {
        $dateField = (string) Configuration::get(self::CFG_DATE_FIELD);
        if (!in_array($dateField, array('invoice_date', 'date_add'), true)) {
            $dateField = 'invoice_date';
        }

        $requireValidRaw = Configuration::get(self::CFG_REQUIRE_VALID);
        $requireValid = ($requireValidRaw === false) ? true : ((int) $requireValidRaw === 1);

        $requireLogableRaw = Configuration::get(self::CFG_REQUIRE_LOGABLE);
        $requireLogable = ($requireLogableRaw === false) ? true : ((int) $requireLogableRaw === 1);

        $delimiter = (string) Configuration::get(self::CFG_CSV_DELIMITER);
        if (!in_array($delimiter, array(';', ','), true)) {
            $delimiter = ';';
        }

        $decimalSep = (string) Configuration::get(self::CFG_DECIMAL_SEP);
        if (!in_array($decimalSep, array(',', '.'), true)) {
            $decimalSep = ',';
        }

        $bomRaw = Configuration::get(self::CFG_UTF8_BOM);
        $utf8Bom = ($bomRaw === false) ? true : ((int) $bomRaw === 1);

        $auditRaw = Configuration::get(self::CFG_AUDIT_COLUMNS);
        $auditColumns = ($auditRaw !== false) && ((int) $auditRaw === 1);

        $statesRaw = Configuration::get(self::CFG_INCLUDED_STATES);
        $includedStates = array();
        if ($statesRaw !== false && trim((string) $statesRaw) !== '') {
            foreach (explode(',', (string) $statesRaw) as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $includedStates[] = $id;
                }
            }
            $includedStates = array_values(array_unique($includedStates));
        } else {
            $includedStates = self::getDefaultAccountingStateIds();
        }

        return array(
            'date_field' => $dateField,
            'require_valid' => $requireValid,
            'require_logable' => $requireLogable,
            'included_states' => $includedStates,
            'csv_delimiter' => $delimiter,
            'decimal_sep' => $decimalSep,
            'utf8_bom' => $utf8Bom,
            'audit_columns' => $auditColumns,
        );
    }

    /**
     * Return all non-deleted PrestaShop OrderStates with accounting metadata.
     *
     * @param int $idLang
     * @return array
     */
    public static function getAllOrderStates($idLang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT os.`id_order_state`, os.`color`, os.`paid`, os.`logable`, os.`invoice`,
                    COALESCE(osl.`name`, CONCAT(\'Statut #\', os.`id_order_state`)) AS `name`
             FROM `' . _DB_PREFIX_ . 'order_state` os
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl
                ON osl.`id_order_state` = os.`id_order_state` AND osl.`id_lang` = ' . (int) $idLang . '
             WHERE os.`deleted` = 0
             ORDER BY os.`id_order_state` ASC',
            true,
            false
        );

        if (!is_array($rows)) {
            return array();
        }

        $excludedByDefault = self::getExcludedDefaultStateIds();

        foreach ($rows as &$r) {
            $id = (int) $r['id_order_state'];
            $r['id_order_state'] = $id;
            $r['paid'] = (int) $r['paid'];
            $r['logable'] = (int) $r['logable'];
            $r['invoice'] = (int) $r['invoice'];
            $r['is_non_revenue'] = ($r['logable'] === 0 && $r['paid'] === 0);
            $r['is_accounting_default'] = !in_array($id, $excludedByDefault, true)
                && ($r['logable'] === 1 || $r['paid'] === 1);
        }
        unset($r);

        return $rows;
    }

    /**
     * Return standard PrestaShop OrderState IDs excluded by default in accounting exports.
     *
     * @return int[]
     */
    public static function getExcludedDefaultStateIds()
    {
        $ids = array(
            (int) Configuration::get('PS_OS_CANCELED'),
            (int) Configuration::get('PS_OS_ERROR'),
            (int) Configuration::get('PS_OS_REFUND'),
            (int) Configuration::get('PS_OS_OUTOFSTOCK_UNPAID'),
        );

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Return default accounting OrderState IDs (logable/paid, excluding canceled/error/refund/non-logable).
     *
     * @return int[]
     */
    public static function getDefaultAccountingStateIds()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT') ?: 1;
        $states = self::getAllOrderStates($idLang);
        $ids = array();
        foreach ($states as $s) {
            if (!empty($s['is_accounting_default'])) {
                $ids[] = (int) $s['id_order_state'];
            }
        }
        return $ids;
    }

    /**
     * Validate and normalize a YYYY-MM-DD date string.
     *
     * @param string $value
     * @param string $fallback
     * @return string
     */
    public static function sanitizeDate($value, $fallback)
    {
        $v = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $ts = strtotime($v);
            if ($ts !== false && date('Y-m-d', $ts) === $v) {
                return $v;
            }
        }
        return $fallback;
    }

    /**
     * Build quick period presets (previous month, current month, previous quarter, previous year, YTD).
     *
     * @param string|null $todayYmd
     * @return array
     */
    public static function getPeriodPresets($todayYmd = null)
    {
        $parsedTs = ($todayYmd !== null && $todayYmd !== '') ? strtotime((string) $todayYmd) : false;
        $now = ($parsedTs !== false) ? $parsedTs : time();
        $year = (int) date('Y', $now);
        $month = (int) date('n', $now);

        $prevMonthTs = strtotime('first day of last month', $now);
        $prevMonthStart = date('Y-m-01', $prevMonthTs !== false ? $prevMonthTs : $now);
        $prevMonthEnd = date('Y-m-t', $prevMonthTs !== false ? $prevMonthTs : $now);

        $curMonthStart = date('Y-m-01', $now);
        $curMonthEnd = date('Y-m-t', $now);

        $curQuarter = (int) ceil($month / 3);
        if ($curQuarter === 1) {
            $pqYear = $year - 1;
            $pqStartMonth = 10;
        } else {
            $pqYear = $year;
            $pqStartMonth = ($curQuarter - 2) * 3 + 1;
        }
        $pqStart = sprintf('%04d-%02d-01', $pqYear, $pqStartMonth);
        $pqEndTs = strtotime(sprintf('%04d-%02d-01', $pqYear, $pqStartMonth + 2));
        $pqEnd = date('Y-m-t', $pqEndTs !== false ? $pqEndTs : $now);

        $prevYearStart = ($year - 1) . '-01-01';
        $prevYearEnd = ($year - 1) . '-12-31';

        $curYearStart = $year . '-01-01';
        $curYearEnd = date('Y-m-d', $now);

        return array(
            'prev_month' => array(
                'label' => 'Mois précédent',
                'from' => $prevMonthStart,
                'to' => $prevMonthEnd,
            ),
            'cur_month' => array(
                'label' => 'Mois en cours',
                'from' => $curMonthStart,
                'to' => $curMonthEnd,
            ),
            'prev_quarter' => array(
                'label' => 'Trimestre précédent',
                'from' => $pqStart,
                'to' => $pqEnd,
            ),
            'prev_year' => array(
                'label' => 'Année ' . ($year - 1),
                'from' => $prevYearStart,
                'to' => $prevYearEnd,
            ),
            'cur_year' => array(
                'label' => 'Année ' . $year . ' (à date)',
                'from' => $curYearStart,
                'to' => $curYearEnd,
            ),
        );
    }

    /**
     * Build the canonical SQL WHERE clause shared by Orders extraction, Products-by-VAT extraction,
     * VAT summary, and Payment reconciliation — 100% generic PrestaShop accounting rules
     * (`o.valid = 1`, `os.logable = 1`, selected accounting statuses).
     *
     * @param string $dateFrom YYYY-MM-DD
     * @param string $dateTo   YYYY-MM-DD
     * @param array  $cfg
     * @param int    $idShop
     * @return string
     */
    public static function buildOrderWhereClause($dateFrom, $dateTo, array $cfg, $idShop = 0)
    {
        $conds = array();

        $dateCol = ($cfg['date_field'] === 'date_add') ? 'o.`date_add`' : 'o.`invoice_date`';
        $conds[] = $dateCol . ' IS NOT NULL';
        $conds[] = $dateCol . " >= '" . pSQL($dateFrom) . " 00:00:00'";
        $conds[] = $dateCol . " <= '" . pSQL($dateTo) . " 23:59:59'";
        if ($cfg['date_field'] === 'invoice_date') {
            $conds[] = "o.`invoice_date` >= '1970-01-01 00:00:00'";
        }

        // Core PrestaShop accounting validity check (excludes canceled, unpaid, and non-revenue orders)
        if (!empty($cfg['require_valid'])) {
            $conds[] = 'o.`valid` = 1';
        }

        // Only keep orders whose current OrderState is marked logable (accounting-eligible)
        if (!empty($cfg['require_logable'])) {
            $conds[] = 'os.`logable` = 1';
        }

        // Explicit accounting status list
        $stateIds = array();
        if (!empty($cfg['included_states']) && is_array($cfg['included_states'])) {
            foreach ($cfg['included_states'] as $sid) {
                $sid = (int) $sid;
                if ($sid > 0) {
                    $stateIds[] = $sid;
                }
            }
        }
        if (!empty($stateIds)) {
            $conds[] = 'o.`current_state` IN (' . implode(',', $stateIds) . ')';
        } else {
            $conds[] = '1 = 0';
        }

        if ((int) $idShop > 0) {
            $conds[] = 'o.`id_shop` = ' . (int) $idShop;
        }

        return implode(' AND ', $conds);
    }

    /**
     * FAMILY 1: Accounting extraction of orders over the selected date range.
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param int    $idLang
     * @param array  $cfg
     * @param int    $idShop
     * @return array{rows: array, totals: array}
     */
    public static function getOrdersExtraction($dateFrom, $dateTo, $idLang, array $cfg, $idShop = 0)
    {
        $where = self::buildOrderWhereClause($dateFrom, $dateTo, $cfg, $idShop);
        $orderCol = ($cfg['date_field'] === 'date_add') ? 'o.`date_add`' : 'o.`invoice_date`';

        $sql = 'SELECT
                    o.`id_order`,
                    o.`reference`,
                    o.`invoice_number`,
                    o.`invoice_date`,
                    o.`date_add`,
                    o.`current_state`,
                    o.`payment`,
                    o.`id_carrier`,
                    o.`total_paid_tax_incl`,
                    o.`total_paid_tax_excl`,
                    o.`total_paid_real`,
                    o.`total_shipping_tax_excl`,
                    o.`total_shipping_tax_incl`,
                    o.`total_discounts_tax_excl`,
                    o.`total_discounts_tax_incl`,
                    o.`total_products`,
                    o.`total_products_wt`,
                    o.`total_wrapping_tax_excl`,
                    o.`total_wrapping_tax_incl`,
                    COALESCE(osl.`name`, CONCAT(\'Statut #\', o.`current_state`)) AS `order_status`,
                    CASE
                        WHEN o.`id_carrier` = 0 OR c.`name` IS NULL OR c.`name` = \'\' OR c.`name` = \'0\' THEN \'Aucun\'
                        ELSE c.`name`
                    END AS `carrier_name`,
                    COALESCE(cl_del.`name`, cl_inv.`name`, \'\') AS `country_name`
                FROM `' . _DB_PREFIX_ . 'orders` o
                INNER JOIN `' . _DB_PREFIX_ . 'order_state` os
                    ON os.`id_order_state` = o.`current_state`
                LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl
                    ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'carrier` c
                    ON c.`id_carrier` = o.`id_carrier`
                LEFT JOIN `' . _DB_PREFIX_ . 'address` addr_del
                    ON addr_del.`id_address` = o.`id_address_delivery`
                LEFT JOIN `' . _DB_PREFIX_ . 'country_lang` cl_del
                    ON cl_del.`id_country` = addr_del.`id_country` AND cl_del.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'address` addr_inv
                    ON addr_inv.`id_address` = o.`id_address_invoice`
                LEFT JOIN `' . _DB_PREFIX_ . 'country_lang` cl_inv
                    ON cl_inv.`id_country` = addr_inv.`id_country` AND cl_inv.`id_lang` = ' . (int) $idLang . '
                WHERE ' . $where . '
                ORDER BY ' . $orderCol . ' ASC, o.`id_order` ASC';

        $rawRows = Db::getInstance()->executeS($sql, true, false);
        if (!is_array($rawRows)) {
            $rawRows = array();
        }

        $paymentsByRef = self::loadOrderPaymentsByReference($rawRows);

        return self::formatOrdersRows($rawRows, $paymentsByRef);
    }

    /**
     * Pure computation helper: transform raw order rows into accounting extraction rows & totals.
     * Pre-formats all display strings so Smarty 5 (PrestaShop 9) requires zero PHP modifiers.
     *
     * @param array $rawRows
     * @param array $paymentsByRef
     * @return array{rows: array, totals: array}
     */
    public static function formatOrdersRows(array $rawRows, array $paymentsByRef = array())
    {
        $rows = array();
        $totals = array(
            'order_count' => 0,
            'amount_before_discount' => 0.0,
            'amount_paid' => 0.0,
            'shipping_ht' => 0.0,
            'shipping_tva' => 0.0,
            'discount_ht' => 0.0,
            'discount_tva' => 0.0,
            'products_ht' => 0.0,
            'products_tva' => 0.0,
            'total_tva' => 0.0,
            'total_ht_net' => 0.0,
            'multi_payment_count' => 0,
        );

        foreach ($rawRows as $r) {
            $invDateRaw = isset($r['invoice_date']) ? (string) $r['invoice_date'] : '';
            $useDateRaw = ($invDateRaw !== '' && strpos($invDateRaw, '0000-00-00') !== 0)
                ? $invDateRaw
                : (isset($r['date_add']) ? (string) $r['date_add'] : '');
            $ts = $useDateRaw !== '' ? strtotime($useDateRaw) : false;
            $invoiceDateFr = ($ts !== false) ? date('d/m/Y', $ts) : '';

            $totalPaidTtc = round((float) $r['total_paid_tax_incl'], 2);
            $discTtc = round((float) $r['total_discounts_tax_incl'], 2);
            $discHt = round((float) $r['total_discounts_tax_excl'], 2);
            $discTva = round($discTtc - $discHt, 2);

            $shipHt = round((float) $r['total_shipping_tax_excl'], 2);
            $shipTtc = round((float) $r['total_shipping_tax_incl'], 2);
            $shipTva = round($shipTtc - $shipHt, 2);

            $prodHt = round((float) $r['total_products'], 2);
            $prodTtc = round((float) $r['total_products_wt'], 2);
            $prodTva = round($prodTtc - $prodHt, 2);

            $wrapHt = isset($r['total_wrapping_tax_excl']) ? round((float) $r['total_wrapping_tax_excl'], 2) : 0.0;
            $wrapTtc = isset($r['total_wrapping_tax_incl']) ? round((float) $r['total_wrapping_tax_incl'], 2) : 0.0;
            $wrapTva = round($wrapTtc - $wrapHt, 2);

            $amountBeforeDiscount = round($totalPaidTtc + $discTtc, 2);
            $totalTva = round($shipTva + $prodTva + $wrapTva - $discTva, 2);

            $ref = isset($r['reference']) ? (string) $r['reference'] : '';
            $payLines = isset($paymentsByRef[$ref]) ? $paymentsByRef[$ref] : array();
            $isMultiPayment = count($payLines) > 1;
            $payBreakdownParts = array();
            foreach ($payLines as $pl) {
                $payBreakdownParts[] = (string) $pl['payment_method'] . ': ' . number_format((float) $pl['amount'], 2, ',', '') . ' EUR';
            }
            $payBreakdown = implode(' | ', $payBreakdownParts);

            if ($isMultiPayment) {
                $totals['multi_payment_count']++;
            }

            $rows[] = array(
                'id_order' => (int) $r['id_order'],
                'reference' => $ref,
                'invoice_number' => isset($r['invoice_number']) ? (int) $r['invoice_number'] : 0,
                'invoice_date_fr' => $invoiceDateFr,
                'order_status' => (string) $r['order_status'],
                'payment_method' => (string) $r['payment'],
                'carrier_name' => (string) $r['carrier_name'],
                'amount_before_discount' => $amountBeforeDiscount,
                'amount_before_discount_fmt' => self::formatDisplayNumber($amountBeforeDiscount, ''),
                'amount_paid' => $totalPaidTtc,
                'amount_paid_fmt' => self::formatDisplayNumber($totalPaidTtc, ''),
                'shipping_ht' => $shipHt,
                'shipping_ht_fmt' => self::formatDisplayNumber($shipHt, ''),
                'shipping_tva' => $shipTva,
                'shipping_tva_fmt' => self::formatDisplayNumber($shipTva, ''),
                'discount_ht' => $discHt,
                'discount_ht_fmt' => self::formatDisplayNumber($discHt, ''),
                'discount_tva' => $discTva,
                'discount_tva_fmt' => self::formatDisplayNumber($discTva, ''),
                'products_ht' => $prodHt,
                'products_ht_fmt' => self::formatDisplayNumber($prodHt, ''),
                'products_tva' => $prodTva,
                'products_tva_fmt' => self::formatDisplayNumber($prodTva, ''),
                'total_tva' => $totalTva,
                'total_tva_fmt' => self::formatDisplayNumber($totalTva, ''),
                'country_name' => (string) $r['country_name'],
                'is_multi_payment' => $isMultiPayment,
                'payment_breakdown' => $payBreakdown,
            );

            $totals['order_count']++;
            $totals['amount_before_discount'] += $amountBeforeDiscount;
            $totals['amount_paid'] += $totalPaidTtc;
            $totals['shipping_ht'] += $shipHt;
            $totals['shipping_tva'] += $shipTva;
            $totals['discount_ht'] += $discHt;
            $totals['discount_tva'] += $discTva;
            $totals['products_ht'] += $prodHt;
            $totals['products_tva'] += $prodTva;
            $totals['total_tva'] += $totalTva;
            $totals['total_ht_net'] += ($prodHt + $shipHt + $wrapHt - $discHt);
        }

        $floatKeys = array(
            'amount_before_discount', 'amount_paid', 'shipping_ht', 'shipping_tva',
            'discount_ht', 'discount_tva', 'products_ht', 'products_tva', 'total_tva', 'total_ht_net',
        );
        foreach ($floatKeys as $fk) {
            $totals[$fk] = round((float) $totals[$fk], 2);
            $totals[$fk . '_fmt'] = self::formatDisplayNumber($totals[$fk], ' ');
        }

        return array(
            'rows' => $rows,
            'totals' => $totals,
        );
    }

    /**
     * FAMILY 2: Extraction of products grouped by product name, VAT rate, and unit HT price before discount.
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param int    $idLang
     * @param array  $cfg
     * @param int    $idShop
     * @return array{rows: array, by_rate: array, totals: array}
     */
    public static function getProductsByVatExtraction($dateFrom, $dateTo, $idLang, array $cfg, $idShop = 0)
    {
        $where = self::buildOrderWhereClause($dateFrom, $dateTo, $cfg, $idShop);

        $sql = 'SELECT
                    od.`id_order_detail`,
                    od.`id_order`,
                    od.`product_id`,
                    od.`product_name`,
                    od.`product_quantity`,
                    od.`original_product_price`,
                    od.`unit_price_tax_excl`,
                    od.`unit_price_tax_incl`,
                    od.`total_price_tax_excl`,
                    od.`total_price_tax_incl`,
                    od.`reduction_percent`,
                    od.`reduction_amount`,
                    od.`tax_rate` AS `od_tax_rate`,
                    tax_agg.`tax_rate` AS `agg_tax_rate`,
                    o.`total_products` AS `order_total_products`,
                    o.`total_products_wt` AS `order_total_products_wt`,
                    o.`total_discounts_tax_excl` AS `order_total_discounts_tax_excl`,
                    o.`total_discounts_tax_incl` AS `order_total_discounts_tax_incl`
                FROM `' . _DB_PREFIX_ . 'order_detail` od
                INNER JOIN `' . _DB_PREFIX_ . 'orders` o
                    ON o.`id_order` = od.`id_order`
                INNER JOIN `' . _DB_PREFIX_ . 'order_state` os
                    ON os.`id_order_state` = o.`current_state`
                LEFT JOIN (
                    SELECT odt.`id_order_detail`, SUM(t.`rate`) AS `tax_rate`
                    FROM `' . _DB_PREFIX_ . 'order_detail_tax` odt
                    INNER JOIN `' . _DB_PREFIX_ . 'tax` t ON t.`id_tax` = odt.`id_tax`
                    GROUP BY odt.`id_order_detail`
                ) tax_agg
                    ON tax_agg.`id_order_detail` = od.`id_order_detail`
                WHERE ' . $where . '
                ORDER BY od.`product_name` ASC, od.`id_order_detail` ASC';

        $lines = Db::getInstance()->executeS($sql, true, false);
        if (!is_array($lines)) {
            $lines = array();
        }

        return self::aggregateProductsByVat($lines);
    }

    /**
     * Pure computation helper: aggregate order detail lines by (product_name, tax_rate, rounded unit HT before discount).
     *
     * @param array $lines
     * @return array{rows: array, by_rate: array, totals: array}
     */
    public static function aggregateProductsByVat(array $lines)
    {
        $groups = array();

        foreach ($lines as $line) {
            $qty = (int) $line['product_quantity'];
            if ($qty <= 0) {
                continue;
            }

            $productName = (string) $line['product_name'];
            $lineHtAfterProd = (float) $line['total_price_tax_excl'];
            $lineTtcAfterProd = (float) $line['total_price_tax_incl'];
            $lineTvaAfterProd = $lineTtcAfterProd - $lineHtAfterProd;

            // Resolve true VAT rate: ps_order_detail_tax -> ps_order_detail.tax_rate -> inferred from TTC/HT
            $taxRate = 0.0;
            if (isset($line['agg_tax_rate']) && $line['agg_tax_rate'] !== null && (float) $line['agg_tax_rate'] > 0.0) {
                $taxRate = round((float) $line['agg_tax_rate'], 2);
            } elseif (isset($line['od_tax_rate']) && (float) $line['od_tax_rate'] > 0.0) {
                $taxRate = round((float) $line['od_tax_rate'], 2);
            } elseif ($lineHtAfterProd > 0.0 && ($lineTtcAfterProd - $lineHtAfterProd) > 0.004) {
                $taxRate = round((($lineTtcAfterProd / $lineHtAfterProd) - 1.0) * 100.0, 2);
            }

            $origUnitHt = (float) $line['original_product_price'];
            $unitHt = (float) $line['unit_price_tax_excl'];
            if ($origUnitHt <= 0.0 && $unitHt > 0.0) {
                $origUnitHt = $unitHt;
            }

            $unitHtRounded = round($origUnitHt, 2);
            $origLineHt = $origUnitHt * $qty;
            $origLineTva = $origLineHt * ($taxRate / 100.0);

            // 1. Product-level catalog/specific-price reduction (ignore sub-cent HT rounding drift)
            $hasProdDiscount = ((float) $line['reduction_percent'] > 0.0)
                || ((float) $line['reduction_amount'] > 0.0)
                || (($origUnitHt - $unitHt) > 0.009);
            $prodDiscHt = $hasProdDiscount ? max(0.0, $origLineHt - $lineHtAfterProd) : 0.0;
            $prodDiscTva = $prodDiscHt * ($taxRate / 100.0);

            // 2. Order-level CartRule discount allocated proportionally
            $orderDiscHt = 0.0;
            $orderDiscTva = 0.0;
            $ordTotalDiscHt = (float) $line['order_total_discounts_tax_excl'];
            $ordTotalDiscTtc = (float) $line['order_total_discounts_tax_incl'];
            $ordTotalDiscTva = max(0.0, $ordTotalDiscTtc - $ordTotalDiscHt);
            $ordTotalProdHt = (float) $line['order_total_products'];
            $ordTotalProdTva = max(0.0, (float) $line['order_total_products_wt'] - $ordTotalProdHt);

            if ($ordTotalDiscHt > 0.0 && $ordTotalProdHt > 0.0 && $lineHtAfterProd > 0.0) {
                $htShare = $lineHtAfterProd / $ordTotalProdHt;
                $orderDiscHt = min($lineHtAfterProd, $ordTotalDiscHt * $htShare);
            }
            if ($ordTotalDiscTva > 0.0 && $ordTotalProdTva > 0.0 && $lineTvaAfterProd > 0.0) {
                $tvaShare = $lineTvaAfterProd / $ordTotalProdTva;
                $orderDiscTva = min($lineTvaAfterProd, $ordTotalDiscTva * $tvaShare);
            }

            $key = $productName . '|' . number_format($taxRate, 2, '.', '') . '|' . number_format($unitHtRounded, 2, '.', '');
            if (!isset($groups[$key])) {
                $groups[$key] = array(
                    'product_name' => $productName,
                    'tax_rate' => $taxRate,
                    'tax_rate_key' => number_format($taxRate, 2, '.', ''),
                    'tax_rate_fmt' => self::formatDisplayNumber($taxRate, ''),
                    'total_qty' => 0,
                    'unit_price_ht_before' => $unitHtRounded,
                    'unit_price_ht_before_fmt' => self::formatDisplayNumber($unitHtRounded, ''),
                    'total_reduction_ht' => 0.0,
                    'total_reduction_tva' => 0.0,
                    'total_ht_before' => 0.0,
                    'total_ht_after' => 0.0,
                    'total_tva_before' => 0.0,
                    'total_tva_after' => 0.0,
                );
            }

            $groups[$key]['total_qty'] += $qty;
            $groups[$key]['total_reduction_ht'] += ($prodDiscHt + $orderDiscHt);
            $groups[$key]['total_reduction_tva'] += ($prodDiscTva + $orderDiscTva);
            $groups[$key]['total_ht_before'] += $origLineHt;
            $groups[$key]['total_ht_after'] += ($lineHtAfterProd - $orderDiscHt);
            $groups[$key]['total_tva_before'] += $origLineTva;
            $groups[$key]['total_tva_after'] += ($lineTvaAfterProd - $orderDiscTva);
        }

        $rows = array_values($groups);
        usort($rows, function ($a, $b) {
            $cmp = strcasecmp($a['product_name'], $b['product_name']);
            if ($cmp !== 0) {
                return $cmp;
            }
            if ($a['tax_rate'] != $b['tax_rate']) {
                return ($a['tax_rate'] < $b['tax_rate']) ? -1 : 1;
            }
            if ($a['unit_price_ht_before'] != $b['unit_price_ht_before']) {
                return ($a['unit_price_ht_before'] < $b['unit_price_ht_before']) ? -1 : 1;
            }
            return 0;
        });

        $byRate = array();
        $totals = array(
            'line_count' => 0,
            'total_qty' => 0,
            'total_reduction_ht' => 0.0,
            'total_reduction_tva' => 0.0,
            'total_ht_before' => 0.0,
            'total_ht_after' => 0.0,
            'total_tva_before' => 0.0,
            'total_tva_after' => 0.0,
            'total_ttc_after' => 0.0,
        );

        foreach ($rows as &$r) {
            $r['total_reduction_ht'] = round($r['total_reduction_ht'], 2);
            $r['total_reduction_tva'] = round($r['total_reduction_tva'], 2);
            $r['total_ht_before'] = round($r['total_ht_before'], 2);
            $r['total_ht_after'] = round($r['total_ht_after'], 2);
            $r['total_tva_before'] = round($r['total_tva_before'], 2);
            $r['total_tva_after'] = round($r['total_tva_after'], 2);

            $r['total_reduction_ht_fmt'] = self::formatDisplayNumber($r['total_reduction_ht'], '');
            $r['total_reduction_tva_fmt'] = self::formatDisplayNumber($r['total_reduction_tva'], '');
            $r['total_ht_before_fmt'] = self::formatDisplayNumber($r['total_ht_before'], '');
            $r['total_ht_after_fmt'] = self::formatDisplayNumber($r['total_ht_after'], '');
            $r['total_tva_before_fmt'] = self::formatDisplayNumber($r['total_tva_before'], '');
            $r['total_tva_after_fmt'] = self::formatDisplayNumber($r['total_tva_after'], '');

            $rateKey = $r['tax_rate_key'];
            if (!isset($byRate[$rateKey])) {
                $byRate[$rateKey] = array(
                    'tax_rate' => $r['tax_rate'],
                    'tax_rate_key' => $rateKey,
                    'tax_rate_fmt' => self::formatDisplayNumber($r['tax_rate'], ''),
                    'line_count' => 0,
                    'total_qty' => 0,
                    'total_reduction_ht' => 0.0,
                    'total_reduction_tva' => 0.0,
                    'total_ht_before' => 0.0,
                    'total_ht_after' => 0.0,
                    'total_tva_before' => 0.0,
                    'total_tva_after' => 0.0,
                    'total_ttc_after' => 0.0,
                );
            }

            $byRate[$rateKey]['line_count']++;
            $byRate[$rateKey]['total_qty'] += $r['total_qty'];
            $byRate[$rateKey]['total_reduction_ht'] += $r['total_reduction_ht'];
            $byRate[$rateKey]['total_reduction_tva'] += $r['total_reduction_tva'];
            $byRate[$rateKey]['total_ht_before'] += $r['total_ht_before'];
            $byRate[$rateKey]['total_ht_after'] += $r['total_ht_after'];
            $byRate[$rateKey]['total_tva_before'] += $r['total_tva_before'];
            $byRate[$rateKey]['total_tva_after'] += $r['total_tva_after'];
            $byRate[$rateKey]['total_ttc_after'] += ($r['total_ht_after'] + $r['total_tva_after']);

            $totals['line_count']++;
            $totals['total_qty'] += $r['total_qty'];
            $totals['total_reduction_ht'] += $r['total_reduction_ht'];
            $totals['total_reduction_tva'] += $r['total_reduction_tva'];
            $totals['total_ht_before'] += $r['total_ht_before'];
            $totals['total_ht_after'] += $r['total_ht_after'];
            $totals['total_tva_before'] += $r['total_tva_before'];
            $totals['total_tva_after'] += $r['total_tva_after'];
            $totals['total_ttc_after'] += ($r['total_ht_after'] + $r['total_tva_after']);
        }
        unset($r);

        uasort($byRate, function ($a, $b) {
            if ($a['tax_rate'] == $b['tax_rate']) {
                return 0;
            }
            return ($a['tax_rate'] > $b['tax_rate']) ? -1 : 1;
        });

        $rateFloatKeys = array(
            'total_reduction_ht', 'total_reduction_tva', 'total_ht_before',
            'total_ht_after', 'total_tva_before', 'total_tva_after', 'total_ttc_after',
        );
        foreach ($byRate as &$br) {
            foreach ($rateFloatKeys as $fk) {
                $br[$fk] = round((float) $br[$fk], 2);
                $br[$fk . '_fmt'] = self::formatDisplayNumber($br[$fk], ' ');
            }
        }
        unset($br);

        foreach ($rateFloatKeys as $fk) {
            $totals[$fk] = round((float) $totals[$fk], 2);
            $totals[$fk . '_fmt'] = self::formatDisplayNumber($totals[$fk], ' ');
        }

        return array(
            'rows' => $rows,
            'by_rate' => array_values($byRate),
            'totals' => $totals,
        );
    }

    /**
     * Load ps_order_payment rows grouped by order_reference for a set of orders.
     *
     * @param array $orderRows
     * @return array<string, array>
     */
    private static function loadOrderPaymentsByReference(array $orderRows)
    {
        $refs = array();
        foreach ($orderRows as $r) {
            $ref = isset($r['reference']) ? trim((string) $r['reference']) : '';
            if ($ref !== '') {
                $refs[$ref] = "'" . pSQL($ref) . "'";
            }
        }
        if (empty($refs)) {
            return array();
        }

        $sql = 'SELECT `order_reference`, `payment_method`, `amount`, `transaction_id`, `date_add`
                FROM `' . _DB_PREFIX_ . 'order_payment`
                WHERE `order_reference` IN (' . implode(',', array_values($refs)) . ')
                ORDER BY `id_order_payment` ASC';
        $rows = Db::getInstance()->executeS($sql, true, false);

        $map = array();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $ref = (string) $row['order_reference'];
                if (!isset($map[$ref])) {
                    $map[$ref] = array();
                }
                $map[$ref][] = $row;
            }
        }
        return $map;
    }

    /**
     * Generic payment method reconciliation using ps_order_payment (accurately splits any
     * multi-payment order into its individual payment methods).
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param array  $cfg
     * @param int    $idShop
     * @return array{rows: array, total_amount: float, total_amount_fmt: string, total_count: int}
     */
    public static function getPaymentReconciliation($dateFrom, $dateTo, array $cfg, $idShop = 0)
    {
        $where = self::buildOrderWhereClause($dateFrom, $dateTo, $cfg, $idShop);

        $orders = Db::getInstance()->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`payment`, o.`total_paid_tax_incl`
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'order_state` os
                ON os.`id_order_state` = o.`current_state`
             WHERE ' . $where,
            true,
            false
        );

        if (!is_array($orders) || empty($orders)) {
            return array(
                'rows' => array(),
                'total_amount' => 0.0,
                'total_amount_fmt' => '0,00',
                'total_count' => 0,
            );
        }

        $paymentsByRef = self::loadOrderPaymentsByReference($orders);

        return self::aggregatePaymentReconciliation($orders, $paymentsByRef);
    }

    /**
     * Normalize payment method labels cleanly for bank reconciliation grouping.
     *
     * @param string $rawMethod
     * @return string
     */
    public static function normalizePaymentMethodLabel($rawMethod)
    {
        $m = trim((string) $rawMethod);
        if ($m === '') {
            return 'Non renseigné';
        }
        // Strip trailing per-order reference suffixes like "(complément cmd #123)" or individual card codes
        if (stripos($m, 'Carte cadeau (') === 0 && stripos($m, '+') === false) {
            return 'Carte cadeau';
        }
        $cleaned = preg_replace('/\s*\(compl[eé]ment\s+cmd\s*#\d+\)\s*$/iu', '', $m);
        return trim((string) $cleaned);
    }

    /**
     * Pure computation helper: aggregate real payments across included orders.
     *
     * @param array $orders
     * @param array $paymentsByRef
     * @return array{rows: array, total_amount: float, total_amount_fmt: string, total_count: int}
     */
    public static function aggregatePaymentReconciliation(array $orders, array $paymentsByRef)
    {
        $buckets = array();
        $totalAmount = 0.0;
        $totalCount = 0;

        foreach ($orders as $o) {
            $ref = isset($o['reference']) ? (string) $o['reference'] : '';
            $orderTotal = round((float) $o['total_paid_tax_incl'], 2);
            $lines = isset($paymentsByRef[$ref]) ? $paymentsByRef[$ref] : array();

            if (!empty($lines)) {
                $sumLines = 0.0;
                foreach ($lines as $pl) {
                    $sumLines += (float) $pl['amount'];
                }
                if (abs(round($sumLines, 2) - $orderTotal) <= 0.05) {
                    foreach ($lines as $pl) {
                        $label = self::normalizePaymentMethodLabel((string) $pl['payment_method']);
                        $amt = round((float) $pl['amount'], 2);
                        if (!isset($buckets[$label])) {
                            $buckets[$label] = array('method' => $label, 'count' => 0, 'amount' => 0.0);
                        }
                        $buckets[$label]['count']++;
                        $buckets[$label]['amount'] += $amt;
                        $totalAmount += $amt;
                        $totalCount++;
                    }
                    continue;
                }
            }

            $label = self::normalizePaymentMethodLabel((string) $o['payment']);
            if (!isset($buckets[$label])) {
                $buckets[$label] = array('method' => $label, 'count' => 0, 'amount' => 0.0);
            }
            $buckets[$label]['count']++;
            $buckets[$label]['amount'] += $orderTotal;
            $totalAmount += $orderTotal;
            $totalCount++;
        }

        $rows = array_values($buckets);
        foreach ($rows as &$r) {
            $r['amount'] = round($r['amount'], 2);
            $r['amount_fmt'] = self::formatDisplayNumber($r['amount'], ' ');
        }
        unset($r);

        usort($rows, function ($a, $b) {
            if ($a['amount'] == $b['amount']) {
                return strcasecmp($a['method'], $b['method']);
            }
            return ($a['amount'] > $b['amount']) ? -1 : 1;
        });

        $totalRounded = round($totalAmount, 2);

        return array(
            'rows' => $rows,
            'total_amount' => $totalRounded,
            'total_amount_fmt' => self::formatDisplayNumber($totalRounded, ' '),
            'total_count' => $totalCount,
        );
    }

    /**
     * Generic audit summary: count and list orders in the selected date range excluded by
     * accounting rules (`o.valid = 0`, `os.logable = 0`, or unchecked OrderStates such as
     * canceled, refunded, payment error, awaiting payment, or non-revenue technical orders).
     *
     * @param string $dateFrom
     * @param string $dateTo
     * @param int    $idLang
     * @param array  $cfg
     * @param int    $idShop
     * @return array{by_status: array, total_excluded: float, total_excluded_fmt: string, count: int}
     */
    public static function getExcludedOrdersSummary($dateFrom, $dateTo, $idLang, array $cfg, $idShop = 0)
    {
        $shopSql = ((int) $idShop > 0) ? (' AND o.`id_shop` = ' . (int) $idShop) : '';
        $dateCol = ($cfg['date_field'] === 'date_add') ? 'o.`date_add`' : 'o.`invoice_date`';
        $dateCond = $dateCol . " IS NOT NULL AND " . $dateCol . " >= '" . pSQL($dateFrom) . " 00:00:00' AND " . $dateCol . " <= '" . pSQL($dateTo) . " 23:59:59'";
        if ($cfg['date_field'] === 'invoice_date') {
            // Also inspect date_add for excluded orders without invoice_date (e.g. canceled or non-invoice states)
            $dateCond = "((" . $dateCond . " AND o.`invoice_date` >= '1970-01-01 00:00:00')"
                . " OR ((o.`invoice_date` IS NULL OR o.`invoice_date` < '1970-01-01 00:00:00')"
                . " AND o.`date_add` >= '" . pSQL($dateFrom) . " 00:00:00' AND o.`date_add` <= '" . pSQL($dateTo) . " 23:59:59'))";
        }

        $exclReasons = array();
        if (!empty($cfg['require_valid'])) {
            $exclReasons[] = 'o.`valid` = 0';
        }
        if (!empty($cfg['require_logable'])) {
            $exclReasons[] = 'os.`logable` = 0';
        }
        $stateIds = array();
        if (!empty($cfg['included_states']) && is_array($cfg['included_states'])) {
            foreach ($cfg['included_states'] as $sid) {
                $sid = (int) $sid;
                if ($sid > 0) {
                    $stateIds[] = $sid;
                }
            }
        }
        if (!empty($stateIds)) {
            $exclReasons[] = 'o.`current_state` NOT IN (' . implode(',', $stateIds) . ')';
        } else {
            $exclReasons[] = '1 = 1';
        }

        if (empty($exclReasons)) {
            return array(
                'by_status' => array(),
                'total_excluded' => 0.0,
                'total_excluded_fmt' => '0,00',
                'count' => 0,
            );
        }

        $sql = 'SELECT
                    o.`current_state`,
                    o.`valid`,
                    os.`logable`,
                    COALESCE(osl.`name`, CONCAT(\'Statut #\', o.`current_state`)) AS `order_status`,
                    COUNT(*) AS `order_count`,
                    COALESCE(SUM(o.`total_paid_tax_incl`), 0) AS `total_amount`
                FROM `' . _DB_PREFIX_ . 'orders` o
                INNER JOIN `' . _DB_PREFIX_ . 'order_state` os
                    ON os.`id_order_state` = o.`current_state`
                LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl
                    ON osl.`id_order_state` = o.`current_state` AND osl.`id_lang` = ' . (int) $idLang . '
                WHERE ' . $dateCond . '
                  AND (' . implode(' OR ', $exclReasons) . ')' . $shopSql . '
                GROUP BY o.`current_state`, o.`valid`, os.`logable`, osl.`name`
                ORDER BY `order_count` DESC, o.`current_state` ASC';

        $rows = Db::getInstance()->executeS($sql, true, false);
        if (!is_array($rows)) {
            $rows = array();
        }

        $count = 0;
        $total = 0.0;
        foreach ($rows as &$r) {
            $r['order_count'] = (int) $r['order_count'];
            $r['valid'] = (int) $r['valid'];
            $r['logable'] = (int) $r['logable'];
            $r['total_amount'] = round((float) $r['total_amount'], 2);
            $r['total_amount_fmt'] = self::formatDisplayNumber($r['total_amount'], ' ');
            $count += $r['order_count'];
            $total += $r['total_amount'];
        }
        unset($r);

        $totalRounded = round($total, 2);

        return array(
            'by_status' => $rows,
            'total_excluded' => $totalRounded,
            'total_excluded_fmt' => self::formatDisplayNumber($totalRounded, ' '),
            'count' => $count,
        );
    }

    /**
     * Format a decimal number for CSV output.
     *
     * @param float  $value
     * @param string $decimalSep
     * @return string
     */
    public static function formatCsvNumber($value, $decimalSep = ',')
    {
        return number_format((float) $value, 2, $decimalSep, '');
    }

    /**
     * Write one RFC-4180 CSV line cleanly across PHP 7.2 → 8.5+ (zero deprecation in PHP 8.4 / 8.5).
     *
     * @param resource $fp
     * @param array    $fields
     * @param string   $delimiter
     */
    private static function writeCsvLine($fp, array $fields, $delimiter)
    {
        $escapeChar = (PHP_VERSION_ID >= 70400) ? '' : '\\';
        fputcsv($fp, $fields, $delimiter, '"', $escapeChar);
    }

    /**
     * Build Orders CSV content as a string (exact 14-column accounting schema).
     *
     * @param array $rows
     * @param array $cfg
     * @return string
     */
    public static function buildOrdersCsvString(array $rows, array $cfg)
    {
        $delim = $cfg['csv_delimiter'];
        $dec = $cfg['decimal_sep'];
        $withAudit = !empty($cfg['audit_columns']);

        $headers = array(
            'Date de facture',
            'Statut de la commande',
            'Methode de paiement',
            'Nom du transporteur',
            'Montant avant remise',
            'Montant reellement paye',
            'Montant frais de port HT',
            'TVA frais de port',
            'Montant remise HT',
            'TVA de la remise',
            'Montant total produits HT',
            'TVA des produits',
            'Montant total TVA commande',
            'Pays',
        );

        if ($withAudit) {
            $headers[] = 'ID Commande';
            $headers[] = 'Reference';
            $headers[] = 'Numero facture';
            $headers[] = 'Ventilation paiements';
        }

        $fp = fopen('php://temp', 'r+');
        if (!empty($cfg['utf8_bom'])) {
            fwrite($fp, "\xEF\xBB\xBF");
        }
        self::writeCsvLine($fp, $headers, $delim);

        foreach ($rows as $r) {
            $line = array(
                $r['invoice_date_fr'],
                $r['order_status'],
                $r['payment_method'],
                $r['carrier_name'],
                self::formatCsvNumber($r['amount_before_discount'], $dec),
                self::formatCsvNumber($r['amount_paid'], $dec),
                self::formatCsvNumber($r['shipping_ht'], $dec),
                self::formatCsvNumber($r['shipping_tva'], $dec),
                self::formatCsvNumber($r['discount_ht'], $dec),
                self::formatCsvNumber($r['discount_tva'], $dec),
                self::formatCsvNumber($r['products_ht'], $dec),
                self::formatCsvNumber($r['products_tva'], $dec),
                self::formatCsvNumber($r['total_tva'], $dec),
                $r['country_name'],
            );
            if ($withAudit) {
                $line[] = (string) $r['id_order'];
                $line[] = $r['reference'];
                $line[] = $r['invoice_number'] > 0 ? (string) $r['invoice_number'] : '';
                $line[] = $r['payment_breakdown'];
            }
            self::writeCsvLine($fp, $line, $delim);
        }

        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);

        return (string) $content;
    }

    /**
     * Build Products-by-VAT CSV content as a string (exact 10-column accounting schema).
     *
     * @param array $rows
     * @param array $cfg
     * @return string
     */
    public static function buildProductsVatCsvString(array $rows, array $cfg)
    {
        $delim = $cfg['csv_delimiter'];
        $dec = $cfg['decimal_sep'];

        $headers = array(
            'Nom du produit',
            'Taux de TVA (%)',
            'Quantite totale',
            'Prix unitaire HT (avant remise)',
            'Total reduction HT',
            'TVA totale de la reduction',
            'Total produit HT (avant reduction)',
            'Total produit HT (avec reduction)',
            'TVA totale produit (avant reduction)',
            'TVA totale produit (apres réduction)',
        );

        $fp = fopen('php://temp', 'r+');
        if (!empty($cfg['utf8_bom'])) {
            fwrite($fp, "\xEF\xBB\xBF");
        }
        self::writeCsvLine($fp, $headers, $delim);

        foreach ($rows as $r) {
            self::writeCsvLine($fp, array(
                $r['product_name'],
                self::formatCsvNumber($r['tax_rate'], $dec),
                (string) (int) $r['total_qty'],
                self::formatCsvNumber($r['unit_price_ht_before'], $dec),
                self::formatCsvNumber($r['total_reduction_ht'], $dec),
                self::formatCsvNumber($r['total_reduction_tva'], $dec),
                self::formatCsvNumber($r['total_ht_before'], $dec),
                self::formatCsvNumber($r['total_ht_after'], $dec),
                self::formatCsvNumber($r['total_tva_before'], $dec),
                self::formatCsvNumber($r['total_tva_after'], $dec),
            ), $delim);
        }

        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);

        return (string) $content;
    }

    /**
     * Build Payment Reconciliation CSV content.
     *
     * @param array $rows
     * @param array $cfg
     * @return string
     */
    public static function buildPaymentsCsvString(array $rows, array $cfg)
    {
        $delim = $cfg['csv_delimiter'];
        $dec = $cfg['decimal_sep'];

        $headers = array(
            'Moyen de paiement (ventile)',
            'Nombre de reglements',
            'Montant total TTC (EUR)',
        );

        $fp = fopen('php://temp', 'r+');
        if (!empty($cfg['utf8_bom'])) {
            fwrite($fp, "\xEF\xBB\xBF");
        }
        self::writeCsvLine($fp, $headers, $delim);

        foreach ($rows as $r) {
            self::writeCsvLine($fp, array(
                $r['method'],
                (string) (int) $r['count'],
                self::formatCsvNumber($r['amount'], $dec),
            ), $delim);
        }

        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);

        return (string) $content;
    }
}
