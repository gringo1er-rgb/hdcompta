{* HDCompta — Tableau de bord Back-Office d'extractions comptables & TVA (PS 1.7.7 → 9.x / Smarty 3/4/5) — par Hervé D *}
<link rel="stylesheet" href="{$hdc_css_url|escape:'html':'UTF-8'}">
<div class="hdc-admin-wrap">

  {* ==================== HEADER ==================== *}
  <div class="hdc-admin-header">
    <div class="hdc-admin-brand">
      <img src="{$hdc_logo_url|escape:'html':'UTF-8'}" alt="HDCompta" width="54" height="54">
      <div>
        <h2>HDCompta <small>par Hervé D</small></h2>
        <p>Extractions comptables prêtes pour Excel : Commandes &amp; Produits par TVA · v{$hdc_version|escape:'html':'UTF-8'} · PS {$hdc_ps_version|escape:'html':'UTF-8'}</p>
      </div>
    </div>
    <div class="hdc-header-badges">
      {if $hdc_cfg.require_valid}
        <span class="hdc-pill-badge">✓ Contrôle <code>o.valid = 1</code> actif</span>
      {else}
        <span class="hdc-pill-badge hdc-pill-badge--accent">⚠ <code>o.valid = 1</code> désactivé</span>
      {/if}
      {if $hdc_cfg.require_logable}
        <span class="hdc-pill-badge">✓ Statuts comptables (<code>logable = 1</code>)</span>
      {else}
        <span class="hdc-pill-badge hdc-pill-badge--accent">⚠ Statuts non comptables autorisés</span>
      {/if}
    </div>
  </div>

  {* ==================== ALERTS ==================== *}
  {foreach from=$hdc_messages item=msg}
    <div class="hdc-alert hdc-alert--success">{$msg|escape:'html':'UTF-8'}</div>
  {/foreach}
  {foreach from=$hdc_errors item=err}
    <div class="hdc-alert hdc-alert--danger">{$err|escape:'html':'UTF-8'}</div>
  {/foreach}

  {* ==================== PERIOD & FILTER BAR ==================== *}
  <div class="hdc-period-bar">
    <div class="hdc-presets-row">
      <span class="hdc-presets-label">Raccourcis période :</span>
      {foreach from=$hdc_presets item=p}
        <a href="{$p.url|escape:'html':'UTF-8'}"
           class="hdc-preset-btn {if $p.is_active}is-active{/if}">
          {$p.label|escape:'html':'UTF-8'}
        </a>
      {/foreach}
    </div>

    <form method="get" action="{$hdc_form_action|escape:'html':'UTF-8'}" class="hdc-filter-form">
      {foreach from=$hdc_form_hidden key=hk item=hv}
        <input type="hidden" name="{$hk|escape:'html':'UTF-8'}" value="{$hv|escape:'html':'UTF-8'}">
      {/foreach}
      <input type="hidden" name="hdc_tab" value="{$hdc_active_tab|escape:'html':'UTF-8'}">

      <div class="hdc-filter-group">
        <label for="hdc_date_from">Du (inclus)</label>
        <input type="date" id="hdc_date_from" name="date_from" class="hdc-input" value="{$hdc_date_from|escape:'html':'UTF-8'}" required>
      </div>

      <div class="hdc-filter-group">
        <label for="hdc_date_to">Au (inclus)</label>
        <input type="date" id="hdc_date_to" name="date_to" class="hdc-input" value="{$hdc_date_to|escape:'html':'UTF-8'}" required>
      </div>

      <div class="hdc-filter-group">
        <label for="hdc_date_field">Date de référence</label>
        <select id="hdc_date_field" name="date_field" class="hdc-select">
          <option value="invoice_date" {if $hdc_cfg.date_field == 'invoice_date'}selected{/if}>Date de facture (comptable)</option>
          <option value="date_add" {if $hdc_cfg.date_field == 'date_add'}selected{/if}>Date de commande</option>
        </select>
      </div>

      {if $hdc_multistore}
        <div class="hdc-filter-group">
          <label for="hdc_id_shop">Boutique</label>
          <select id="hdc_id_shop" name="hdc_id_shop" class="hdc-select">
            <option value="0" {if $hdc_id_shop == 0}selected{/if}>Toutes les boutiques</option>
            {foreach from=$hdc_shops item=s}
              <option value="{$s.id_shop|escape:'html':'UTF-8'}" {if $hdc_id_shop == $s.id_shop}selected{/if}>{$s.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
      {/if}

      <div class="hdc-filter-group">
        <button type="submit" class="hdc-btn hdc-btn--forest">Actualiser la période</button>
      </div>
    </form>
  </div>

  {* ==================== KPI CARDS ==================== *}
  <div class="hdc-kpi-grid">
    <div class="hdc-kpi-card">
      <div class="hdc-kpi-label">Chiffre d’affaires TTC encaissé</div>
      <div class="hdc-kpi-val">{$hdc_orders_totals.amount_paid_fmt|escape:'html':'UTF-8'} €</div>
      <div class="hdc-kpi-sub">{$hdc_orders_totals.order_count|escape:'html':'UTF-8'} commande(s) · du {$hdc_date_from_fr|escape:'html':'UTF-8'} au {$hdc_date_to_fr|escape:'html':'UTF-8'}</div>
    </div>
    <div class="hdc-kpi-card">
      <div class="hdc-kpi-label">Total HT net (produits + port − remises)</div>
      <div class="hdc-kpi-val">{$hdc_orders_totals.total_ht_net_fmt|escape:'html':'UTF-8'} €</div>
      <div class="hdc-kpi-sub">Produits HT : {$hdc_orders_totals.products_ht_fmt|escape:'html':'UTF-8'} € · Port HT : {$hdc_orders_totals.shipping_ht_fmt|escape:'html':'UTF-8'} €</div>
    </div>
    <div class="hdc-kpi-card hdc-kpi-card--accent">
      <div class="hdc-kpi-label">TVA totale collectée</div>
      <div class="hdc-kpi-val">{$hdc_orders_totals.total_tva_fmt|escape:'html':'UTF-8'} €</div>
      <div class="hdc-kpi-sub">Produits : {$hdc_orders_totals.products_tva_fmt|escape:'html':'UTF-8'} € · Port : {$hdc_orders_totals.shipping_tva_fmt|escape:'html':'UTF-8'} € · Remises : −{$hdc_orders_totals.discount_tva_fmt|escape:'html':'UTF-8'} €</div>
    </div>
    <div class="hdc-kpi-card hdc-kpi-card--safe">
      <div class="hdc-kpi-label">Commandes exclues (hors CA)</div>
      <div class="hdc-kpi-val">{$hdc_excluded_orders.count|escape:'html':'UTF-8'} <small style="font-size:14px;font-weight:600;color:#5b6a61;">({$hdc_excluded_orders.total_excluded_fmt|escape:'html':'UTF-8'} €)</small></div>
      <div class="hdc-kpi-sub">
        {if $hdc_excluded_orders.count > 0}
          Annulées, en attente ou statuts hors CA écartées ✓
        {else}
          Aucune commande hors CA sur la période ✓
        {/if}
      </div>
    </div>
  </div>

  {* ==================== NAVIGATION TABS ==================== *}
  <ul class="hdc-admin-tabs">
    <li class="{if $hdc_active_tab == 'summary'}active{/if}">
      <a href="{$hdc_tab_urls.summary|escape:'html':'UTF-8'}">Synthèse &amp; Exports</a>
    </li>
    <li class="{if $hdc_active_tab == 'orders'}active{/if}">
      <a href="{$hdc_tab_urls.orders|escape:'html':'UTF-8'}">Aperçu Commandes ({$hdc_orders_totals.order_count|escape:'html':'UTF-8'})</a>
    </li>
    <li class="{if $hdc_active_tab == 'products'}active{/if}">
      <a href="{$hdc_tab_urls.products|escape:'html':'UTF-8'}">Aperçu Produits par TVA ({$hdc_products_totals.line_count|escape:'html':'UTF-8'})</a>
    </li>
    <li class="{if $hdc_active_tab == 'settings'}active{/if}">
      <a href="{$hdc_tab_urls.settings|escape:'html':'UTF-8'}">Paramètres &amp; Règles comptables</a>
    </li>
  </ul>

  {* ==================== TAB 1 : SUMMARY & EXPORTS ==================== *}
  {if $hdc_active_tab == 'summary'}
    <div class="hdc-export-grid">
      <div class="hdc-export-box hdc-export-box--primary">
        <div>
          <span class="hdc-export-tag">Famille 1 · Journal des ventes</span>
          <h4>Extraction comptable des commandes</h4>
          <p>Export CSV prêt pour Excel (14 colonnes comptables : date de facture, statut, paiement, transporteur, montants avant/après remise, port HT/TVA, remise HT/TVA, produits HT/TVA, TVA totale, pays). Filtre <code>o.valid = 1</code> et statuts comptables.</p>
        </div>
        <div class="hdc-export-actions">
          <a href="{$hdc_export_urls.orders|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--forest">
            Télécharger CSV Commandes ↓
          </a>
          <a href="{$hdc_tab_urls.orders|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--secondary">
            Voir l’aperçu ({$hdc_orders_totals.order_count|escape:'html':'UTF-8'})
          </a>
        </div>
      </div>

      <div class="hdc-export-box hdc-export-box--secondary">
        <div>
          <span class="hdc-export-tag">Famille 2 · Ventilation TVA</span>
          <h4>Extraction des produits par taux de TVA</h4>
          <p>Export CSV regroupé par nom de produit, taux de TVA et prix unitaire HT (10 colonnes : quantité totale, remises HT/TVA, totaux HT et TVA avant/après réduction). Compatible multi-taux (20 %, 10 %, 5,5 %, 0 %).</p>
        </div>
        <div class="hdc-export-actions">
          <a href="{$hdc_export_urls.products_vat|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--copper">
            Télécharger CSV Produits TVA ↓
          </a>
          <a href="{$hdc_tab_urls.products|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--secondary">
            Voir l’aperçu ({$hdc_products_totals.line_count|escape:'html':'UTF-8'})
          </a>
        </div>
      </div>

      {if $hdc_zip_available}
        <div class="hdc-export-box hdc-export-box--bundle">
          <div>
            <span class="hdc-export-tag">Pack complet · Expert-comptable</span>
            <h4>Dossier comptable complet (ZIP)</h4>
            <p>Archive unique contenant les 2 extractions comptables principales + la ventilation des encaissements par moyen de paiement (avec éclatement automatique des commandes réglées en multi-paiements).</p>
          </div>
          <div class="hdc-export-actions">
            <a href="{$hdc_export_urls.bundle_zip|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--forest">
              Télécharger le ZIP complet ↓
            </a>
          </div>
        </div>
      {/if}
    </div>

    <div class="hdc-split-grid">
      {* VAT Breakdown Table *}
      <div class="hdc-card">
        <h3>Récapitulatif Produits par taux de TVA</h3>
        {if empty($hdc_products_by_rate)}
          <p class="hdc-muted">Aucune ligne produit sur la période sélectionnée.</p>
        {else}
          <div class="hdc-table-wrap">
            <table class="hdc-table">
              <thead>
                <tr>
                  <th>Taux TVA</th>
                  <th class="hdc-num">Qté</th>
                  <th class="hdc-num">Réduction HT</th>
                  <th class="hdc-num">Produits HT net</th>
                  <th class="hdc-num">TVA nette</th>
                  <th class="hdc-num">Total TTC net</th>
                </tr>
              </thead>
              <tbody>
                {foreach from=$hdc_products_by_rate item=br}
                  <tr>
                    <td><strong>{$br.tax_rate_fmt|escape:'html':'UTF-8'} %</strong></td>
                    <td class="hdc-num">{$br.total_qty|escape:'html':'UTF-8'}</td>
                    <td class="hdc-num">{$br.total_reduction_ht_fmt|escape:'html':'UTF-8'} €</td>
                    <td class="hdc-num">{$br.total_ht_after_fmt|escape:'html':'UTF-8'} €</td>
                    <td class="hdc-num"><strong>{$br.total_tva_after_fmt|escape:'html':'UTF-8'} €</strong></td>
                    <td class="hdc-num">{$br.total_ttc_after_fmt|escape:'html':'UTF-8'} €</td>
                  </tr>
                {/foreach}
              </tbody>
              <tfoot>
                <tr>
                  <th>Total produits</th>
                  <td class="hdc-num">{$hdc_products_totals.total_qty|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$hdc_products_totals.total_reduction_ht_fmt|escape:'html':'UTF-8'} €</td>
                  <td class="hdc-num">{$hdc_products_totals.total_ht_after_fmt|escape:'html':'UTF-8'} €</td>
                  <td class="hdc-num">{$hdc_products_totals.total_tva_after_fmt|escape:'html':'UTF-8'} €</td>
                  <td class="hdc-num">{$hdc_products_totals.total_ttc_after_fmt|escape:'html':'UTF-8'} €</td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div class="hdc-reconcile-note">
            <strong>Contrôle de cohérence Commandes ↔ Produits :</strong>
            Produits HT net commandes = <strong>{$hdc_orders_net_prod_ht_fmt|escape:'html':'UTF-8'} €</strong> (écart arrondis : {$hdc_delta_ht_fmt|escape:'html':'UTF-8'} €) ·
            TVA produits nette commandes = <strong>{$hdc_orders_net_prod_tva_fmt|escape:'html':'UTF-8'} €</strong> (écart arrondis : {$hdc_delta_tva_fmt|escape:'html':'UTF-8'} €).
          </div>
        {/if}
      </div>

      {* Payment Reconciliation Table *}
      <div class="hdc-card">
        <div class="hdc-table-toolbar" style="margin-bottom:10px;">
          <h3 style="margin:0;">Ventilation des encaissements par moyen de paiement</h3>
          <a href="{$hdc_export_urls.payments|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--secondary hdc-btn--xs">
            CSV Paiements ↓
          </a>
        </div>
        {if empty($hdc_payments)}
          <p class="hdc-muted">Aucun encaissement sur la période sélectionnée.</p>
        {else}
          <div class="hdc-table-wrap">
            <table class="hdc-table">
              <thead>
                <tr>
                  <th>Moyen de paiement (ventilé)</th>
                  <th class="hdc-num">Règlements</th>
                  <th class="hdc-num">Montant TTC</th>
                </tr>
              </thead>
              <tbody>
                {foreach from=$hdc_payments item=pay}
                  <tr>
                    <td>{$pay.method|escape:'html':'UTF-8'}</td>
                    <td class="hdc-num">{$pay.count|escape:'html':'UTF-8'}</td>
                    <td class="hdc-num"><strong>{$pay.amount_fmt|escape:'html':'UTF-8'} €</strong></td>
                  </tr>
                {/foreach}
              </tbody>
              <tfoot>
                <tr>
                  <th>Total encaissé</th>
                  <td class="hdc-num">{$hdc_payments_count|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$hdc_payments_total_fmt|escape:'html':'UTF-8'} €</td>
                </tr>
              </tfoot>
            </table>
          </div>
          {if $hdc_orders_totals.multi_payment_count > 0}
            <div class="hdc-reconcile-note">
              <strong>Multi-paiements ventilés :</strong> {$hdc_orders_totals.multi_payment_count|escape:'html':'UTF-8'} commande(s) comportant plusieurs règlements ont été éclatées via <code>ps_order_payment</code> pour un rapprochement bancaire exact au centime près.
            </div>
          {/if}
        {/if}
      </div>
    </div>

    {* Generic Excluded Orders Audit Box (only shown when excluded orders exist on the period) *}
    {if $hdc_excluded_orders.count > 0}
      <div class="hdc-card hdc-audit-box">
        <h3>Contrôle : commandes écartées sur la période ({$hdc_excluded_orders.count|escape:'html':'UTF-8'} commande(s) · {$hdc_excluded_orders.total_excluded_fmt|escape:'html':'UTF-8'} € hors CA)</h3>
        <p class="hdc-muted" style="margin:0 0 12px;">Récapitulatif par statut des commandes exclues des extractions ci-dessus selon vos règles comptables (<code>o.valid = 1</code>, <code>os.logable = 1</code> et statuts sélectionnés) :</p>
        <div class="hdc-table-wrap">
          <table class="hdc-table">
            <thead>
              <tr>
                <th>Statut de commande</th>
                <th><code>o.valid</code></th>
                <th><code>os.logable</code></th>
                <th class="hdc-num">Commandes</th>
                <th class="hdc-num">Montant TTC hors CA</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$hdc_excluded_orders.by_status item=ex}
                <tr>
                  <td>#{$ex.current_state|escape:'html':'UTF-8'} — {$ex.order_status|escape:'html':'UTF-8'}</td>
                  <td><code>{$ex.valid|escape:'html':'UTF-8'}</code></td>
                  <td><code>{$ex.logable|escape:'html':'UTF-8'}</code></td>
                  <td class="hdc-num">{$ex.order_count|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$ex.total_amount_fmt|escape:'html':'UTF-8'} €</td>
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
      </div>
    {/if}
  {/if}

  {* ==================== TAB 2 : ORDERS PREVIEW ==================== *}
  {if $hdc_active_tab == 'orders'}
    <div class="hdc-card">
      <div class="hdc-table-toolbar">
        <div>
          <h3 style="margin:0;">Extraction comptable des commandes ({$hdc_orders_totals.order_count|escape:'html':'UTF-8'})</h3>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <input type="text" id="hdcOrdersSearch" class="hdc-input" placeholder="Filtrer (statut, paiement, pays...)" style="width:240px;">
          <a href="{$hdc_export_urls.orders|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--forest">
            Exporter en CSV ↓
          </a>
        </div>
      </div>

      {if empty($hdc_orders)}
        <p class="hdc-muted">Aucune commande comptable trouvée sur la période du {$hdc_date_from_fr|escape:'html':'UTF-8'} au {$hdc_date_to_fr|escape:'html':'UTF-8'}.</p>
      {else}
        <div class="hdc-table-wrap">
          <table class="hdc-table" id="hdcOrdersTable">
            <thead>
              <tr>
                <th>Date facture</th>
                <th>Statut</th>
                <th>Méthode paiement</th>
                <th>Transporteur</th>
                <th class="hdc-num">Avant remise</th>
                <th class="hdc-num">Payé TTC</th>
                <th class="hdc-num">Port HT</th>
                <th class="hdc-num">TVA port</th>
                <th class="hdc-num">Remise HT</th>
                <th class="hdc-num">TVA remise</th>
                <th class="hdc-num">Produits HT</th>
                <th class="hdc-num">TVA produits</th>
                <th class="hdc-num">TVA totale</th>
                <th>Pays</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$hdc_orders item=o}
                <tr>
                  <td style="white-space:nowrap;">{$o.invoice_date_fr|escape:'html':'UTF-8'}</td>
                  <td>{$o.order_status|escape:'html':'UTF-8'}</td>
                  <td>
                    {$o.payment_method|escape:'html':'UTF-8'}
                    {if $o.is_multi_payment}
                      <br><small class="hdc-muted" title="{$o.payment_breakdown|escape:'html':'UTF-8'}">Ventilé : {$o.payment_breakdown|escape:'html':'UTF-8'}</small>
                    {/if}
                  </td>
                  <td>{$o.carrier_name|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.amount_before_discount_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num"><strong>{$o.amount_paid_fmt|escape:'html':'UTF-8'}</strong></td>
                  <td class="hdc-num">{$o.shipping_ht_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.shipping_tva_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.discount_ht_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.discount_tva_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.products_ht_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$o.products_tva_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num"><strong>{$o.total_tva_fmt|escape:'html':'UTF-8'}</strong></td>
                  <td>{$o.country_name|escape:'html':'UTF-8'}</td>
                </tr>
              {/foreach}
            </tbody>
            <tfoot>
              <tr>
                <th colspan="4">TOTAL ({$hdc_orders_totals.order_count|escape:'html':'UTF-8'} commandes)</th>
                <td class="hdc-num">{$hdc_orders_totals.amount_before_discount_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.amount_paid_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.shipping_ht_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.shipping_tva_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.discount_ht_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.discount_tva_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.products_ht_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.products_tva_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_orders_totals.total_tva_fmt|escape:'html':'UTF-8'}</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      {/if}
    </div>
  {/if}

  {* ==================== TAB 3 : PRODUCTS BY VAT PREVIEW ==================== *}
  {if $hdc_active_tab == 'products'}
    <div class="hdc-card">
      <div class="hdc-table-toolbar">
        <div>
          <h3 style="margin:0 0 8px;">Extraction des produits par taux de TVA ({$hdc_products_totals.line_count|escape:'html':'UTF-8'} lignes)</h3>
          <div class="hdc-vat-pills" id="hdcVatPills">
            <button type="button" class="hdc-vat-pill is-active" data-rate="all">Tous les taux ({$hdc_products_totals.line_count|escape:'html':'UTF-8'})</button>
            {foreach from=$hdc_products_by_rate item=br}
              <button type="button" class="hdc-vat-pill" data-rate="{$br.tax_rate_key|escape:'html':'UTF-8'}">
                TVA {$br.tax_rate_fmt|escape:'html':'UTF-8'} % ({$br.line_count|escape:'html':'UTF-8'})
              </button>
            {/foreach}
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
          <input type="text" id="hdcProductsSearch" class="hdc-input" placeholder="Rechercher un produit..." style="width:230px;">
          <a href="{$hdc_export_urls.products_vat|escape:'html':'UTF-8'}" class="hdc-btn hdc-btn--copper">
            Exporter en CSV ↓
          </a>
        </div>
      </div>

      {if empty($hdc_products)}
        <p class="hdc-muted">Aucun produit facturé sur la période du {$hdc_date_from_fr|escape:'html':'UTF-8'} au {$hdc_date_to_fr|escape:'html':'UTF-8'}.</p>
      {else}
        <div class="hdc-table-wrap">
          <table class="hdc-table" id="hdcProductsTable">
            <thead>
              <tr>
                <th>Nom du produit</th>
                <th class="hdc-num">Taux TVA (%)</th>
                <th class="hdc-num">Qté totale</th>
                <th class="hdc-num">PU HT (avant remise)</th>
                <th class="hdc-num">Réduction HT</th>
                <th class="hdc-num">TVA réduction</th>
                <th class="hdc-num">Total HT (avant)</th>
                <th class="hdc-num">Total HT (avec réd.)</th>
                <th class="hdc-num">TVA (avant)</th>
                <th class="hdc-num">TVA (après réd.)</th>
              </tr>
            </thead>
            <tbody>
              {foreach from=$hdc_products item=pr}
                <tr data-rate="{$pr.tax_rate_key|escape:'html':'UTF-8'}">
                  <td>{$pr.product_name|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.tax_rate_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.total_qty|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.unit_price_ht_before_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.total_reduction_ht_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.total_reduction_tva_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num">{$pr.total_ht_before_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num"><strong>{$pr.total_ht_after_fmt|escape:'html':'UTF-8'}</strong></td>
                  <td class="hdc-num">{$pr.total_tva_before_fmt|escape:'html':'UTF-8'}</td>
                  <td class="hdc-num"><strong>{$pr.total_tva_after_fmt|escape:'html':'UTF-8'}</strong></td>
                </tr>
              {/foreach}
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2">TOTAL GÉNÉRAL</th>
                <td class="hdc-num">{$hdc_products_totals.total_qty|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">—</td>
                <td class="hdc-num">{$hdc_products_totals.total_reduction_ht_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_products_totals.total_reduction_tva_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_products_totals.total_ht_before_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_products_totals.total_ht_after_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_products_totals.total_tva_before_fmt|escape:'html':'UTF-8'}</td>
                <td class="hdc-num">{$hdc_products_totals.total_tva_after_fmt|escape:'html':'UTF-8'}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      {/if}
    </div>
  {/if}

  {* ==================== TAB 4 : SETTINGS & ACCOUNTING RULES ==================== *}
  {if $hdc_active_tab == 'settings'}
    <form method="post" action="{$hdc_tab_urls.settings|escape:'html':'UTF-8'}">
      <input type="hidden" name="hdc_action" value="save_settings">

      <div class="hdc-card">
        <h3>Règles de filtrage comptable</h3>

        <div class="hdc-cols-2">
          <div>
            <label class="hdc-check">
              <input type="checkbox" name="cfg_require_valid" value="1" {if $hdc_cfg.require_valid}checked{/if}>
              <span><strong>Exiger <code>o.valid = 1</code> (recommandé)</strong> — Exclut automatiquement toute commande non validée, annulée, en attente de paiement ou marquée hors CA.</span>
            </label>
            <label class="hdc-check">
              <input type="checkbox" name="cfg_require_logable" value="1" {if $hdc_cfg.require_logable}checked{/if}>
              <span><strong>Exiger <code>os.logable = 1</code> (recommandé)</strong> — N’inclut que les commandes dont le statut actuel est considéré comme valide / comptabilisable par PrestaShop.</span>
            </label>
          </div>

          <div>
            <div class="hdc-field">
              <label for="cfg_date_field">Date de référence par défaut</label>
              <select id="cfg_date_field" name="cfg_date_field" class="hdc-select hdc-select--full">
                <option value="invoice_date" {if $hdc_cfg.date_field == 'invoice_date'}selected{/if}>Date de facture (o.invoice_date) — Recommandé en comptabilité</option>
                <option value="date_add" {if $hdc_cfg.date_field == 'date_add'}selected{/if}>Date de commande (o.date_add)</option>
              </select>
            </div>
          </div>
        </div>

        <hr class="hdc-hr">
        <h4 style="margin:0 0 6px;color:#1f332c;font-weight:700;font-size:14.5px;">Statuts de commandes inclus dans les extractions</h4>
        <p class="hdc-muted" style="margin:0 0 10px;">Par défaut, seuls les statuts payés / comptabilisables (<code>logable = 1</code> ou <code>paid = 1</code>) sont cochés, en excluant <em>Annulé</em>, <em>Erreur de paiement</em>, <em>Remboursé</em> ainsi que tous les statuts non comptables (<code>logable = 0</code>).</p>

        <div class="hdc-states-grid">
          {foreach from=$hdc_all_states item=st}
            <label class="hdc-state-item {if $st.is_non_revenue}is-non-revenue{/if}">
              <input type="checkbox" name="cfg_included_states[]" value="{$st.id_order_state|escape:'html':'UTF-8'}"
                     {if $st.is_checked}checked{/if}>
              <span class="hdc-state-dot" style="background:{$st.color_safe|escape:'html':'UTF-8'};"></span>
              <span>#{$st.id_order_state|escape:'html':'UTF-8'} — {$st.name|escape:'html':'UTF-8'}</span>
              <span class="hdc-state-meta">
                {if $st.paid && $st.logable}
                  payé · logable
                {elseif $st.logable}
                  logable
                {elseif $st.paid}
                  payé
                {else}
                  hors CA
                {/if}
              </span>
            </label>
          {/foreach}
        </div>
      </div>

      <div class="hdc-card">
        <h3>Format des fichiers CSV (compatibilité Excel)</h3>
        <div class="hdc-cols-2">
          <div class="hdc-cols-2">
            <div class="hdc-field">
              <label for="cfg_csv_delimiter">Séparateur de colonnes</label>
              <select id="cfg_csv_delimiter" name="cfg_csv_delimiter" class="hdc-select hdc-select--full">
                <option value=";" {if $hdc_cfg.csv_delimiter == ';'}selected{/if}>Point-virgule ( ; ) — Excel FR</option>
                <option value="," {if $hdc_cfg.csv_delimiter == ','}selected{/if}>Virgule ( , ) — International</option>
              </select>
            </div>
            <div class="hdc-field">
              <label for="cfg_decimal_sep">Séparateur décimal</label>
              <select id="cfg_decimal_sep" name="cfg_decimal_sep" class="hdc-select hdc-select--full">
                <option value="," {if $hdc_cfg.decimal_sep == ','}selected{/if}>Virgule ( 12,34 ) — Excel FR</option>
                <option value="." {if $hdc_cfg.decimal_sep == '.'}selected{/if}>Point ( 12.34 )</option>
              </select>
            </div>
          </div>

          <div>
            <label class="hdc-check">
              <input type="checkbox" name="cfg_utf8_bom" value="1" {if $hdc_cfg.utf8_bom}checked{/if}>
              <span>Inclure le BOM UTF-8 (recommandé pour afficher les accents correctement dans Excel)</span>
            </label>
            <label class="hdc-check">
              <input type="checkbox" name="cfg_audit_columns" value="1" {if $hdc_cfg.audit_columns}checked{/if}>
              <span>Ajouter 4 colonnes d’audit à l’export Commandes (ID Commande, Référence, N° facture, Ventilation paiements) — <em>désactivé par défaut pour conserver exactement les 14 colonnes types</em>.</span>
            </label>
          </div>
        </div>

        <div style="margin-top:12px;">
          <button type="submit" class="hdc-btn hdc-btn--forest">Enregistrer les paramètres</button>
        </div>
      </div>
    </form>

    <div class="hdc-card hdc-guide">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <h3 style="margin:0;">Guide comptable &amp; réinitialisation</h3>
        <form method="post" action="{$hdc_tab_urls.settings|escape:'html':'UTF-8'}" style="margin:0;">
          <input type="hidden" name="hdc_action" value="reset_defaults">
          <button type="submit" class="hdc-btn hdc-btn--secondary" onclick="return confirm('Réinitialiser tous les paramètres comptables aux valeurs recommandées ?')">
            Réinitialiser les paramètres par défaut
          </button>
        </form>
      </div>
      <div class="hdc-cols-2">
        <div>
          <h4>1. Pourquoi vérifier à la fois le statut, <code>o.valid = 1</code> et <code>os.logable = 1</code> ?</h4>
          <p>En comptabilité PrestaShop, croiser <code>o.valid = 1</code>, <code>os.logable = 1</code> et la liste des statuts encaissés garantit qu’aucune commande annulée, en erreur de paiement, en attente de règlement ou passée dans un statut technique hors CA (<code>logable = 0</code>, <code>valid = 0</code>) ne vient fausser votre chiffre d’affaires ni votre TVA collectée.</p>
        </div>
        <div>
          <h4>2. Cohérence TVA sur les remises multi-taux</h4>
          <p>Lorsqu’un bon de réduction s’applique sur un panier mélangeant plusieurs taux de TVA (ex. livres à 5,5 % et fournitures à 20 %), HDCompta ventile la TVA de la remise au prorata de la TVA réelle de chaque ligne, garantissant des taux cohérents ligne par ligne et un rapprochement exact avec l’extraction des commandes.</p>
        </div>
      </div>
    </div>
  {/if}
</div>

{literal}
<script>
(function() {
  var ordInput = document.getElementById('hdcOrdersSearch');
  if (ordInput) {
    ordInput.addEventListener('input', function() {
      var q = this.value.toLowerCase().trim();
      var rows = document.querySelectorAll('#hdcOrdersTable tbody tr');
      for (var i = 0; i < rows.length; i++) {
        var txt = rows[i].textContent.toLowerCase();
        rows[i].style.display = (q === '' || txt.indexOf(q) !== -1) ? '' : 'none';
      }
    });
  }

  var prodInput = document.getElementById('hdcProductsSearch');
  var pills = document.querySelectorAll('#hdcVatPills .hdc-vat-pill');
  var currentRate = 'all';

  function filterProducts() {
    var q = prodInput ? prodInput.value.toLowerCase().trim() : '';
    var rows = document.querySelectorAll('#hdcProductsTable tbody tr');
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      var rateMatch = (currentRate === 'all' || r.getAttribute('data-rate') === currentRate);
      var textMatch = (q === '' || r.textContent.toLowerCase().indexOf(q) !== -1);
      r.style.display = (rateMatch && textMatch) ? '' : 'none';
    }
  }

  if (prodInput) {
    prodInput.addEventListener('input', filterProducts);
  }
  for (var j = 0; j < pills.length; j++) {
    pills[j].addEventListener('click', function() {
      for (var k = 0; k < pills.length; k++) {
        pills[k].classList.remove('is-active');
      }
      this.classList.add('is-active');
      currentRate = this.getAttribute('data-rate') || 'all';
      filterProducts();
    });
  }
})();
</script>
{/literal}
