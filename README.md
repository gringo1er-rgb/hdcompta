# HDCompta — Extractions Comptables & TVA pour PrestaShop

Module PrestaShop générique (**1.7.7 à 9.x.x**, **PHP 7.2 à 8.5+**, zéro override) par **Hervé D**.

![HDCompta — Synthèse comptable & Exports CSV/ZIP](docs/screenshot-summary.png)

## Présentation

**HDCompta** ajoute un tableau de bord dédié dans le Back-Office (**Commandes → Extractions comptables**) pour produire, sur n’importe quel créneau de dates, des exports comptables prêts pour Excel — sans manipuler de requêtes SQL à la main :

- **Raccourcis de période en 1 clic** : *Mois précédent*, *Mois en cours*, *Trimestre précédent*, *Année précédente*, *Année en cours*, ou **dates personnalisées** (`Du` / `Au`), avec filtrage sur **Date de facture** (par défaut) ou **Date de commande**, et compatibilité **Multiboutique**.
- **Famille 1 — Extraction comptable des commandes (CSV, 14 colonnes)** :
  `Date de facture` · `Statut de la commande` · `Methode de paiement` · `Nom du transporteur` · `Montant avant remise` · `Montant reellement paye` · `Montant frais de port HT` · `TVA frais de port` · `Montant remise HT` · `TVA de la remise` · `Montant total produits HT` · `TVA des produits` · `Montant total TVA commande` · `Pays` *(+ 4 colonnes d’audit optionnelles : ID Commande, Référence, N° facture, Ventilation paiements)*.
- **Famille 2 — Extraction des produits par taux de TVA (CSV, 10 colonnes)** :
  `Nom du produit` · `Taux de TVA (%)` · `Quantite totale` · `Prix unitaire HT (avant remise)` · `Total reduction HT` · `TVA totale de la reduction` · `Total produit HT (avant reduction)` · `Total produit HT (avec reduction)` · `TVA totale produit (avant reduction)` · `TVA totale produit (apres réduction)`.
- **Dossier comptable complet (ZIP en 1 clic)** : regroupe les 2 extractions principales + la **ventilation des encaissements par moyen de paiement** (éclatant automatiquement les commandes multi-paiements via `ps_order_payment`).
- **Rigueur comptable native PrestaShop** :
  - Double contrôle **`o.valid = 1`** et **`os.logable = 1`** + sélection fine des statuts comptables (écarte automatiquement commandes annulées, en erreur, remboursées, en attente de règlement ou tout statut technique hors CA).
  - Lecture des taux de TVA réels via `ps_order_detail_tax` + `ps_tax`, séparation des promotions catalogue et des bons de réduction panier, répartition de la TVA des remises au prorata de la **TVA réelle** sur les paniers multi-taux (20 %, 10 %, 5,5 %, 0 %), sans micro-remises négatives d’arrondi.
  - Contrôle automatique de cohérence **Commandes ↔ Produits** et tableau des **commandes écartées hors CA** sur la période.
- **Compatibilité étendue** : PrestaShop **1.7.7, 8.x et 9.x.x** (Smarty 3/4/5, routage Symfony `_token`, CSS autonome Bootstrap 3/4/5), **PHP 7.2 à 8.5+** (`fputcsv` RFC 4180 sans dépréciation), MySQL 5.7 / 8.x (`ONLY_FULL_GROUP_BY`, `NO_ZERO_DATE`, `ANSI_QUOTES`) & MariaDB.

## Captures d’écran

### Extraction comptable des commandes (aperçu filtrable & export CSV)
![Aperçu Commandes — 14 colonnes comptables](docs/screenshot-orders.png)

### Extraction des produits par taux de TVA (filtres rapides par taux & export CSV)
![Aperçu Produits par TVA — 10 colonnes comptables](docs/screenshot-products-vat.png)

### Paramètres, règles comptables (`o.valid = 1`, `os.logable = 1`) & format CSV Excel
![Paramètres & Règles comptables HDCompta](docs/screenshot-settings.png)

## Installation

1. Téléchargez l’archive `hdcompta-vX.Y.Z.zip` depuis l’onglet **[Releases](https://github.com/gringo1er-rgb/hdcompta/releases)**.
2. Importez-la dans **Modules → Gestionnaire de modules → Installer un module**.
3. Ouvrez **Commandes → Extractions comptables** (ou cliquez sur **Configurer** depuis le gestionnaire de modules).

## Historique des versions

### v1.0.1
- Correction du double échappement HTML (`&amp;`) sur le nom du module dans le Back-Office PrestaShop (`displayName` / `description` en UTF-8 brut).

### v1.0.0
- Version initiale :
  - Extraction comptable des commandes (14 colonnes + 4 colonnes d’audit optionnelles) et Extraction des produits par taux de TVA (10 colonnes) sur créneau de dates libre.
  - Dossier comptable complet ZIP en 1 clic + ventilation des encaissements par moyen de paiement (`ps_order_payment`).
  - Filtrage comptable générique (`o.valid = 1`, `os.logable = 1`, statuts paramétrables) et tableau de contrôle des commandes hors CA.
  - Compatibilité complète PrestaShop `1.7.7` → `9.x.x` (Smarty 5, Symfony `_token`) et PHP `7.2` → `8.5+`.

## Licence

Academic Free License 3.0 ([AFL-3.0](https://opensource.org/licenses/AFL-3.0)) — © Hervé D.
