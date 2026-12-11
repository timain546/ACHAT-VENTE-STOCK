# TODO — Vérifications manuelles du module ACHAT

Checklist complète, de la demande d'achat à la facturation / au paiement.
Le détail des manipulations et les requêtes SQL de contrôle sont dans
[`backend/TESTS_MANUELS.md`](backend/TESTS_MANUELS.md).

> L'agent n'exécute aucune commande base de données. Toutes les commandes SQL
> ci-dessous sont à lancer **par vous** dans `psql`.

---

## A. Installation et démarrage

- [ ] Créer la base : `createdb -U postgres gestion_achat`
- [ ] Exécuter le schéma :
      `psql -U postgres -d gestion_achat -v ON_ERROR_STOP=1 -f backend/database/schema.sql`
- [ ] Renseigner les lignes `database.default.*` dans `backend/.env`
      (hôte, base, utilisateur, mot de passe, `DBDriver = Postgre`, port `5432`)
- [ ] Vérifier `app.baseURL = 'http://localhost:5000'`
- [ ] `cd backend && composer install`
- [ ] `php spark serve --port 5000`
- [ ] Ouvrir <http://localhost:5000> et vérifier la page de connexion

## B. Socle : authentification, rôles, référentiels

- [ ] Se connecter avec chacun des 8 comptes (`admin`, `demandeur`, `acheteur`,
      `approbateur1/2/3`, `magasinier`, `finance`), mot de passe `Passw0rd!`
- [ ] Vérifier qu'un mauvais mot de passe est refusé
- [ ] Vérifier qu'un utilisateur non connecté est redirigé vers `/login`
- [ ] Vérifier qu'un rôle non autorisé reçoit une page **403**
      (ex. `demandeur` qui ouvre `/achats/factures`)
- [ ] Vérifier que la navigation masque les menus non autorisés
- [ ] En `admin` : **Référentiels** affiche utilisateurs, rôles, fournisseurs,
      articles, taux de TVA, centres de coût, budgets, seuils, paramètres
- [ ] Créer un fournisseur, un article, un taux de TVA, un centre de coût de test
- [ ] Modifier un paramètre (`APPROVAL_CUMULATIVE`, `APPROVAL_AMOUNT_BASE`, etc.)
      puis le remettre à sa valeur initiale
- [ ] Vérifier que la consultation de l'**Audit** est réservée à `ADMIN`

## C. Demande d'achat (DA)

- [ ] En `demandeur` : créer une DA (centre de coût, date, besoin, justification,
      article, quantité, prix estimé)
- [ ] Vérifier la référence `DA-2026-0001` (ou suivante) et le statut `BROUILLON`
- [ ] Modifier la DA tant qu'elle est en brouillon
- [ ] Soumettre la DA → statut `SOUMIS`, lignes verrouillées
- [ ] Vérifier qu'une DA soumise n'est plus modifiable
- [ ] Tester l'annulation d'une DA en brouillon (statut `ANNULE`, pas de suppression)
- [ ] Dupliquer une DA rejetée/annulée en nouveau brouillon
- [ ] Vérifier les champs obligatoires (validation serveur) : centre, date, besoin,
      justification, au moins une ligne, quantité > 0

## D. Pro-formas et comparaison

- [ ] En `acheteur` : saisir **deux** pro-formas pour la même DA
      (ex. Alpha 10 000 Ar / 5 j et Beta 9 500 Ar / 15 j)
- [ ] Ouvrir l'écran de **comparaison** et vérifier prix, délais, qualité, conditions
- [ ] Retenir l'offre **la moins chère** → pas de justification obligatoire
- [ ] Retenir une offre **plus chère** sans justification → refus
- [ ] Retenir une offre plus chère **avec** justification → accepté
- [ ] Vérifier que `purchase_request.total_ht` reprend le total de la pro-forma retenue
- [ ] Vérifier le contrôle du nombre minimum de pro-formas (`MIN_PROFORMAS`)

## E. Contrôle budgétaire

- [ ] En `finance` : lancer le contrôle budget sur la DA
- [ ] Vérifier `budget_check.status = OK` et `available_amount` cohérent
- [ ] Réduire un budget puis vérifier un contrôle `INSUFFISANT`
- [ ] Vérifier que l'approbation est bloquée sans contrôle budget
      (`BUDGET_CHECK_REQUIRED = true`)
- [ ] Remettre le budget initial après le test

## F. Approbations et seuils

- [ ] `approbateur1` approuve une DA de 1 000 000 Ar (N1 seul)
- [ ] Vérifier `purchase_request.status = APPROUVE` et la ligne `approval_step`
- [ ] Rejeter une DA avec motif → statut `REJETE`, motif conservé
- [ ] Tenter un rejet sans motif → refus
- [ ] **Créateur = approbateur** : requête forgée → 403 puis, avec double rôle,
      refus métier « Le créateur du document ne peut pas être son approbateur. »
