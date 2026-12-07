# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | Hotiana-09 (absente) |
| ETU 1 (numéro étudiant du membre 1) | 4132 |
| Membre 2 (nom, prénom) | BrandyAllan |
| ETU 2 (numéro étudiant du membre 2) | 4201 |
| Contexte choisi (gargote, papeterie, autre) | Application de gestion d'un dépôt de médicaments |
| Nom du projet | Dépôt Santé |
| Adresse du dépôt Git | https://github.com/BrandyAllan/depot-medicament |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | Terminé | 07/12/2026 |
| 2 | Environnement installé | Terminé | 07/12/2026 |
| 3 | Premier « Hello » avec Flight | Terminé | 07/12/2026 |
| 4 | Cahier des charges lu et note de recherche commencée | Terminé | 07/12/2026 |
| 5 | Modèle de données et base SQLite | Terminé | 07/12/2026 |
| 6 | Première entité de bout en bout (clients) | Terminé | 07/12/2026 |
| 7 | Authentification et rôles | Terminé | 07/12/2026 |
| 8 | Maquettes et retours visuels | En cours | … |
| 9 | Jalon de fin de séance | À faire | … |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [ ] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** …

**Difficultés rencontrées :** …

---

## Étape 2 : Environnement

- [x] PHP installé (version : …)
- [x] Composer installé (version : …)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [ ] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** …

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : squelette
- [x] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

Par exemple requête vers détails produit id 2: route Flight::route('GET /medicaments/@id:[0-9]+', ['CatalogController', 'show']); la route utilise la fonction show dans CatalogController, prends toutes les données nécessaires et redirige vers la page de details du produit avec toutes les données.

---

## Étape 4 : Cahier des charges et note de recherche

- [ ] Cahier des charges lu par les deux membres
- [x] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [ ] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| Naviguer dans la liste des médicaments avec leurs détails | Oui | Oui | Oui | Oui |
| Faire une commande | Non | Oui | Oui | Oui |
| Liste vente | Non | Oui | Oui | Oui |
| CRUD médicament | Non | Non | Oui | Oui |
| Dashboard | Non | Non | Non | Oui |
| Gestion des comptes (création, suppression) | Non | Non | Non | Oui |
| Modifier son mot de passe | Non | Oui | Oui | Oui |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Comment stocker un mot de passe en sécurité ? | Ne pas conserver le mot de passe en clair, PHP propose password_hash() pour le chiffré et password_verify() pour pouvoir comparer avec le mot de passe entré durant le login | Connaissance depuis S3 |
| Session ou jeton : quelle différence ? | Une session serveur garde l’état d’authentification côté serveur et le navigateur transporte un identifiant de session par cookie; un jeton est généralement transmis et vérifié à chaque requête. | IA |
| Que désigne une route ? | Une route associe une méthode HTTP et un chemin à une action du contrôleur: par exemple GET /medicaments pour la liste et POST /ventes pour enregistrer une vente. | Connaissance depuis S3 |
| Comment traiter une adresse inexistante ? | Répondre avec le statut HTTP 404 et une page compréhensible proposant un retour au catalogue ou à l’accueil. | Besoins fondamentaux V2 |
| Pagination côté client ou côté serveur ? | Pagination coté serveur pour eviter de charger d'un coup toute la liste complète (limit en sql) | Connaissance en cours |
| Où valider les données ? | La validation dans le navigateur facilite la correction, mais elle peut être contournée: le serveur reste l’autorité et doit valider chaque champ, type, plage, relation et règle métier. Pour une vente, revérifier prix, quantité et disponibilité du stock dans une transaction. | Connaissance en cours |
| Comment éviter le
double envoi ? | Utiliser une clé d’idempotence ou un identifiant de formulaire unique | Cours d'aujourd'hui |
| Suppression logique ou définitive ? | Suppression logique pour éviter toutes problemes ou confusion avec les données liées | Cours d'aujourd'hui |
| Que devient
une donnée liée ? | Chaque donnée liée reste disponible et fonctionnelle | Cours d'aujourd'hui |
| Quels indicateurs pour ce métier ? | Afficher trois indicateurs prioritaires pour une période sélectionnable: chiffre d’affaires des ventes enregistrées, nombre de ventes, et solde restant dû | … |


---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [ ] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [x] Fichier `schema.sql` écrit
- [ ] Fichier `seed.sql` avec des données de démonstration
- [ ] Base SQLite créée à partir des scripts
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**

…

**Difficultés rencontrées :** …

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [x] | 07/12/2026 | … |
| Pagination | [x] | 07/12/2026 | … |
| Détail | [x] | 07/12/2026 | … |
| Page 404 pour un identifiant inexistant | [x] | 07/12/2026 | … |
| Formulaire de création avec validation côté serveur | [x] | 07/12/2026 | … |
| Modification | [ ] | … | … |
| Suppression avec confirmation | [ ] | … | … |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

…

---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [ ] | … | … |
| Connexion avec mot de passe haché | [ ] | … | … |
| Déconnexion | [ ] | … | … |
| Protection des pages selon le rôle | [ ] | … | … |
| Contrôle des droits sur chaque route | [ ] | … | … |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

…

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt
- [ ] Messages de succès et d'erreur présents
- [ ] État « liste vide » présent
- [ ] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :** …

---

## Étape 9 : Jalon de fin de séance

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` expliquant comment installer et lancer le projet
- [ ] Base SQLite créée par script
- [ ] Liste des clients affichée depuis la base

**Adresse du dernier commit : …**

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | … |
| Membre 2 | … |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
