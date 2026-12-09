# Dépôt Santé — gestion d’un dépôt de médicaments

Application web PHP basée sur FlightPHP et SQLite. Elle sert de base de projet à adapter et à présenter dans le cadre du travail en binôme.

## Résumé fonctionnel

- Le visiteur recherche les médicaments et consulte prix, conditionnements, stock et information sur l’ordonnance. Aucun panier, achat ou paiement en ligne n’est proposé.
- L’utilisateur enregistre une vente au comptoir. La validation crée les lignes de vente et les mouvements de stock dans une transaction SQLite.
- Un paiement partiel ou nul laisse un solde dû. Dans ce cas, le nom et le contact du client sont obligatoires. Les paiements ultérieurs sont enregistrés sur la fiche de vente.
- Le gestionnaire gère le catalogue et consulte les ventes. Il peut importer l’inventaire initial et les réapprovisionnements.
- L’administrateur gère les comptes, les rôles et le tableau de bord.

## Prérequis et démarrage

PHP 8.1 ou plus récent, Composer et les extensions `pdo_sqlite` et `sqlite3` sont nécessaires.

```bash
composer install
composer dump-autoload
php database/init.php
php database/create_admin.php "Admin" admin@depot.local "test!"
php -S 127.0.0.1:8000 -t public public/router.php
```

Ouvrir ensuite `http://127.0.0.1:8000`. Remplacez immédiatement le mot de passe d’exemple par un mot de passe personnel robuste. Le fichier SQLite `database/depot.sqlite` est créé localement et ignoré par Git.

Pour Apache, définir `public/` comme racine web et activer `mod_rewrite`. La base SQLite doit rester hors de la racine publique.

## Comptes et droits

| Fonction | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---:|---:|---:|---:|
| Consulter et rechercher le catalogue | Oui | Oui | Oui | Oui |
| Enregistrer une vente et un paiement | Non | Oui | Oui | Oui |
| Consulter les ventes et soldes dus | Non | Oui | Oui | Oui |
| Créer/modifier/retirer un médicament | Non | Non | Oui | Oui |
| Importer l’inventaire et les réapprovisionnements | Non | Non | Oui | Oui |
| Gérer les comptes et les rôles | Non | Non | Non | Oui |
| Consulter le tableau de bord | Non | Non | Non | Oui |

Les droits sont contrôlés sur le serveur. Les comptes ne peuvent pas s’inscrire eux-mêmes : le premier administrateur est créé par le script CLI, puis l’administrateur crée les comptes employés.

## Modèle de données

- `users`, `categories`, `medicines`, `medicine_packagings`
- `customers` (clients associés aux ventes avec solde), `sales`, `sale_lines`, `payments`
- `stock_movements` (registre de stock), `import_batches` (historique des imports)

Le stock est calculé comme la somme des mouvements en unités de base. Une vente ajoute un mouvement négatif. L’inventaire initial et les réapprovisionnements ajoutent des mouvements positifs. Les lignes de vente conservent le nom, le conditionnement, le prix et l’équivalence en unités de base au moment de la vente. Les ventes et leurs historiques ne sont pas supprimés ; les produits sont désactivés.

Les montants sont des entiers en ariary. Les prix proposés au public sont informatifs ; le paiement et la délivrance ont lieu au dépôt. Les fiches ne constituent pas un conseil médical.

## Imports CSV

Les exemples de fichiers figurent dans `database/templates/`. Fichiers CSV UTF-8, en-têtes obligatoires, séparateur virgule ou point-virgule.

**Inventaire initial :** une ligne par médicament. Colonnes obligatoires : `code`, `name`, `stock_qty`, `dosage_form`, `base_unit`, `pack1_label`, `pack1_units`, `pack1_price_ar`. Champs facultatifs : `category`, `active_ingredient`, `strength`, `requires_prescription`, `alert_threshold`, ainsi que les triplets `pack2_*` à `pack10_*`. `stock_qty` et `packN_units` sont exprimés dans l’unité de base. Les codes existants sont refusés pour éviter un double stock initial.

**Réapprovisionnement :** colonnes `code`, `stock_qty`. Le code doit déjà exister et `stock_qty` est ajouté au stock. Cet import ne modifie ni le prix ni la fiche médicament. Les lignes invalides sont signalées ; les lignes acceptées sont enregistrées dans l’historique des imports.

## Contrôles et points à compléter

- Volumes des listes limités côté serveur et recherches traitées côté SQLite.
- Mots de passe hachés, sessions régénérées à la connexion, jetons CSRF et requêtes préparées.
- La réinitialisation de mot de passe par e-mail, l’historique de modifications détaillé, la corbeille et les retours/annulations de vente restent à réaliser si le niveau avancé du cahier des charges est demandé.
- Les informations de prescription sont saisies et affichées comme données de catalogue ; elles doivent être confirmées par le responsable du dépôt avant utilisation réelle.

## Fichiers de référence

- `database/schema.sql` : schéma SQLite et index.
- `database/init.php` : initialisation idempotente de la base.
- `database/create_admin.php` : création du premier administrateur.
- `app/routes.php` : écrans, autorisations et traitements FlightPHP.