- [ ] Tenter N2 avant N1 → refus
- [ ] Faire approuver deux niveaux par la même personne → refus
- [ ] Seuils **cumulatifs** :
  - [ ] 1 000 000 Ar → N1
  - [ ] 1 000 001 Ar → N1 puis N2
  - [ ] 5 000 000 Ar → N1 puis N2
  - [ ] 5 000 001 Ar → N1 puis N2 puis N3
- [ ] Seuils **non cumulatifs** (`APPROVAL_CUMULATIVE = false`) :
  - [ ] 1 000 000 Ar → N1
  - [ ] 1 000 001 Ar → N2
  - [ ] 5 000 000 Ar → N2
  - [ ] 5 000 001 Ar → N3
- [ ] Base **TTC** (`APPROVAL_AMOUNT_BASE = TTC`) : vérifier que le seuil est calculé
      sur le TTC, puis remettre `HT`

## G. Bon de commande (BC) et avenants

- [ ] En `acheteur` : créer un BC depuis une DA approuvée
- [ ] Vérifier que prix/fournisseur sont préremplis depuis la pro-forma retenue
- [ ] Vérifier que la quantité commandée ne dépasse pas le reliquat de la DA
- [ ] Soumettre puis approuver le BC (même moteur d'approbation que la DA)
- [ ] Vérifier `DA → COMMANDE` quand toutes les lignes sont entièrement commandées
- [ ] Vérifier qu'un **BC approuvé ne crée aucun `stock_movement`**
- [ ] Modifier un BC après approbation → avenant / nouvelle version
- [ ] Vérifier l'archivage JSONB de l'ancienne version (`purchase_order_version`)
- [ ] Augmenter prix/quantité/montant → nouvelle validation exigée
- [ ] Réceptions bloquées pendant la validation de l'avenant
- [ ] Rejeter l'avenant → restauration de la version précédente
- [ ] Vérifier qu'un avenant ne descend pas sous la quantité déjà acceptée
- [ ] Clôturer un BC manuellement (avec motif) → `CLOTURE`
- [ ] Annuler un BC → `ANNULE` (pas de suppression physique)

## H. Réceptions et contrôle qualité

- [ ] En `magasinier` : créer une réception sur un BC approuvé
- [ ] Saisir **reçu 60 / accepté 55 / refusé 5** + motif de refus obligatoire
- [ ] Vérifier la contrainte `reçu = accepté + refusé + quarantaine`
- [ ] Valider la réception → `VALIDEE`
- [ ] Vérifier **55 en stock** (`stock_movement` : 1 ligne `RECEPTION`)
- [ ] Vérifier **reliquat 45** et `reception_status = PARTIEL`
- [ ] **Revalider la même réception** (double clic / POST forgé) →
      **aucun nouveau mouvement** (compteur = 1)
- [ ] Vérifier qu'une réception validée n'est plus modifiable
- [ ] Réceptionner le reliquat → `reception_status = TOTAL`, BC `CLOTURE` possible
- [ ] Activer `QUARANTINE_ENABLED` et tester la quarantaine
      (libération / refus de quarantaine, motifs obligatoires)
- [ ] Vérifier le cumul accepté + quarantaine ≤ commandé

## I. Retours fournisseurs

- [ ] En `magasinier` : créer un retour sur des quantités acceptées
- [ ] Vérifier quantité ≤ `acceptée − déjà retournée` et motif obligatoire
- [ ] Valider le retour → un mouvement `RETOUR_FOURNISSEUR` est créé
- [ ] Vérifier que le reliquat du BC **n'est pas rouvert**
- [ ] Vérifier `purchase_order_line.returned_qty` mis à jour
- [ ] Revalider le retour → aucun doublon de mouvement

## J. Factures et rapprochement 3 pièces

- [ ] En `finance` : saisir une facture rattachée à un BC approuvé/clôturé
- [ ] Facture de **60** alors que 55 acceptés → statut **BLOQUEE**
- [ ] Vérifier `invoice_match_result` : `qty_status = ECHEC`, `overall_status = ECHEC`
- [ ] Rejeter la facture bloquée avec motif → `REJETEE`
- [ ] Saisir une facture de **55** × 10 000 → **550 000 HT + 110 000 TVA = 660 000 TTC**
- [ ] Valider → `VALIDEE` et `A_PAYER`
- [ ] Vérifier `purchase_order_line.invoiced_qty = 55`
- [ ] Ressaisir le **même numéro** de facture → refus (anti-doublon)
- [ ] Tester un écart de **prix** hors tolérance → facture bloquée
- [ ] Tester un taux de **TVA** différent du BC → facture bloquée
- [ ] Tester une **exception motivée** par un autre utilisateur FINANCE → validée
- [ ] Tenter l'exception par le **créateur** de la facture → refus
- [ ] Annuler une facture validée non payée → `ANNULEE` (pas de suppression)
- [ ] Vérifier que seules les quantités acceptées − retournées − déjà facturées
      sont facturables

## K. Avoirs fournisseurs

- [ ] Générer un avoir automatique via un retour sur quantité déjà facturée
- [ ] Vérifier l'avoir en `BROUILLON` / `VALIDEE`
- [ ] Valider l'avoir → `VALIDEE`
- [ ] Imputer l'avoir sur une facture non soldée → `IMPUTEE`, reste dû diminué
- [ ] Vérifier que si la facture est déjà **SOLDEE**, l'avoir reste `VALIDEE`
      (non imputé) et ne modifie pas le reste dû
- [ ] Vérifier qu'un avoir imputé ne dépasse pas le reste dû

## L. Paiements

- [ ] En `finance` : créer un paiement partiel de **400 000 Ar**
- [ ] Affecter le paiement à la facture → statut `PARTIELLEMENT_PAYEE`
- [ ] Vérifier le reste dû = 260 000 Ar
- [ ] Créer un second paiement de **260 000 Ar** → statut `SOLDEE`, reste dû 0
- [ ] Tenter d'affecter plus que le montant du paiement → refus
- [ ] Tenter d'affecter plus que le reste dû → refus
- [ ] Vérifier qu'une facture non `VALIDEE` n'est pas payable
- [ ] Vérifier qu'un paiement peut couvrir **plusieurs factures** du même fournisseur
- [ ] Vérifier `reste dû = TTC − affectations − avoirs imputés`

## M. Audit et traçabilité

- [ ] Vérifier que chaque action ci-dessus apparaît dans le journal d'audit
      avec **utilisateur** et **horodatage**
- [ ] Vérifier les actions clés : `CREATION_DA`, `SOUMISSION_DA`, `SAISIE_PROFORMA`,
      `SELECTION_PROFORMA`, `CONTROLE_BUDGET`, `APPROBATION_DA`, `CREATION_BC`,
      `APPROBATION_BC`, `VALIDATION_RECEPTION`, `FACTURE_BLOQUEE`,
      `VALIDATION_FACTURE`, `CREATION_PAIEMENT`, `VALIDATION_RETOUR`, etc.
- [ ] Vérifier que `audit_log` refuse `UPDATE` et `DELETE` (triggers)
- [ ] Vérifier que `approval_step` refuse `UPDATE` et `DELETE` (triggers)
- [ ] Vérifier qu'aucun document métier ne peut être supprimé physiquement
      (DA, BC, réception, retour, facture, avoir, paiement)

## N. Calculs, contraintes et robustesse

- [ ] Vérifier les arrondis HT/TVA/TTC sur plusieurs lignes et taux
- [ ] Vérifier que les montants/quantités sont des `NUMERIC` (pas de `float`)
- [ ] Vérifier les dates `TIMESTAMPTZ` et l'affichage français
- [ ] Tester les validations serveur (champs vides, quantités négatives,
      montants négatifs, dates incohérentes)
- [ ] Vérifier la protection **CSRF** sur tous les formulaires POST
- [ ] Vérifier l'échappement `esc()` (pas d'injection HTML dans les libellés)
- [ ] Vérifier les contraintes `CHECK` de statuts, quantités et montants
- [ ] Vérifier les clés étrangères et index (requêtes `\d` dans `psql`)

## O. Tests unitaires (sans base de données)

- [ ] `cd backend && composer install`
- [ ] `vendor/bin/phpunit --testsuite App`
- [ ] Vérifier le vert sur : `DecimalTest`, `TotalsCalculatorTest`,
      `ApprovalPolicyTest`, `MatchPolicyTest`

## P. Scénario d'acceptation complet (README §7)

- [ ] Dérouler les 11 étapes de `backend/TESTS_MANUELS.md` §1
- [ ] Vérifier le tableau récapitulatif §6 : **13/13 critères validés**

---

## Critères de sortie

Le module est accepté lorsque :

1. Le scénario §7 passe de bout en bout **sans intervention SQL manuelle**
   (hors requêtes de vérification en lecture).
2. Une réception validée n'augmente le stock **qu'une seule fois**.
3. Un BC approuvé ne crée **aucun** mouvement de stock.
4. Toute action sensible est **autorisée, horodatée et auditée**.
5. Les seuils d'approbation sont **configurables** et respectés dans les deux modes.
6. Aucun document métier n'est supprimé physiquement.
