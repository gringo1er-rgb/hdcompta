# HDCompta — Extractions Comptables & TVA pour PrestaShop

**Auteur :** Hervé D  
**Version :** 1.0.1  
**Compatibilité PrestaShop :** `1.7.7.0` → `9.x.x` (PrestaShop 1.7, 8 et 9)  
**Compatibilité PHP :** `7.2` → `8.5+`  
**Overrides du cœur :** Aucun (`0` override)  
**Dépendances externes :** Aucune (100 % générique, fonctionne sur toute boutique PrestaShop)

---

## Présentation

**HDCompta** remplace les requêtes SQL manuelles du Gestionnaire SQL par un tableau de bord comptable dédié dans le Back-Office (**Commandes → Extractions comptables**).

Sur n'importe quel créneau de dates (raccourcis 1 clic : *Mois précédent*, *Mois en cours*, *Trimestre précédent*, *Année précédente*, *Année en cours*, ou dates personnalisées), il génère **deux familles d'extractions CSV prêtes pour Excel** :

### 1. Extraction comptable des commandes (14 colonnes types)
`Date de facture` · `Statut de la commande` · `Methode de paiement` · `Nom du transporteur` · `Montant avant remise` · `Montant reellement paye` · `Montant frais de port HT` · `TVA frais de port` · `Montant remise HT` · `TVA de la remise` · `Montant total produits HT` · `TVA des produits` · `Montant total TVA commande` · `Pays`

### 2. Extraction des produits en fonction de leur TVA (10 colonnes types)
`Nom du produit` · `Taux de TVA (%)` · `Quantite totale` · `Prix unitaire HT (avant remise)` · `Total reduction HT` · `TVA totale de la reduction` · `Total produit HT (avant reduction)` · `Total produit HT (avec reduction)` · `TVA totale produit (avant reduction)` · `TVA totale produit (apres réduction)`

### Bonus inclus
* **Dossier comptable complet en 1 clic (ZIP)** regroupant les deux CSV + la **ventilation des encaissements par moyen de paiement** (éclatant automatiquement les commandes multi-paiements via `ps_order_payment`).
* **Aperçus interactifs** filtrables directement dans le Back-Office (recherche instantanée, filtres par taux de TVA, totaux et contrôle de cohérence Commandes ↔ Produits).
* **Contrôle des commandes hors CA** : récapitulatif par statut des commandes écartées sur la période.

---

## Rigueur comptable générique

* **Triple filtrage natif PrestaShop (`o.valid = 1` + `os.logable = 1` + statuts sélectionnés)** : seules les commandes réellement validées et dans un statut comptabilisable sont extraites — excluant automatiquement les commandes annulées, en erreur, remboursées, en attente de règlement ou placées dans tout statut technique hors CA (`logable = 0`, `valid = 0`).
* **TVA multi-taux fiable** : lecture des taux réels via `ps_order_detail_tax` + `ps_tax`, séparation des promotions catalogue et des codes promo panier, et répartition de la TVA des remises au prorata de la TVA réelle de chaque ligne (sans valeurs négatives d'arrondi).

---

## Installation

1. Téléversez l'archive `hdcompta-v1.0.0.zip` dans **Modules → Gestionnaire de modules → Installer un module**.
2. Accédez directement au module depuis le menu latéral **Commandes → Extractions comptables** (ou via le bouton **Configurer** du module).
