# Guide fonctionnel — Kimia Ticket

Ce document décrit les fonctionnalités du back-office et de l'API de billetterie, les profils qui les utilisent et les principales règles métier. Le site public de présentation et d'achat est un client distinct : il consomme l'API de ce projet.

## Sommaire

- [Profils et accès](#profils-et-accès)
- [Fonctionnalités administrateur](#fonctionnalités-administrateur)
- [Fonctionnalités organisateur](#fonctionnalités-organisateur)
- [Billets et contrôle d'accès](#billets-et-contrôle-daccès)
- [Parcours acheteur et paiements](#parcours-acheteur-et-paiements)
- [API publique](#api-publique)
- [États métier](#états-métier)
- [Notifications et tâches automatiques](#notifications-et-tâches-automatiques)
- [Sécurité et limites fonctionnelles](#sécurité-et-limites-fonctionnelles)

## Profils et accès

| Profil | Fonctionnalités |
|---|---|
| **Super-administrateur** | Supervise les événements, transactions, finances, demandes, activités et journaux selon ses permissions. Gère les comptes administrateurs et configure les passerelles de paiement. Les opérations métier restent réservées aux administrateurs. |
| **Administrateur** | Gère les événements, organisateurs, types et catégories de billets, demandes, transactions, retraits et campagnes de notification. Consulte les indicateurs et rapports selon ses permissions. |
| **Organisateur** | Consulte et gère ses événements attribués, suit les ventes et billets, suspend ou rouvre une vente, gère ses contrôleurs supplémentaires et soumet des demandes de retrait. |
| **Contrôleur** | Scanne les billets des événements qui lui sont confiés et consulte l'historique correspondant. |
| **Acheteur** | Aucun compte back-office : il achète via le site public et consulte/télécharge son billet à l'aide du lien signé reçu. |

Les pages privées nécessitent une connexion et les rôles/permissions correspondants. Les comptes du back-office sont créés par l'administration ; il n'y a pas d'inscription publique.

## Fonctionnalités administrateur

### Événements

L'administrateur crée un événement avec son nom, son type, ses dates et heures, son lieu, ses ressources (affiche, artiste, description), ses catégories de billets et leurs tarifs. Il peut rechercher un organisateur existant par e-mail ou en créer un pendant l'attribution.

Un événement sans organisateur reste en brouillon et sa vente ne peut pas être ouverte. Depuis la liste et la fiche, l'administrateur peut :

- rechercher, filtrer par statut, type, attribution et période, puis consulter les fiches ;
- consulter les statistiques, le stock par catégorie, les ventes et scans récents ;
- modifier les informations de l'événement et ses tarifs. Le prix d'une catégorie déjà vendue est verrouillé ; le stock ne peut pas descendre sous les places vendues ;
- attribuer ou changer l'organisateur selon les règles liées aux ventes ;
- changer le statut dans le respect du cycle de vie, renvoyer les accès de l'événement et du contrôleur principal ;
- archiver ou supprimer un événement lorsque les règles métier le permettent ;
- télécharger le rapport financier et commercial détaillé en PDF, ou imprimer le rapport de la liste des événements.

### Types et catégories de billets

- **Types d'événement** : référentiel utilisé pour classer les événements.
- **Types de billet** : catégories réutilisables, par exemple Standard, VIP ou Invitation. Une catégorie inactive n'est pas proposée aux nouvelles ventes ; l'historique de billets existants reste conservé.
- **Tarifs d'un événement** : prix, devise et stock initial/restant associés à une catégorie pour cet événement.
- **Modèles PDF** : aperçu des billets de démonstration Standard, VIP et Invitation, sans créer de vente réelle.

### Transactions et paiements

La liste des transactions est filtrable et paginée. La fiche d'une transaction montre son état, le client, l'événement, la passerelle, les références et la chronologie des événements de traitement.

Selon l'état et les droits, l'administrateur peut demander une nouvelle vérification du paiement auprès de la passerelle, régénérer le billet manquant après confirmation, renvoyer le billet par e-mail ou enregistrer un remboursement effectué hors plateforme.

Le remboursement n'appelle pas d'API de remboursement du fournisseur. Il exige une référence et un motif ; le billet est annulé. L'administrateur peut choisir de remettre les places en vente. Le rapport de transactions est filtrable par période et présente les montants distinctement par devise et passerelle.

### Finances et retraits

- **Portefeuilles** : suivi des ventes et montants CDF/USD par événement et organisateur ; un rapport peut être imprimé ou enregistré en PDF depuis le navigateur.
- **Demandes de retrait** : consultation, filtrage et décision. L'administrateur approuve avec une référence de transfert ou refuse avec un motif. Une demande déjà traitée ne peut pas être traitée une seconde fois.
- **Paramètres de paiement** : le super-administrateur choisit les passerelles actives et la passerelle par défaut pour les nouveaux achats. Une passerelle ne peut pas être activée si sa configuration requise manque. Les transactions existantes gardent leur passerelle d'origine.

Les montants en USD et en CDF ne sont jamais additionnés. Les encaissements sont également présentés séparément par passerelle.

### Demandes et comptes

- Les demandes de création d'événement reçues par l'API sont consultables, filtrables, modifiables et clôturables par les administrateurs ; un rapport des demandes peut être imprimé.
- Les administrateurs gèrent les organisateurs et les comptes autorisés. La gestion des comptes administrateurs est réservée au super-administrateur.
- Les accès d'un nouvel utilisateur peuvent être temporaires et exiger un changement de mot de passe à la première connexion.
- Chaque utilisateur peut mettre à jour les informations de son profil et son mot de passe.

### Tableau de bord, audit et rapports

Le tableau de bord administratif présente les indicateurs commerciaux et opérationnels : chiffre d'affaires par devise, billets et commandes payés, évolution par période, remplissage, présence aux scans, remboursements, transactions en attente et alertes de traitement. Les résultats peuvent être filtrés par événement et période.

Le journal d'audit trace les actions sensibles et leur auteur. Les campagnes disposent d'un rapport d'envoi. Les rapports de liste du back-office sont imprimables via le navigateur ; le rapport détaillé d'un événement est téléchargé directement comme fichier PDF.

## Fonctionnalités organisateur

L'organisateur ne consulte et ne gère que les événements qui lui sont attribués.

- **Mes événements** : consulter les statuts, catégories, stocks et contrôleurs.
- **Statistiques** : filtrer le tableau de bord sur un événement ou consulter l'ensemble de ses événements. Les indicateurs séparent les ventes CDF et USD, les billets vendus, les entrées scannées, le remplissage, les ventes récentes et les passages.
- **Rapport PDF** : télécharger le rapport détaillé d'un événement depuis sa liste ou depuis le tableau de bord après avoir sélectionné cet événement.
- **Ventes et billets** : rechercher et consulter les billets, télécharger/régénérer leur PDF et renvoyer le billet au client. L'annulation suit les règles de propriété et de scan.
- **Vente** : suspendre une vente ouverte ou rouvrir une vente suspendue. Les billets, réservations, scans et statistiques ne sont pas effacés par une suspension.
- **Contrôleurs supplémentaires** : créer des comptes, leur confier ses événements, modifier ou désactiver leur accès et réinitialiser leur mot de passe. Un contrôleur ayant déjà scanné est désactivé afin de préserver son historique.
- **Solde et retraits** : consulter les soldes CDF/USD et demander un retrait dans la limite du montant disponible. Les demandes en attente sont prises en compte dans le solde mobilisable.

## Billets et contrôle d'accès

Le scanner permet de saisir ou lire un code, de prévisualiser sa validité puis de confirmer le nombre d'entrées consommées. Chaque opération conserve l'événement, le contrôleur, l'heure, le résultat, la quantité et, le cas échéant, le motif du refus.

L'historique est filtrable par événement, période, résultat et code. Un contrôleur ne voit que les événements qui lui sont confiés. Le rapport des contrôles peut être imprimé ou enregistré en PDF.

Un billet est généré en PDF avec un code non devinable et un QR code. L'acheteur peut également ouvrir une page mobile et télécharger le PDF grâce au lien signé envoyé après confirmation du paiement. Les catégories reconnues comme VIP ou Invitation utilisent leur variante de billet correspondante.

Un billet annulé ne peut pas être accepté au scan. L'annulation d'un billet déjà scanné est refusée.

## Parcours acheteur et paiements

1. Le site public demande la liste des événements visibles et leurs catégories disponibles.
2. L'acheteur choisit l'événement, la catégorie, la quantité, la devise et l'opérateur Mobile Money, puis fournit ses coordonnées.
3. L'API crée une transaction et réserve le stock pendant la durée configurée (20 minutes par défaut).
4. La validation de la commande lance la demande de paiement auprès de la passerelle.
5. Le callback est vérifié et le paiement réconcilié avec le fournisseur. Un paiement n'est confirmé que si le statut, le montant et la devise sont cohérents.
6. En cas de confirmation, le billet est généré et envoyé par e-mail. Le client peut aussi consulter le statut ou télécharger son billet depuis le site public.

Les passerelles disponibles sont MaishaPay, FlexPay et une passerelle simulée réservée au développement et aux tests. Les opérateurs pris en charge par l'application sont M-Pesa, Orange, Airtel et Afrimoney, selon la passerelle activée et sa configuration.

Les demandes sont idempotentes : une nouvelle tentative avec la même clé et les mêmes données ne crée pas une deuxième réservation. Un paiement déjà lancé ou reçu doit être suivi au lieu d'être initié une seconde fois.

## API publique

L'API versionnée est consommée par le site d'achat distinct du back-office :

| Endpoint | Usage |
|---|---|
| `GET /api/v1/evenements` | Énumérer les événements publics avec pagination. |
| `GET /api/v1/evenements/{short_url}` | Charger le détail public d'un événement et ses catégories. |
| `POST /api/v1/demande-evenement` | Envoyer une demande de création d'événement. |
| `GET /api/v1/transactions/passerelles` | Obtenir les passerelles proposées/configurées. |
| `POST /api/v1/transactions/initier` | Créer une commande et réserver le stock. |
| `POST /api/v1/transactions/{reference}/valider-paiement` | Démarrer le paiement Mobile Money. |
| `GET /api/v1/transactions/{reference}/recapitulatif` | Obtenir le récapitulatif de commande. |
| `GET /api/v1/transactions/{reference}/confirmation` | Consulter le statut de paiement et les liens de billet. |
| `POST /api/v1/transactions/callback/{gateway}` | Recevoir un callback de passerelle. |
| `POST /api/v1/transactions/{reference}/email` | Demander le renvoi du billet à une adresse. |
| `GET /api/v1/transactions/{reference}/download-billet` | Télécharger le billet d'une commande payée. |

L'ancien endpoint direct `POST /api/v1/billet/achatBillet` est désactivé (réponse `410 Gone`). Tout nouvel achat doit utiliser le processus transactionnel. Les contrats, champs, statuts, exemples JSON et règles d'idempotence sont détaillés dans [la note de migration du site public](MIGRATION-SITE-PUBLIC.md).

## États métier

### Événement

| État | Description | Vente | Scan |
|---|---|---:|---:|
| Brouillon | Événement non publié ou en préparation. | Non | Non |
| Ouvert | Billetterie accessible si un organisateur et du stock sont disponibles. | Oui | Oui |
| Suspendu | Vente temporairement interrompue ; l'historique est conservé. | Non | Oui |
| Fermé | Vente terminée. | Non | Oui |
| Archivé | Événement conservé dans l'historique. | Non | Non |

Transitions principales : brouillon → ouvert ou archivé ; ouvert ↔ suspendu ; ouvert ou suspendu → fermé ; fermé → archivé. L'organisateur peut uniquement suspendre et rouvrir ses ventes.

### Transaction

| État | Signification |
|---|---|
| En attente | Commande créée, paiement pas encore démarré. |
| Paiement en cours | Demande envoyée au fournisseur ; attendre sa confirmation. |
| Payé | Paiement confirmé et traitement normal. |
| Payé — billet à générer | Paiement reçu, génération du billet à rétablir depuis le back-office. |
| Échoué | Paiement refusé ou incohérent ; consulter l'historique avant toute nouvelle tentative. |
| Expiré | Délai de réservation dépassé sans paiement confirmé. |
| Annulé | Commande annulée. |
| Remboursé | Remboursement saisi et tracé dans le back-office. |

Les états payés incluent `paye` et `paye_sans_billet`. Le chiffre d'affaires ne compte que les paiements confirmés ; les montants restent séparés par devise. Une commande en attente peut réserver du stock jusqu'à sa libération automatique.

### Billet et retrait

- **Billet** : valide, utilisé ou annulé. Le scan consomme les entrées encore disponibles.
- **Retrait** : en attente, approuvé ou refusé. L'approbation requiert une référence de paiement ; le refus requiert un motif.

## Notifications et tâches automatiques

Les administrateurs autorisés peuvent créer des campagnes e-mail et/ou SMS à destination des acheteurs d'un événement, des organisateurs, d'un groupe existant ou d'un nouveau groupe de contacts. Une campagne peut être envoyée immédiatement ou planifiée ; l'historique suit le résultat par destinataire et par canal. Une campagne planifiée peut être annulée avant traitement.

Des notifications automatiques sont également prévues lors de la création ou de l'attribution d'un événement, de changements de date ou de lieu et de l'achat confirmé (SMS si configuré ; l'e-mail d'achat contient le billet).

Le planificateur expire les commandes non payées, réconcilie les paiements et traite les notifications planifiées. Le worker de file d'attente envoie les e-mails et traite la génération/régénération des billets. En production, le planificateur et le worker doivent être actifs en permanence ; voir [le guide d'installation et d'exploitation](../README.md#211-production--processus-à-lancer).

## Sécurité et limites fonctionnelles

- Les actions sensibles sont journalisées. Les organisateurs et contrôleurs sont limités à leurs événements ; les actions sur les billets sont également vérifiées par policy.
- Les achats, callbacks, scans, connexions et API publiques sont soumis à des limites de débit.
- Un callback ne suffit pas à confirmer un paiement : la vérification fournisseur et la cohérence du montant/devise sont nécessaires.
- Les remboursements sont enregistrés manuellement : aucun remboursement n'est déclenché automatiquement chez MaishaPay ou FlexPay.
- Les événements ayant enregistré des ventes ne peuvent pas être supprimés comme un événement sans vente. Les historiques de transactions, billets et scans sont conservés selon les règles d'archivage et d'annulation.
- Les rapports de liste sont des pages imprimables. Le rapport d'un événement est un téléchargement PDF natif.
- Les commandes de démarrage, tests, configuration de production et variables d'environnement sont documentés dans le [README](../README.md).
