# Kimia Ticket — Back-office & API (Ticket Gestion)

Back-office de la billetterie Kimia Ticket (Menji DRC × JOEL II TRAVELS) : événements, catégories de billets,
paiements Mobile Money (MaishaPay, FlexPay), billets PDF à QR code envoyés par email, contrôle d'accès et finances.

Laravel 12 · PHP 8.2+ · Tailwind 3 (structure TailAdmin, charte Kimia Ticket v1) · Alpine.js · Chart.js · DomPDF.

## Documentation

- [Guide fonctionnel complet](docs/guide-fonctionnel.md) — profils, événements, paiements, billets, rapports, notifications et règles métier.
- [Migration du site public vers l'API](docs/MIGRATION-SITE-PUBLIC.md) — endpoints, contrats et changements requis côté acheteur.
- [Installation et exploitation](#2-lancer-le-projet-en-local) — prérequis, démarrage, tests et configuration de production.

---

## 1. Ce qui a changé (programme de correction issu de l'audit)

### Phase 1 — Sécurité et contrôle d'accès
| Problème constaté | Correction |
|---|---|
| Routes d'administration protégées par `auth` seul ; plusieurs groupes **sans aucune authentification** (`->group()->middleware()` n'applique pas le middleware) : événements, catégories, portefeuilles, transactions, scan | Routes regroupées par rôle dans `routes/web.php` avec `role:admin`, `role:organisateur`, `role:admin,organisateur,scanneur` ; middleware `role` enregistré dans `bootstrap/app.php` |
| `POST /api/v1/evenements` public, renvoyait des identifiants de connexion | `auth:sanctum` + `role:admin` |
| Inscription publique ouverte (comptes « organisateur » sans profil) | Supprimée ; comptes créés par l'administration |
| Suppression / régénération de billets d'autres organisateurs (IDOR) | Policies `EvenementPolicy`, `BilletPolicy` ; suppression de billet retirée |
| Demande de retrait : `organisateur_id`, `statut` et montant venaient du formulaire | Organisateur et statut imposés côté serveur, montant plafonné au solde disponible (verrou anti-double demande) |
| Énumération des comptes à la réinitialisation du mot de passe | Réponse identique que le compte existe ou non, limitation de débit |
| Comptes contrôleurs créés en `…@gmail.com` | Domaine technique dédié (`KIMIA_SCANNER_EMAIL_DOMAIN`) |
| Pas de désactivation de compte | Colonne `users.actif`, connexion refusée, déconnexion immédiate |
| Seul le super admin devait gérer les administrateurs | Gate `manage-admins` |
| Limitation de débit absente | Achat, paiement, callback, scan, API publique, demandes, connexion |

### Phase 2 — Fiabilité métier
- **Un seul processus d'achat** (`App\Services\TicketPurchaseService`). L'ancien `POST /api/v1/billet/achatBillet` répond `410 Gone`.
- **Réservation des places dès l'initiation** (verrou SQL), libérées en cas d'échec ou d'expiration (`transactions:expirer`, chaque minute). Fini les paiements encaissés sans stock.
- **Callbacks sécurisés** : signature HMAC vérifiée si un secret est configuré ; **confirmation systématique auprès du fournisseur** ; montant et devise contrôlés ; traitement idempotent ; payload nettoyé (plus de données personnelles dans les logs). Sans API de vérification ni signature, un callback ne crée **jamais** de billet.
- **Réconciliation** des paiements dont le callback n'arrive pas (`transactions:reconcilier`, toutes les 5 minutes).
- **FlexPay intégré (issue #41)** dans le même processus (`App\Services\Payments\FlexPayGateway`).
- **Billet envoyé par email** (PDF en pièce jointe + QR + lien mobile signé), suivi des envois, renvoi depuis le back-office ou par l'acheteur.
- **Cycle de vie des événements (issue #40)** : `brouillon → ouvert ⇄ suspendu → fermé → archivé`, validé par l'enum `EvenementStatut` (fin de l'incohérence base / validation). La suspension n'efface rien ; l'organisateur peut suspendre et rouvrir lui-même.
- **Soft Delete** sur événements et billets ; un événement ayant des ventes ne peut pas être supprimé.
- **`code_billet` unique** et non devinable (`KT-` + 12 caractères).
- **Scan atomique** : transaction SQL + `lockForUpdate`, quantité validée, statut de l'événement contrôlé, **historique de chaque passage** (table `scans`).
- **Remboursement honnête** : l'action indique qu'aucun remboursement n'est déclenché chez le fournisseur, exige une référence, un motif et une confirmation, annule le billet (refusé au scan) et peut remettre les places en vente.
- **Journal réel par commande** (`transaction_events`) : remplace la timeline et les « logs techniques » simulés.

### Phase 3 — Back-office et dashboard (issue #36)
- Indicateurs datés par `paid_at`, **CDF et USD jamais additionnés**, variation vs période précédente, conversion des commandes, remplissage, présence au scan, remboursements, alertes (PDF manquants, emails non reçus, retraits > 72 h, taux d'échec).
- Filtres et pagination en SQL (plus de pagination en mémoire chez l'organisateur).
- Soldes organisateurs par devise : encaissé − commission (`KIMIA_COMMISSION_RATE`) − retraits approuvés / en attente.

### Phase 4 — Charte graphique (issue #46)
- Logo extrait du fichier Illustrator (`public/brand/`) : couleur, négatif, blanc, symboles, icônes d'application, favicon.
- Polices de la charte : Poppins (titres) et Inter (texte), auto-hébergées (web) et embarquées dans le PDF.
- **Nouveau billet PDF** : talon Rouge Kimia avec symbole blanc, corps clair, QR noir sur blanc à droite, perforation en pointillés, angles arrondis ; 65 Ko.
- **Billet mobile** (lien signé) et **email** aux couleurs de la marque, ton de la charte (« Ton billet est prêt. »).
- Back-office reconstruit sur la structure TailAdmin, palette Kimia ; **scanner en thème nuit** (plein écran mobile).

### Phase 5 — Tests
142 tests automatisés (`php artisan test`) : contrôle d'accès par rôle, acteurs (supervision, attribution), fonctionnalités de la branche `dev`, parcours d'achat complet, idempotence, FlexPay, signature invalide, montant incohérent, expiration, scan (quotas, annulation, autre événement), cycle de vie, remboursement, retraits, dashboard, rendu de toutes les pages.

### Phase 6 — Modèle de billet et acteurs
Billet PDF conforme au modèle `Kimia_Billets_A4` (variantes Standard, VIP, Invitation selon la catégorie), même style
sur la page mobile et dans l'email. Rôles revus : le super administrateur supervise en lecture seule, les administrateurs
créent les événements et les attribuent à un organisateur (à la création ou plus tard ; sans organisateur, l'événement
reste en brouillon et ne peut pas être mis en vente).

### Phase 7 — Fusion de la branche `dev`
Fonctionnalités de l'équipe reprises et branchées sur l'architecture ci-dessus :

| Fonctionnalité (dev) | Intégration |
|---|---|
| Notifications e-mail / SMS (campagnes, groupes, Twilio, planification, rappel J-1) | Menu **Notifications** ; envoi réservé aux admins, consultation par le super admin ; `notifications:dispatch-scheduled` chaque minute |
| Notifications automatiques | Création / attribution d'un événement (organisateur), modification de date ou de lieu (acheteurs), achat confirmé (SMS : l'e-mail est déjà couvert par l'envoi du billet PDF) |
| Mot de passe temporaire à changer (`must_change_password`) | Nouveaux organisateurs et comptes créés par un admin ; page `password/change` aux couleurs de la charte |
| Organisateur existant reconnu par e-mail | Recherche en direct dans le formulaire de création ; mail « événement créé » sans nouveau mot de passe |
| Annulation de billet | Organisateur propriétaire ou admin, refusée si le billet a été scanné, places remises en vente, trace dans le journal de la transaction |
| Contrôle des fichiers (`config/uploads.php`) | Règle `FichierTeleverse` sur toutes les affiches, composant `x-app-file-input` avec contrôle côté navigateur, page 413 |
| Rate limiting, CORS | Limiteurs `api`, `creation-evenement`, `paiement`, `webhook-paiement` (`config/ratelimit.php`), plus un limiteur par commande |
| Protections `.htaccess`, husky + Pint | Conservées ; CI GitHub Actions ajoutée (`.github/workflows/ci.yml`) |

Les tests de `dev` qui reposaient sur l'ancien modèle (statut `encours`, super admin identifié par son e-mail,
anciennes vues) sont remplacés par des équivalents ; les tests indépendants de ce modèle sont repris tels quels.

---

## 2. Lancer le projet en local

Ce guide part d'une machine vierge et va jusqu'à un back-office qui tourne avec des données de démonstration,
un paiement simulé et des billets PDF générés. Comptez 15 à 20 minutes la première fois.

### 2.1 Prérequis

| Outil | Version | Vérifier avec |
|---|---|---|
| PHP | 8.2 ou plus (la CI utilise 8.3) | `php -v` |
| Composer | 2.x | `composer -V` |
| Node.js + npm | Node 20 conseillé (celui de la CI) | `node -v` et `npm -v` |
| Git | toute version récente | `git --version` |
| Base de données | SQLite (le plus simple en local) **ou** MySQL / MariaDB | — |

**Extensions PHP nécessaires** : `mbstring`, `openssl`, `pdo_sqlite` (ou `pdo_mysql`), `sqlite3`, `gd` (images du PDF
et QR code), `dom`, `fileinfo` (contrôle des fichiers téléversés), `bcmath`, `intl`, `zip`, `curl`.
Vérifier : `php -m`. Il faut que ce soit le PHP **de la ligne de commande** qui ait ces extensions.

> **Windows avec WAMP** : le PHP en ligne de commande utilise son propre `php.ini`
> (`C:\wamp64\bin\php\php8.x.x\php.ini`), différent de celui d'Apache. Décommentez-y les lignes
> `extension=gd`, `extension=intl`, `extension=fileinfo`, `extension=pdo_sqlite`, `extension=sqlite3`, `extension=zip`,
> puis ajoutez ce dossier PHP au `PATH` Windows pour que `php` réponde dans un terminal.

### 2.2 Récupérer le code

```bash
git clone https://github.com/menjiDrcOrganisation/ticket_gestion.git
cd ticket_gestion
git checkout refonte/kimia        # ou la branche sur laquelle vous travaillez
```

### 2.3 Installer les dépendances

```bash
composer install                  # dépendances PHP (dossier vendor/)
npm install                       # dépendances front (dossier node_modules/) + hook git husky
```

`npm install` active aussi le hook **pre-commit** (husky) qui lance Pint : un commit est refusé si le style PHP
n'est pas conforme. Corriger avec `php vendor/bin/pint`, puis `git add` les fichiers et recommitter.

### 2.4 Créer le fichier `.env`

```bash
cp .env.example .env              # Windows PowerShell : Copy-Item .env.example .env
php artisan key:generate          # remplit APP_KEY
```

Le `.env` n'est jamais commité (il est dans `.gitignore`). Ne le partagez pas : il contiendra des clés de paiement
et des mots de passe. Pour le local, voici les valeurs à vérifier ou modifier :

```dotenv
APP_ENV=local                     # indispensable : active les données de démo et le paiement simulé
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000     # doit correspondre à l'adresse utilisée dans le navigateur

PAYMENT_GATEWAY=fake              # paiement simulé, aucun appel à MaishaPay ni FlexPay
MAIL_MAILER=log                   # les e-mails sont écrits dans storage/logs/laravel.log au lieu d'être envoyés
QUEUE_CONNECTION=database         # file d'attente en base (voir 2.7)
```

Laissez vides les clés MaishaPay, FlexPay et Twilio en local : elles ne servent pas avec `PAYMENT_GATEWAY=fake`,
et sans Twilio le canal SMS est simplement désactivé.

### 2.5 Configurer la base de données

**Option A — SQLite (recommandée en local, rien à installer)**

C'est la valeur par défaut de `.env.example` (`DB_CONNECTION=sqlite`). Créez le fichier de base :

```bash
touch database/database.sqlite    # Windows PowerShell : New-Item database\database.sqlite
```

**Option B — MySQL / MariaDB (plus proche de la production)**

1. Créez une base vide, par exemple `kimia_ticket`, en `utf8mb4` (phpMyAdmin de WAMP ou en ligne de commande) :
   ```sql
   CREATE DATABASE kimia_ticket CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Dans `.env`, remplacez le bloc base de données (et décommentez les lignes) :
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=kimia_ticket
   DB_USERNAME=root
   DB_PASSWORD=                   # vide par défaut sous WAMP
   ```

### 2.6 Créer les tables et les données de démonstration

```bash
php artisan migrate:fresh --seed  # supprime puis recrée toutes les tables, puis remplit la base
php artisan storage:link          # rend les affiches téléversées accessibles depuis /storage
```

Avec `APP_ENV=local`, le seeder crée les types d'événements et de billets, le super administrateur défini par
`SUPER_ADMIN_*` dans `.env`, et un jeu de démonstration (événements, ventes, billets, scans) produit par les vrais
services de l'application. Comptes de démonstration :

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Super administrateur (lecture seule) | `superviseur@kimiaticket.test` | `Super12345` |
| Administrateur | `admin@kimiaticket.test` | `Admin12345` |
| Organisateur | `organisateur@kimiaticket.test` | `Organi12345` |

Ces comptes n'existent qu'en local : le `DemoSeeder` refuse de s'exécuter en production.
`migrate:fresh` **efface toutes les données** : ne l'utilisez jamais sur une base partagée ou de production.

### 2.7 Lancer l'application

**Méthode rapide : une seule commande**

```bash
composer dev
```

Elle démarre en parallèle (arrêt de tout avec `Ctrl+C`) :

| Processus | Rôle |
|---|---|
| `php artisan serve` | serveur web sur http://127.0.0.1:8000 |
| `php artisan queue:listen` | file d'attente : génération des PDF, envoi des billets et e-mails |
| `php artisan pail` | affichage des logs en direct |
| `npm run dev` | Vite : recompile CSS et JS à chaque modification |

> Sous Windows, `pail` (logs en direct) peut refuser de démarrer et `--kill-others` arrête alors tout le reste. Dans ce cas, utilisez la
> méthode manuelle ci-dessous.

**Méthode manuelle : un terminal par processus**

```bash
# Terminal 1 — serveur web
php artisan serve

# Terminal 2 — assets front (ou une seule fois : npm run build)
npm run dev

# Terminal 3 — file d'attente (sans elle, aucun billet ni e-mail n'est produit)
php artisan queue:work --tries=3

# Terminal 4 (facultatif) — tâches planifiées : expiration des commandes, réconciliation, notifications
php artisan schedule:work
```

Ouvrez ensuite http://127.0.0.1:8000 et connectez-vous avec un compte de démonstration.

**Avec WAMP (Apache) au lieu de `php artisan serve`** : la racine web doit pointer sur le dossier `public/`,
pas sur la racine du projet. Créez un VirtualHost (WAMP → *Your VirtualHosts* → *VirtualHost Management*) avec
le chemin `C:/wamp64/www/ticket_gestion/public`, puis mettez son adresse dans `APP_URL`. Lancez `npm run build`
(ou gardez `npm run dev` ouvert) et le `queue:work` dans un terminal : Apache ne les remplace pas.

### 2.8 Tester un achat de bout en bout en local

Avec `PAYMENT_GATEWAY=fake`, le paiement est simulé : on peut suivre tout le parcours sans argent réel.

1. Appelez l'API d'achat (section 4) depuis le site public en local, Postman ou `curl`.
2. Le worker de file d'attente (`queue:work`) génère le PDF et « envoie » l'e-mail.
3. Avec `MAIL_MAILER=log`, l'e-mail complet est écrit dans `storage/logs/laravel.log`.
4. Le billet est visible dans le back-office (Transactions) et peut être scanné depuis le scanner.

**Voir le billet sans faire d'achat** : connecté en administrateur ou super administrateur, ouvrez
*Billetterie → Catégories* et cliquez sur **Billet modèle**. Pour chaque variante (Standard, VIP, Invitation), l'icône
œil ouvre l'aperçu du PDF et l'icône flèche le télécharge. Le billet est rendu immédiatement avec des données fictives :
rien n'est enregistré en base, aucun e-mail n'est envoyé, la file d'attente n'est pas sollicitée.

Si le site public tourne sur une autre adresse, ajoutez-la à `CORS_ALLOWED_ORIGINS`
(par défaut `http://localhost:3000` et `http://localhost:5173`).

**Tester un vrai fournisseur de paiement en local** : MaishaPay et FlexPay doivent pouvoir joindre votre machine
pour envoyer leur callback. Exposez l'application par un tunnel (par exemple ngrok ou cloudflared) et indiquez son
URL HTTPS dans `PAYMENT_CALLBACK_BASE_URL`. Utilisez les clés de **test** (`MOBILE_MONEY_GATEWAY_MODE=0`).

### 2.9 Lancer les tests et le contrôle de style

```bash
composer test                     # tests sans Xdebug (recommandé, voir ci-dessous)
php artisan test                  # base SQLite en mémoire + paiement simulé (voir phpunit.xml) : n'affecte pas votre base
php vendor/bin/pint --test        # vérifie le style
php vendor/bin/pint               # corrige le style
```

> **Xdebug et CPU** : le PHP de WAMP active Xdebug par défaut (`xdebug.mode=develop`), ce qui double le temps de
> génération des billets PDF et fait monter le processeur. `composer test` le désactive automatiquement. Pour
> `php artisan …` : préfixez la commande avec `XDEBUG_MODE=off` (Git Bash) ou `$env:XDEBUG_MODE="off";` (PowerShell),
> ou mettez `xdebug.mode=off` dans le `php.ini` du CLI si vous n'utilisez pas le débogueur pas à pas.

Les tests de rendu des pages ont besoin des assets compilés : lancez `npm run build` une fois avant `php artisan test`.
La CI GitHub (`.github/workflows/ci.yml`) exécute les mêmes commandes, plus une analyse de sécurité Trivy, sur chaque
push et pull request vers `main` et `dev`.

### 2.10 Problèmes fréquents

| Symptôme | Cause probable | Solution |
|---|---|---|
| `Vite manifest not found` | assets non compilés | `npm run build`, ou garder `npm run dev` ouvert |
| Page sans style, ou styles d'une ancienne version | Vite pointe sur une autre adresse, ou cache | vérifier `APP_URL`, puis `php artisan optimize:clear` |
| `No application encryption key has been specified` | `APP_KEY` vide | `php artisan key:generate` |
| `could not find driver` | extension `pdo_sqlite` / `pdo_mysql` absente du PHP en ligne de commande | l'activer dans le `php.ini` du CLI (voir 2.1) |
| `Database file at path ... does not exist` | fichier SQLite non créé | voir 2.5, option A |
| `Access denied for user` (MySQL) | identifiants `DB_*` incorrects | corriger `.env`, puis `php artisan config:clear` |
| Aucun billet / aucun e-mail après un achat | file d'attente arrêtée | lancer `php artisan queue:work` |
| Les commandes non payées restent « en attente » | planificateur arrêté | lancer `php artisan schedule:work` |
| Erreur à la génération du PDF ou du QR code | extension `gd` absente | l'activer, redémarrer le terminal |
| Affiches d'événements introuvables (404) | lien `storage` manquant | `php artisan storage:link` |
| Erreur 413 à l'envoi d'une affiche | limite PHP trop basse | augmenter `upload_max_filesize` et `post_max_size` (affiches : 5 Mo max) |
| `.env` modifié sans effet | configuration en cache | `php artisan config:clear` |
| Commit refusé par le hook | style Pint non conforme | `php vendor/bin/pint`, `git add`, recommitter |
| Processeur à 100 %, tests ou génération des billets très lents | Xdebug actif dans le PHP en ligne de commande | `composer test`, ou `xdebug.mode=off` (voir 2.9) |

### 2.11 Production : processus à lancer

Contrairement au local, en production :

- `APP_ENV=production`, `APP_DEBUG=false`, base MySQL, vrai serveur SMTP (`MAIL_*`) ;
- `PAYMENT_GATEWAY=maishapay` ou `flexpay` (`fake` est refusé hors local et tests) ;
- installation : `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`,
  `php artisan migrate --force`, `php artisan db:seed --force` (sans données de démo), `php artisan storage:link`,
  puis `php artisan optimize`.

Deux processus doivent tourner en permanence :

```cron
* * * * * cd /chemin/app && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --tries=3 --max-time=3600   # superviser avec Supervisor / systemd
```

Le planificateur expire les commandes non payées (chaque minute), réconcilie les paiements (toutes les 5 minutes) et
envoie les notifications planifiées (dont le rappel J-1) ; la file d'attente envoie les billets et les e-mails d'accès,
et régénère les PDF en échec. **Sans worker, les e-mails de billets ne partent pas.**

### 2.12 Variables clés (`.env.example`)

| Variable | Rôle |
|---|---|
| `APP_ENV` | `local` active la démo et le paiement simulé ; `production` les interdit |
| `PAYMENT_GATEWAY` | `maishapay`, `flexpay` ou `fake` (`fake` refusé hors local/tests) |
| `PAYMENT_CALLBACK_BASE_URL` | URL publique utilisée pour les callbacks (tunnel, proxy) |
| `MOBILE_MONEY_GATEWAY_MODE` | MaishaPay : `0` = test, `1` = production |
| `MOBILE_MONEY_VERIFY_URL` | **Obligatoire** pour MaishaPay : `https://marchand.maishapay.online/api/transaction/rest/v2/check` (« Transaction Lookup », recherche par notre référence). Sans elle, aucun paiement n'est confirmé : MaishaPay ne signe pas ses callbacks |
| `MOBILE_MONEY_CALLBACK_SECRET` / `FLEXPAY_CALLBACK_SECRET` | Secret HMAC des callbacks (en-tête `X-Signature`) |
| `FLEXPAY_MERCHANT`, `FLEXPAY_TOKEN`, `FLEXPAY_PAYMENT_URL`, `FLEXPAY_CHECK_URL` | FlexPay — URL à confirmer avec la documentation marchand |
| `KIMIA_COMMISSION_RATE` | Commission plateforme (0 par défaut : **à valider par la direction**) |
| `KIMIA_RESERVATION_MINUTES` | Durée de réservation des places avant expiration d'une commande non payée (20 par défaut) |
| `KIMIA_MAX_BILLETS_PAR_ACHAT` | Nombre maximal de billets par commande (20 par défaut) |
| `SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD` | Compte super administrateur créé par le seeder (changer le mot de passe par défaut) |
| `ACHAT_URL` | Site public d'achat (liens envoyés aux organisateurs) |
| `SCANNEUR_EMAIL_DOMAIN` | Domaine des comptes contrôleurs générés |
| `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM` | Canal SMS des notifications (vide = SMS désactivé) |
| `CORS_ALLOWED_ORIGINS` | Domaines du site public autorisés à appeler l'API |
| `RATE_LIMIT_*` | Plafonds par minute et par IP de l'API |

---

## 3. Rôles

| Rôle | Accès |
|---|---|
| Super administrateur | Supervision en **lecture seule** : événements, organisateurs, transactions, activités, journal d'audit, notifications. Gère les comptes administrateurs. Ne crée ni ne modifie d'événement |
| Administrateur | Gestion opérationnelle : crée les événements, gère les organisateurs, attribue chaque événement à un organisateur (à la création ou plus tard), transactions, retraits, notifications |
| Organisateur | Ses événements attribués (suspendre / rouvrir), ventes, annulation et renvoi de billets, solde et retraits, scan |
| Contrôleur | Scanner (thème nuit) et historique de ses événements |
| Acheteur | Pas de compte : achète via le site public, reçoit son billet par email et lien mobile |

---

## 4. Processus d'achat (API v1)

```
POST /api/v1/transactions/initier                 → réserve les places, crée la commande
POST /api/v1/transactions/{ref}/valider-paiement  → push Mobile Money au client
POST /api/v1/transactions/callback/{passerelle}   → callback fournisseur (maishapay | flexpay)
GET  /api/v1/transactions/{ref}/confirmation      → état + liens billet (relance une vérification si besoin)
POST /api/v1/transactions/{ref}/email             → (re)envoi du billet à une adresse
GET  /api/v1/transactions/{ref}/download-billet   → PDF
```

Détail des changements pour l'équipe du site public : [`docs/MIGRATION-SITE-PUBLIC.md`](docs/MIGRATION-SITE-PUBLIC.md).

---

## 5. Points à valider avec l'équipe

1. **Commission plateforme** : taux à fixer (`KIMIA_COMMISSION_RATE`), sans quoi le solde organisateur = encaissé − retraits.
2. **FlexPay** : confirmer avec la documentation contractuelle les URL, le champ `type` (« 1 » = Mobile Money) et le format exact du callback ; configurer un secret de signature si FlexPay en propose un.
3. **MaishaPay** : renseigner `MOBILE_MONEY_VERIFY_URL` en production (bloquant).
4. **Remboursements fournisseur** : aucune API de remboursement n'est appelée ; le remboursement reste manuel et tracé.
5. **Site public** : intégrer les changements d'API (champ `email_client`, nouveaux statuts, nouvelle URL de callback).
