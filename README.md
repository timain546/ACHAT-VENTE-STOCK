# Module ACHAT : spécification de développement

Projet global : **Achat – Vente – Stock – Inventaire**, « une seule chaîne de données fiable ».
Stack : **CodeIgniter 4 (PHP)** + **PostgreSQL**. Le squelette CI4 existe déjà dans `backend/`.

Légende : les règles **[SUJET]** viennent du cahier des charges et sont obligatoires. Les points **[CHOIX]** précisent ce que le sujet ne dit pas. En cas de doute ou de contradiction, pose la question au lieu d'inventer.

---

## 0. Règles de travail (à respecter absolument)

### Base de données : c'est MOI qui la manipule
- **N'exécute JAMAIS** de commande qui touche la base : `psql`, `createdb`, `dropdb`, `php spark migrate`, `php spark db:seed`, `php spark db:create`, ni de script ou test qui s'y connecte.
- **N'utilise pas les migrations ni les seeders CI4.**
- Écris tout le SQL (tables, contraintes, index, triggers, données de départ) dans **`backend/database/schema.sql`**. Je l'exécuterai moi-même.
- Toute modification ultérieure du schéma va dans un nouveau fichier `backend/database/update_001.sql`, `update_002.sql`, etc. Préviens-moi à chaque fois.
- `schema.sql` vise une base vide, est encadré par `BEGIN; ... COMMIT;` et ne contient aucun `DROP DATABASE`.
- Ne mets aucun mot de passe réel dans le code. N'écrase pas mon `.env` : indique-moi les lignes à ajouter.

Commandes que j'exécuterai (à rappeler en tête de `schema.sql`) :
```bash
createdb -U postgres gestion_achat
psql -U postgres -d gestion_achat -v ON_ERROR_STOP=1 -f backend/database/schema.sql
```

### Périmètre
- **Uniquement le module ACHAT.**
- Ne développe **pas** les modules Vente, Stock ou Inventaire (aucun écran, aucune route).
- **[CHOIX]** Seule exception : une table journal `stock_movement`, alimentée par la réception et le retour fournisseur. Elle est nécessaire pour respecter le sujet et servira de point d'entrée au futur module Stock.

### Méthode
- Travaille dans `backend/`. Lis d'abord le squelette existant (version CI4 et PHP, `composer.json`, config) et réutilise-le.
- Avance **phase par phase** (section 9) et arrête-toi à la fin de chaque phase pour que je valide.
- **[CHOIX]** Interface en vues CI4 rendues côté serveur (Bootstrap), en français.
- **[CHOIX]** Authentification par session simple (`password_hash` / `password_verify`), sans CodeIgniter Shield (qui impose ses migrations).

---

## 1. Le besoin [SUJET]

| | |
|---|---|
| Problème | Excel et emails dispersés : doublons, erreurs, absence de traçabilité |
| Objectif | Centraliser les documents et relier chaque mouvement à son origine |
| Exigence | Toute action sensible est **autorisée, horodatée et auditée** |
| Critère | Une réception validée augmente le stock **une seule fois** |

**Un écran CRUD ne suffit pas : chaque transition doit respecter le métier.**

