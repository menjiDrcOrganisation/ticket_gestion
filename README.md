# Kimia Ticket — Back-office & API (Ticket Gestion)

Back-office de la billetterie Kimia Ticket (Menji DRC × JOEL II TRAVELS) : événements, catégories de billets,
paiements Mobile Money (MaishaPay, FlexPay), billets PDF à QR code envoyés par email, contrôle d'accès et finances.

Laravel 12 · PHP 8.2+ · Tailwind 3 (structure TailAdmin, charte Kimia Ticket v1) · Alpine.js · Chart.js · DomPDF.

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

## 2. Installation

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
# configurer la base (MySQL en production), le mail, les passerelles de paiement
php artisan migrate --force
php artisan db:seed --force        # types, catégories, super admin (SUPER_ADMIN_*)
php artisan storage:link
```

Démo locale (données réalistes générées par les vrais services) :

```bash
php artisan migrate:fresh --seed   # APP_ENV=local → DemoSeeder inclus
# superviseur@kimiaticket.test / Super12345 · admin@kimiaticket.test / Admin12345 · organisateur@kimiaticket.test / Organi12345
```

### Production — processus à lancer

```cron
* * * * * cd /chemin/app && php artisan schedule:run >> /dev/null 2>&1
```

```bash
php artisan queue:work --tries=3 --max-time=3600   # superviser avec Supervisor / systemd
```

Le planificateur expire les commandes non payées, réconcilie les paiements et envoie les notifications planifiées
(dont le rappel J-1) ; la file d'attente envoie les billets et les e-mails d'accès, et régénère les PDF en échec. **Sans worker, les emails de billets ne partent pas.**

### Variables clés (`.env.example`)

| Variable | Rôle |
|---|---|
| `PAYMENT_GATEWAY` | `maishapay` ou `flexpay` (`fake` refusé hors local/tests) |
| `MOBILE_MONEY_VERIFY_URL` | **Obligatoire** pour MaishaPay : sans elle, aucun paiement n'est confirmé |
| `MOBILE_MONEY_CALLBACK_SECRET` / `FLEXPAY_CALLBACK_SECRET` | Secret HMAC des callbacks (en-tête `X-Signature`) |
| `FLEXPAY_MERCHANT`, `FLEXPAY_TOKEN`, `FLEXPAY_PAYMENT_URL`, `FLEXPAY_CHECK_URL` | FlexPay — URL à confirmer avec la documentation marchand |
| `KIMIA_COMMISSION_RATE` | Commission plateforme (0 par défaut : **à valider par la direction**) |
| `SUPER_ADMIN_EMAIL` | Compte super administrateur (audit, gestion des admins) |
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

---|---|
| Super administrateur | Tout + journal d'audit + gestion des administrateurs |
| Administrateur | Événements, transactions, retraits, portefeuilles, comptes, organisateurs, scan |
| Organisateur | Ses événements (suspendre / rouvrir), ventes, renvoi de billets, solde et retraits, scan |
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
