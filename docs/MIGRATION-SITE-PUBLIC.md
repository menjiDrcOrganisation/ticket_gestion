# Migration du site public d'achat vers l'API sécurisée

Ce document liste ce que l'équipe du site public (kimiaticket.com) doit adapter.

## 1. Achat direct supprimé

`POST /api/v1/billet/achatBillet` répond désormais **410 Gone**. Utiliser exclusivement :

1. `POST /api/v1/transactions/initier`
2. `POST /api/v1/transactions/{reference}/valider-paiement`
3. Sonder `GET /api/v1/transactions/{reference}/confirmation` toutes les 3 à 5 s jusqu'à `paye: true` (ou `statut: echoue`).

## 2. `POST /transactions/initier`

| Champ | Type | Notes |
|---|---|---|
| `id_evenement` | entier | requis |
| `type_billet` | entier | `id` de la catégorie (`type_billets[].id` dans l'API événements) |
| `nombre_reel` | entier | 1 à 20 (`KIMIA_MAX_BILLETS_PAR_ACHAT`) |
| `nom_complet_client` | texte | requis |
| `numero_client` | texte | 9 à 15 chiffres, `+` accepté |
| `email_client` | email | **nouveau, recommandé** : le billet PDF est envoyé à cette adresse |
| `service` | texte | `MPESA`, `ORANGE`, `AIRTEL`, `AFRIMONEY` |
| `devise` | texte | `CDF` ou `USD` |
| `passerelle` | texte | facultatif : `maishapay` ou `flexpay` (sinon passerelle par défaut) |

Erreurs métier (HTTP 404/409/422) au format :

```json
{ "status": false, "code": "sold_out", "message": "Plus que 3 places dans cette catégorie." }
```

Codes : `event_not_found`, `sales_closed`, `ticket_type_not_found`, `sold_out`, `already_paid`, `active_payment`, `expired`, `stock_released`, `not_payable`.

Les places sont **réservées 20 minutes** dès l'initiation (`transaction.expires_at`).

## 3. `GET /transactions/{reference}/confirmation`

```json
{
  "status": true,
  "numero_commande": "CMD-261124-QGCZOPLCBR",
  "statut": "paye",
  "statut_libelle": "Payé",
  "paye": true,
  "email_envoye": true,
  "code_billet": "KT-278PW8DX3CKS",
  "download_url": "https://…/api/v1/transactions/CMD-…/download-billet",
  "billet_url": "https://…/e-billet/KT-…?signature=…"
}
```

`billet_url` est la page billet mobile (à afficher ou proposer sur l'écran de succès).

Nouveaux statuts de transaction : `en_attente`, `paiement_en_cours`, `paye`, `paye_sans_billet`, `echoue`, `expire`, `annule`, `rembourse`.

## 4. Renvoi du billet par email

`POST /api/v1/transactions/{reference}/email` avec `{ "email": "client@exemple.com" }` (commande payée, 5 envois maximum).

## 5. API événements

- `GET /api/v1/evenements` renvoie uniquement les événements **ouverts, suspendus ou fermés** à venir (pagination : `?page=`, `?per_page=`, `meta`).
- Les brouillons et archivés ne sont plus visibles (404 sur `GET /evenements/{url}`).
- Nouveaux champs : `statut`, `statut_libelle`, `vente_ouverte` (à utiliser pour activer le bouton **Acheter mon billet**), `affiche_url`, `type_billets[].prix_formate`, `type_billets[].disponible`, `type_billets[].places_restantes` (affiché seulement sous 50 : « Plus que 40 places en VIP »).
- Les données personnelles (email, téléphone de l'organisateur, compte contrôleur) ne sont plus exposées.
- `ressource[]` et `type_billets[].pivot` sont conservés pour compatibilité.

## 6. Callbacks fournisseurs (configuration côté passerelles)

| Passerelle | URL de callback |
|---|---|
| MaishaPay | `https://<back-office>/api/v1/transactions/callback/maishapay` (l'ancienne `/api/v1/transactions/callback` reste acceptée) |
| FlexPay | `https://<back-office>/api/v1/transactions/callback/flexpay` |

Si le back-office est derrière un proxy, définir `PAYMENT_CALLBACK_BASE_URL`.

## Idempotence des paiements (décembre 2026)

- `POST /transactions/initier` accepte l'en-tête `Idempotency-Key` (UUID conseillé, 8 à 64 caractères `A-Za-z0-9_-`).
  Même clé et même demande : la commande existante est renvoyée (200 + `Idempotent-Replayed: true`), sans nouvelle réservation.
  Même clé pour une demande différente : 422 `idempotency_conflict`. Garder la clé pour les renvois (timeout, double clic),
  en générer une nouvelle si la commande change ou après un état final.
- `POST /{reference}/valider-paiement` répond 409 avec un `code` :
  `active_payment` (paiement déjà envoyé : continuer de suivre la confirmation), `already_paid` (aller au billet),
  `under_review` (paiement reçu mais incohérent : ne pas repayer, contacter le support).
- `GET /{reference}/confirmation` expose `en_controle` (même sens que `under_review`). Le fournisseur n'y est interrogé
  qu'une fois toutes les 15 s par commande : inutile de suivre plus vite que toutes les 4 s.