Flux Achats :
`DA → pro-forma fournisseur → approbation → BC → réception → facture → paiement`
(DA = demande d'achat, BC = bon de commande, BL = bon de livraison)

---

## 2. Rôles [CHOIX]

| Rôle | Peut |
|---|---|
| DEMANDEUR | Créer et soumettre des DA |
| ACHETEUR | Saisir et comparer les pro-forma, créer les BC et avenants |
| APPROBATEUR_N1 / N2 / N3 | Approuver ou rejeter selon le niveau |
| MAGASINIER | Saisir et valider les réceptions et retours |
| FINANCE | Vérifier le budget, gérer factures, litiges, avoirs, paiements |
| ADMIN | Utilisateurs, référentiels, paramètres, consultation de l'audit |

Les droits sont vérifiés **côté serveur** (filtres + services). Masquer un bouton ne suffit pas.

---

## 3. Processus et règles métier

### 3.1 Demande d'achat et consultation
**[SUJET]**
- Le demandeur saisit : besoin (article), quantité, date souhaitée, centre de coût, justification.
- L'acheteur collecte les pro-forma et compare **prix, délais, qualité, conditions**.
- La Finance confirme la disponibilité budgétaire avant engagement, selon la politique.
- DA soumise → approuvée ou rejetée ; **conserver le motif et l'historique**.
- Exemple : 100 unités à 10 000 Ar, ou à 9 500 Ar avec un délai plus long.

**[CHOIX]**
- Pendant l'état `SOUMIS` : consultation, choix d'une pro-forma par DA, contrôle budget, puis approbations.
- Un écran de comparaison affiche les pro-forma côte à côte.
- Si la pro-forma retenue n'est pas la moins chère, une justification est obligatoire.
- Budget disponible = budget du centre de coût pour l'exercice − montants des DA `APPROUVE` ou `COMMANDE`.
- Après soumission, les lignes de la DA sont verrouillées. Une DA rejetée est définitive mais peut être dupliquée en brouillon.

### 3.2 Workflow d'approbation
**[SUJET]**
- États : `BROUILLON → SOUMIS → APPROUVE | REJETE`, puis `APPROUVE → COMMANDE`.
- Seuils (exemple pédagogique) : **N1 ≤ 1 000 000 Ar ; N2 jusqu'à 5 000 000 Ar ; N3 au-delà**.
- **Le créateur ne peut pas être l'approbateur**, contrôlé côté serveur.
- Table : `approval_step(document_id, level, approver_id, decision, decided_at)`.
- **Les seuils et le caractère cumulatif des validations sont configurables** (en base, jamais en dur).

**[CHOIX]**
- Ajouter à `approval_step` : `document_type` (DA ou BC), `document_version`, `motif`.
- Cumulatif (par défaut) : un montant de niveau N3 exige N1, puis N2, puis N3. Non cumulatif : N3 seul.
- Une même personne ne valide pas deux niveaux d'un même document.
- Montant de référence : HT par défaut (paramétrable HT/TTC).
- Motif obligatoire en cas de rejet.

### 3.3 Bon de commande fournisseur
**[SUJET]**
- Transformer les lignes de DA **approuvées** en BC et **conserver leur origine**.
- Contenu : fournisseur, prix convenu, délai, taxes, quantités, conditions.
- **Un BC approuvé ne crée aucun stock physique.**
- Modification après approbation : **avenant / nouvelle version**, et nouvelle validation si nécessaire.

**[CHOIX]**
- États : `BROUILLON → SOUMIS → APPROUVE | REJETE`, puis `CLOTURE` ou `ANNULE`. État de réception séparé : `NON_RECU`, `PARTIEL`, `TOTAL`.
- Le BC suit le même moteur d'approbation que la DA.
- Prix et fournisseur préremplis depuis la pro-forma retenue.
- Le cumul commandé d'une ligne de DA ne dépasse pas sa quantité approuvée. La DA passe à `COMMANDE` quand toutes ses lignes sont entièrement commandées.
- L'ancienne version est archivée (instantané JSONB, motif, auteur, date).
- Nouvelle validation si le prix, la quantité ou le montant augmente. Réceptions bloquées pendant cette validation ; si elle est rejetée, la version précédente est restaurée.
- Un avenant ne descend jamais sous la quantité déjà acceptée. Un changement de fournisseur impose un nouveau BC.

### 3.4 Réception partielle et contrôle qualité
**[SUJET]**
- Comparer **BC, BL fournisseur et quantités réellement reçues**.
- Distinguer **reçu, accepté, refusé** ; gérer le **reliquat** et la clôture.
- **Seule la quantité acceptée devient disponible** ; quarantaine séparée si utilisée.
- `receipt_line` référence `purchase_order_line` ; le **cumul accepté est contrôlé**.
- Exemple : BC 100, reçu 60 dont 5 refusés → **55 disponibles, reliquat 45**.

**[CHOIX]**
- `reçu = accepté + refusé + quarantaine` (contrainte `CHECK`). Motif obligatoire si refus ou quarantaine.
- `reliquat = commandé − cumul accepté`. Le cumul (accepté + quarantaine) ne dépasse pas le commandé.
- Quarantaine désactivée par défaut ; si activée, prévoir sa libération ou son refus.
- Clôture automatique à reliquat 0, ou manuelle avec motif.
- Réception : `BROUILLON → VALIDEE`. Une réception validée n'est plus modifiable (correction par retour fournisseur).

**Validation unique (critère d'acceptation [SUJET])** :
1. Transaction SQL.
2. `SELECT ... FOR UPDATE` sur la réception, le BC et ses lignes.
3. `UPDATE ... SET status='VALIDEE' WHERE id=? AND status='BROUILLON'` ; si aucune ligne n'est modifiée, annuler.
4. Insérer les mouvements dans `stock_movement`, avec contrainte `UNIQUE (source_type, source_line_id, movement_type)`.
5. Mettre à jour les cumuls, écrire l'audit, `COMMIT`.

Un double clic, un rechargement ou deux requêtes simultanées ne doivent produire qu'un seul mouvement.

### 3.5 Rapprochement à trois pièces (3-way match)
**[SUJET]**
- Comparer **BC, réception acceptée et facture fournisseur, ligne par ligne**.
- Tolérances de prix ou quantité selon la politique ; **hors seuil = facture bloquée**.
- La Finance résout le litige, autorise une **exception motivée**, puis comptabilise et paie.
- Suivre les **quantités déjà facturées** et **éviter les doublons** de facture fournisseur.
- Exemple : 55 acceptées, facture de 60 → bloquer les 5 excédentaires selon la règle retenue.

**[CHOIX]**
- Quantité facturable = acceptée − retournée − déjà facturée (factures validées).
- Tolérances paramétrables, 0 % par défaut. Bloquer si : écart de prix (en plus ou en moins) hors tolérance, quantité facturée en excès, ou taux de TVA différent du BC.
- Règle retenue : **toute la facture est bloquée**. La Finance peut la rejeter ou autoriser une exception (motif obligatoire, par une autre personne que celle qui a saisi la facture).
- Conserver le résultat du rapprochement de chaque ligne. Le recalculer sous verrou au moment de la validation.
- Anti-doublon : index unique sur (fournisseur, numéro de facture normalisé), hors factures annulées ou rejetées.

### 3.6 Facture, paiement, retour
**[SUJET]**
- Calculer **HT, TVA, TTC** ; **conserver les taux et prix historiques**.
- Un paiement peut être **partiel** ; les affectations aux factures sont distinctes.
- Retour fournisseur = **sortie tracée** ; avoir fournisseur selon la situation.
- Statuts : **à payer, partiellement payée, soldée** ; **distinguer validation et règlement**.
- Exemple : 55 × 10 000 = 550 000 Ar HT ; TVA illustrative 20 % = 110 000 Ar (TTC 660 000 Ar).

**[CHOIX]**
- Deux colonnes distinctes :
  - `validation_status` : `BROUILLON`, `BLOQUEE`, `VALIDEE`, `REJETEE`, `ANNULEE`
  - `payment_status` : `A_PAYER`, `PARTIELLEMENT_PAYEE`, `SOLDEE`
- Prix et taux sont **copiés** dans les lignes de BC et de facture (jamais relus depuis le référentiel).
- Seule une facture `VALIDEE` est payable.
- `payment` + `payment_allocation` : un paiement peut couvrir plusieurs factures du même fournisseur. Les affectations ne dépassent ni le montant du paiement ni le reste dû.
- `reste dû = TTC − affectations − avoirs imputés`.
- Retour : quantité ≤ acceptée − déjà retournée, motif obligatoire, validation unique comme la réception, mouvement de sortie. Il ne rouvre pas le reliquat du BC.
- Avoir : nécessaire si la quantité retournée était déjà facturée. Si la facture est déjà soldée, l'avoir reste non imputé.

---

## 4. Modèle de données [CHOIX]

- Référentiels : `app_user`, `role`, `user_role`, `cost_center`, `budget`, `supplier`, `product`, `tax_rate`, `app_setting`, `approval_level`, `document_sequence`
- Demande : `purchase_request`, `purchase_request_line`, `proforma`, `proforma_line`, `budget_check`, `approval_step`
- Commande : `purchase_order`, `purchase_order_line` (→ `purchase_request_line_id`), `purchase_order_version`
- Réception : `receipt`, `receipt_line` (→ `purchase_order_line_id`), `supplier_return`, `supplier_return_line`, `stock_movement`
- Finance : `supplier_invoice`, `supplier_invoice_line`, `invoice_match_result`, `supplier_credit_note`, `payment`, `payment_allocation`
- Traçabilité : `audit_log(user_id, action, entity_type, entity_id, old_values JSONB, new_values JSONB, ip, created_at)`

Exigences SQL :
- Montants et quantités en `NUMERIC` (jamais `float`), dates d'événement en `TIMESTAMPTZ`.
- Clés étrangères, `NOT NULL`, `CHECK` (statuts, quantités et montants positifs), index sur les clés étrangères.
- `audit_log` et `approval_step` en ajout seul (trigger qui interdit `UPDATE` et `DELETE`).
- Aucun document métier supprimé physiquement (statut `ANNULE`).
- Numérotation unique et sûre en concurrence : `DA-2026-0001`, `BC-`, `BR-`, `RF-`, `PAI-`.

Données de départ dans `schema.sql` : un utilisateur par rôle (hash générés avec `password_hash`, identifiants de test listés pour moi), 2 fournisseurs, quelques articles, TVA 20 %, centres de coût avec budget 2026 et 2027, seuils N1/N2/N3 et paramètres :

| Paramètre | Défaut |
|---|---|
| `APPROVAL_CUMULATIVE` | true |
| `APPROVAL_AMOUNT_BASE` | HT |
| `BUDGET_CHECK_REQUIRED` | true |
| `MIN_PROFORMAS` | 1 |
| `PRICE_TOLERANCE_PCT` | 0 |
| `QTY_TOLERANCE_PCT` | 0 |
| `QUARANTINE_ENABLED` | false |

---

## 5. Architecture CI4

```
backend/
├── app/
│   ├── Controllers/Achat/     # fins : validation d'entrée, appel du service, réponse
│   ├── Services/Achat/        # TOUTES les règles métier et transitions
│   ├── Models/
│   ├── Filters/               # authentification et rôles
│   ├── Views/achat/
│   └── Config/Routes.php      # groupe /achats
├── database/schema.sql
└── tests/unit/
```

Services attendus : `PurchaseRequestService`, `ApprovalService`, `PurchaseOrderService`, `ReceiptService`, `MatchingService`, `InvoiceService`, `PaymentService`, `SupplierReturnService`, `AuditService`.

Points d'attention :
- `DBDriver = Postgre`, port 5432.
- Un statut ne se modifie **jamais** par un formulaire d'édition : uniquement par une action dédiée (POST) qui vérifie l'état courant, le rôle et les règles.
- Toute transition multi-table est dans une transaction, avec audit dans la même transaction.
- CSRF activé, validation serveur, Query Builder ou requêtes préparées, `esc()` dans les vues.
- Calculs décimaux avec `bcmath`, règle d'arrondi unique.
- PostgreSQL : préférer `INSERT ... RETURNING id` ; les booléens peuvent revenir sous forme `'t'` / `'f'`.

---

## 6. Écrans [CHOIX]

- Connexion et tableau de bord (tâches en attente selon le rôle)
- Référentiels et paramètres (ADMIN)
- DA : liste, création, détail avec historique
- Pro-forma : saisie et comparaison
- Budget : confirmation Finance
- Approbations : file d'attente, approuver ou rejeter
- BC : création depuis les DA, détail, avenants et versions, reliquat
- Réceptions et retours fournisseurs
- Factures : saisie, résultat du rapprochement, litiges, avoirs
- Paiements et affectations
- Journal d'audit

Chaque document affiche ses liens d'origine et de suite : DA ↔ BC ↔ réception ↔ facture ↔ paiement.

---

## 7. Scénario d'acceptation

1. DA de 100 unités ; pro-forma à 10 000 Ar et à 9 500 Ar (délai plus long).
2. Retenir 10 000 Ar (justifier) → 1 000 000 Ar HT → approbation N1.
3. Le créateur tente d'approuver sa DA, même par requête forgée → **refusé**.
4. BC de 100 approuvé → `stock_movement` reste **vide**.
5. Réception : reçu 60, refusé 5 → **55 en stock, reliquat 45**.
6. Revalider la même réception → **aucun nouveau mouvement**.
7. Facture de 60 → **bloquée** (5 en excès).
8. Rejeter, puis saisir 55 → 550 000 HT + 110 000 TVA = 660 000 TTC, validée, `A_PAYER`.
9. Ressaisir le même numéro de facture → **refusé**.
10. Payer 400 000 → `PARTIELLEMENT_PAYEE` ; payer 260 000 → `SOLDEE`.
11. Chaque action ci-dessus apparaît dans l'audit avec utilisateur et horodatage.

Tester aussi : montants de 1 000 000, 1 000 001, 5 000 000 et 5 000 001 Ar, en mode cumulatif et non cumulatif.

---

## 8. Tests

- Tests unitaires **sans base de données** sur les calculs (HT/TVA/TTC, reliquat, seuils, rapprochement).
- Fournis `backend/TESTS_MANUELS.md` reprenant la section 7, avec des requêtes `SELECT` de vérification que j'exécuterai moi-même.

---

## 9. Phases (s'arrêter après chacune)

0. Analyse du squelette, plan et questions éventuelles. Aucun code.
1. `database/schema.sql` complet. **Attendre que je confirme son exécution.**
2. Authentification, rôles, audit, référentiels, paramètres.
3. DA, pro-forma, budget, approbations.
4. BC et avenants.
5. Réceptions et retours fournisseurs.
6. Factures, rapprochement, avoirs, paiements.
7. Tests, vérification du scénario, documentation d'installation.

À la fin de chaque phase, indique : les fichiers créés ou modifiés, comment tester, et les éventuels scripts SQL que je dois exécuter.
