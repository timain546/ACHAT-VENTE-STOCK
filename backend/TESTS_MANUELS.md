# Tests manuels — Module ACHAT

Ce document reprend le scénario d'acceptation du `README.md` (section 7), puis liste les
vérifications complémentaires (seuils d'approbation, retours, avoirs, audit).

> **Rappel important** : toutes les commandes SQL de ce document sont destinées à **vous**.
> L'agent de développement ne les exécute pas. Exécutez-les dans `psql` :
>
> ```bash
> psql -U postgres -d gestion_achat
> ```
>
> Les requêtes sont en lecture seule, sauf celles explicitement signalées.

---

## 0. Préparation

### 0.1 Base de données

```bash
createdb -U postgres gestion_achat
psql -U postgres -d gestion_achat -v ON_ERROR_STOP=1 -f backend/database/schema.sql
```

### 0.2 Configuration `.env`

Ajoutez / vérifiez ces lignes dans `backend/.env` (ne pas versionner le mot de passe) :

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:5000'

database.default.hostname = localhost
database.default.database = gestion_achat
database.default.username = postgres
database.default.password = VOTRE_MOT_DE_PASSE
database.default.DBDriver = Postgre
database.default.port = 5432
```

### 0.3 Dépendances et serveur

```bash
cd backend
composer install
php spark serve --port 5000
```

Ouvrir <http://localhost:5000> → page de connexion.

### 0.4 Comptes de test

Mot de passe commun : **`Passw0rd!`**

| Utilisateur | Rôle | Usage |
|---|---|---|
| `demandeur` | DEMANDEUR | Créer / soumettre les DA |
| `acheteur` | ACHETEUR | Pro-formas, BC, avenants |
| `approbateur1` | APPROBATEUR_N1 | Approbation niveau 1 |
| `approbateur2` | APPROBATEUR_N2 | Approbation niveau 2 |
| `approbateur3` | APPROBATEUR_N3 | Approbation niveau 3 |
| `magasinier` | MAGASINIER | Réceptions, retours |
| `finance` | FINANCE | Budget, factures, avoirs, paiements |
| `admin` | ADMIN | Référentiels, paramètres, audit |

Données de départ utiles :

- Centres de coût : `CC-INFO` (Informatique), `CC-LOG` (Logistique), `CC-ADM` (Administration).
- Budgets 2026/2027 : `CC-INFO` 10 000 000, `CC-LOG` 5 000 000, `CC-ADM` 2 000 000.
- Fournisseurs : `FOUR-001` Alpha Distribution, `FOUR-002` Beta Négoce.
- Articles : `ART-A4`, `ART-INK`, `ART-LAP`, `ART-CHA`.
- TVA : `TVA20` (20 %), `TVA0` (0 %).
- Seuils : N1 ≤ 1 000 000 ; N2 ≤ 5 000 000 ; N3 au-delà.
- Paramètres : `APPROVAL_CUMULATIVE=true`, `APPROVAL_AMOUNT_BASE=HT`,
  `BUDGET_CHECK_REQUIRED=true`, `QUARANTINE_ENABLED=false`.

### 0.5 Tests unitaires (sans base de données)

```bash
cd backend
composer install
vendor/bin/phpunit --testsuite App
```

Résultat attendu : tous les tests `Decimal`, `TotalsCalculator`, `ApprovalPolicy`,
`MatchPolicy` passent (aucune connexion PostgreSQL).

---

## 1. Scénario d'acceptation (README §7)

> Les références exactes peuvent varier si vous avez déjà créé des documents.
> Les requêtes de vérification utilisent les dernières lignes créées ; adaptez les
> identifiants / références si besoin.

### Étape 1 — DA de 100 unités et deux pro-formas

#### 1.a Créer et soumettre la DA (utilisateur `demandeur`)

1. Se connecter avec `demandeur` / `Passw0rd!`.
2. Menu **Demandes** → **Nouvelle demande** (bouton sur la liste).
3. Renseigner :
   - Centre de coût : `CC-INFO — Informatique`
   - Date souhaitée : une date de l'exercice **2026**
   - Description du besoin : `Achat de 100 unités pour test scénario`
   - Justification : `Scénario d'acceptation`
   - Ligne : Article `ART-A4 — Papier A4 (rame)`, quantité **100**,
     prix unitaire estimé **10 000,00**
4. **Enregistrer** → la DA est créée en `BROUILLON` (référence `DA-2026-0001`).
5. Sur la fiche de la DA, cliquer **Soumettre**. Le statut passe à `SOUMIS`.

Vérification :

```sql
SELECT id, reference, status, total_ht, fiscal_year
FROM purchase_request
ORDER BY id DESC
LIMIT 1;
```

Attendu : `status = SOUMIS`, `total_ht = 1000000.00`, `fiscal_year = 2026`.

```sql
SELECT prl.product_id, prl.quantity, prl.estimated_unit_price, prl.line_total
FROM purchase_request_line prl
JOIN purchase_request pr ON pr.id = prl.purchase_request_id
WHERE pr.reference = 'DA-2026-0001';
```

Attendu : `quantity = 100.000`, `estimated_unit_price = 10000.00`, `line_total = 1000000.00`.

#### 1.b Saisir les deux pro-formas (utilisateur `acheteur`)

1. Se déconnecter, se connecter avec `acheteur` / `Passw0rd!`.
2. Menu **Demandes** → ouvrir `DA-2026-0001`.
3. Bouton **Pro-formas** (ou **Ajouter une pro-forma**) → saisir :
   - Fournisseur `FOUR-001 — Alpha Distribution`
   - Référence pro-forma : `PF-ALPHA-001`
   - Délai : **5** jours
   - Prix unitaire HT : **10 000,00**, TVA `TVA20 — 20 %`
   - Enregistrer.
4. Recommencer pour la seconde pro-forma :
   - Fournisseur `FOUR-002 — Beta Négoce`
   - Référence : `PF-BETA-001`
   - Délai : **15** jours (délai plus long)
   - Prix unitaire HT : **9 500,00**, TVA 20 %
   - Enregistrer.
5. Ouvrir **Comparer les pro-formas** : les deux offres s'affichent côte à côte
   (prix, délai, qualité, conditions).

Vérification :

```sql
SELECT p.id, s.code AS fournisseur, p.reference, p.delivery_days, p.total_ht, p.is_selected
FROM proforma p
JOIN supplier s ON s.id = p.supplier_id
JOIN purchase_request pr ON pr.id = p.purchase_request_id
WHERE pr.reference = 'DA-2026-0001'
ORDER BY p.total_ht DESC;
```

Attendu : Alpha = `1000000.00`, Beta = `950000.00`, aucune sélectionnée.

### Étape 2 — Retenir 10 000 Ar (justification obligatoire) → N1

1. Toujours avec `acheteur`, sur l'écran de comparaison, sélectionner
   **Alpha Distribution (10 000 Ar)**.
2. Renseigner la justification obligatoire, par exemple :
   `Meilleur délai (5 j) et meilleure qualité ; surcoût accepté.`
3. Valider la sélection.

Vérification :

```sql
SELECT pr.reference, pr.total_ht, p.reference AS proforma, p.is_selected,
       p.selection_justification
FROM purchase_request pr
LEFT JOIN proforma p ON p.id = pr.selected_proforma_id
WHERE pr.reference = 'DA-2026-0001';
```

Attendu : `total_ht = 1000000.00`, `is_selected = true`, justification non vide.

> Si vous tentez de sélectionner l'offre la moins chère, la justification n'est pas
> obligatoire. Ici l'offre retenue n'est pas la moins chère : la justification est exigée.

### Étape 3 — Contrôle budgétaire (utilisateur `finance`)

1. Se connecter avec `finance` / `Passw0rd!`.
2. Ouvrir `DA-2026-0001` → bouton **Contrôle budget** (ou **Vérifier le budget**).
3. Confirmer. Le contrôle doit être `OK` :
   budget `CC-INFO` 2026 = 10 000 000, demandé 1 000 000, disponible 9 000 000.

Vérification :

```sql
SELECT bc.status, bc.budget_amount, bc.committed_before, bc.requested_amount,
       bc.available_amount, u.username AS controle_par, bc.checked_at
FROM budget_check bc
JOIN purchase_request pr ON pr.id = bc.purchase_request_id
JOIN app_user u ON u.id = bc.checked_by
WHERE pr.reference = 'DA-2026-0001'
ORDER BY bc.id DESC
LIMIT 1;
```

Attendu : `status = OK`, `budget_amount = 10000000.00`, `requested_amount = 1000000.00`,
`available_amount = 9000000.00`.

### Étape 4 — Le créateur tente d'approuver sa DA → refusé

Deux niveaux de contrôle doivent être vérifiés.

#### 4.a Refus par le filtre de rôle (requête forgée)

Connecté avec `demandeur`, tentez une requête POST forgée vers :

```text
POST http://localhost:5000/achats/approbations/DA/<ID_DA>/approuver
```

Méthode simple : ouvrir les outils de développement du navigateur (onglet Réseau /
Console) et exécuter, page `/achats/demandes` ouverte :

```js
fetch('/achats/approbations/DA/<ID_DA>/approuver', {
  method: 'POST',
  headers: {'Content-Type': 'application/x-www-form-urlencoded'},
  body: new URLSearchParams({csrf_test_name: document.querySelector('[name=csrf_test_name]').value})
});
```

Attendu : **403** (le rôle DEMANDEUR n'a pas accès aux routes d'approbation).

#### 4.b Refus par le service (créateur = approbateur)

Pour prouver la règle métier « le créateur ne peut pas être l'approbateur », il faut un
utilisateur portant à la fois le rôle DEMANDEUR et le rôle APPROBATEUR_N1 :

1. Se connecter avec `admin`.
2. **Référentiels** → section utilisateurs → attribuer le rôle `APPROBATEUR_N1`
   à l'utilisateur `demandeur`.
3. Se reconnecter avec `demandeur` (le rôle est chargé à la connexion).
4. Tenter d'approuver `DA-2026-0001` via l'écran **Approbations** ou une requête forgée.

Attendu : message d'erreur
« **Le créateur du document ne peut pas être son approbateur.** »
et **aucune ligne** ajoutée dans `approval_step`.

Vérification :

```sql
SELECT count(*) AS tentatives_enregistrees
FROM approval_step
WHERE document_type = 'DA'
  AND document_id = (SELECT id FROM purchase_request WHERE reference = 'DA-2026-0001');
```

Attendu : `0`.

5. Retirer ensuite le rôle `APPROBATEUR_N1` à `demandeur` (Référentiels), puis
   reconnectez-vous.

> La DA doit être encore au statut `SOUMIS` pour ce test. Faites-le avant l'étape 5.

### Étape 5 — Approbation N1 (utilisateur `approbateur1`)

1. Se connecter avec `approbateur1` / `Passw0rd!`.
2. Menu **Approbations** → la DA apparaît avec le montant 1 000 000 Ar et le niveau 1.
3. Cliquer **Approuver**.

Attendu : montant ≤ 1 000 000 → un seul niveau requis (N1) en mode cumulatif.
La DA passe à `APPROUVE`.

Vérification :

```sql
SELECT pr.reference, pr.status, pr.approved_at
FROM purchase_request pr
WHERE pr.reference = 'DA-2026-0001';

SELECT a.document_type, a.level, a.decision, u.username AS approbateur, a.decided_at, a.motif
FROM approval_step a
JOIN app_user u ON u.id = a.approver_id
JOIN purchase_request pr ON pr.id = a.document_id
WHERE a.document_type = 'DA' AND pr.reference = 'DA-2026-0001'
ORDER BY a.level;
```

Attendu : `status = APPROUVE` ; une ligne `level = 1`, `decision = APPROUVE`,
`approbateur = approbateur1`.

### Étape 6 — BC de 100 approuvé → `stock_movement` vide

1. Se connecter avec `acheteur`.
2. Menu **Commandes** → **Créer un BC** depuis la DA approuvée
   (ou ouvrir `DA-2026-0001` → **Créer le bon de commande**).
3. Quantité commandée : **100** ; délai 5 jours ; conditions éventuelles.
4. Enregistrer → BC en `BROUILLON` (`BC-2026-0001`).
5. Ouvrir le BC → **Soumettre**.
6. Se connecter avec `approbateur1` → **Approbations** → approuver le BC.
7. Se reconnecter avec `acheteur` pour la suite si nécessaire.

Vérifications :

```sql
SELECT po.id, po.reference, po.status, po.reception_status, po.subtotal_ht,
       po.tax_total, po.total_ttc, pr.reference AS da
FROM purchase_order po
JOIN purchase_request pr ON pr.id = po.purchase_request_id
ORDER BY po.id DESC
LIMIT 1;
```

Attendu : `status = APPROUVE`, `reception_status = NON_RECU`,
`subtotal_ht = 1000000.00`, `tax_total = 200000.00`, `total_ttc = 1200000.00`.

```sql
SELECT count(*) AS mouvements_stock FROM stock_movement;
```

Attendu : **0**. Un BC approuvé ne crée aucun stock physique.

Vérifiez aussi que la DA est passée à `COMMANDE` (toutes les lignes entièrement commandées) :

```sql
SELECT reference, status FROM purchase_request WHERE reference = 'DA-2026-0001';
```

### Étape 7 — Réception : reçu 60, refusé 5 → 55 en stock, reliquat 45

1. Se connecter avec `magasinier` / `Passw0rd!`.
2. Menu **Réceptions** → **Nouvelle réception** sur `BC-2026-0001`.
3. Renseigner :
   - N° BL fournisseur : `BL-001`
   - Ligne : **Reçu 60**, **Accepté 55**, **Refusé 5**
   - Motif de refus : `5 unités endommagées`
4. **Créer la réception (brouillon)** → `BR-2026-0001` en `BROUILLON`.
5. Ouvrir la réception → **Valider**.

Vérifications :

```sql
SELECT r.reference, r.status, r.supplier_bl_number, u.username AS valide_par, r.validated_at
FROM receipt r
LEFT JOIN app_user u ON u.id = r.validated_by
ORDER BY r.id DESC
LIMIT 1;
```

Attendu : `status = VALIDEE`, `supplier_bl_number = BL-001`.

```sql
SELECT pol.quantity_ordered,
       pol.received_accepted_qty,
       pol.quarantine_qty,
       pol.quantity_ordered - pol.received_accepted_qty AS reliquat,
       pol.invoiced_qty,
       pol.returned_qty
FROM purchase_order_line pol
JOIN purchase_order po ON po.id = pol.purchase_order_id
WHERE po.reference = 'BC-2026-0001';
```

Attendu : `quantity_ordered = 100.000`, `received_accepted_qty = 55.000`,
`quarantine_qty = 0.000`, **`reliquat = 45.000`**, `invoiced_qty = 0`, `returned_qty = 0`.

```sql
SELECT po.reference, po.reception_status FROM purchase_order po WHERE po.reference = 'BC-2026-0001';
```

Attendu : `PARTIEL`.

```sql
SELECT sm.movement_type, sm.quantity, sm.source_type, sm.source_line_id,
       sm.purchase_order_line_id, u.username AS cree_par, sm.created_at
FROM stock_movement sm
JOIN app_user u ON u.id = sm.created_by
ORDER BY sm.id;
```

Attendu : **une seule** ligne `RECEPTION`, `quantity = 55.000`, `source_type = RECEIPT`.

### Étape 8 — Revalider la même réception → aucun nouveau mouvement

1. Revenir sur la réception validée `BR-2026-0001`.
2. Le bouton **Valider** ne doit plus être affiché.
3. Test de double soumission : ouvrir la réception dans deux onglets, puis valider
   (ou double-cliquer sur **Valider** avant le rechargement). L'une des requêtes doit
   être refusée (« déjà validée ») ou bloquée par le jeton CSRF.
4. Vous pouvez aussi rejouer une requête POST forgée vers
   `POST /achats/receptions/<ID_RECEPTION>/valider`.

Vérification (le compteur doit rester à 1) :

```sql
SELECT count(*) AS mouvements_reception
FROM stock_movement sm
JOIN receipt_line rl ON rl.id = sm.source_line_id
JOIN receipt r ON r.id = rl.receipt_id
WHERE r.reference = 'BR-2026-0001'
  AND sm.source_type = 'RECEIPT'
  AND sm.movement_type = 'RECEPTION';
```

Attendu : **1**.

> Garanties : transaction + `SELECT … FOR UPDATE` + `UPDATE … WHERE status='BROUILLON'`
> + contrainte `UNIQUE (source_type, source_line_id, movement_type)`.
> Même en cas de double clic, un seul mouvement est créé.

### Étape 9 — Facture de 60 → bloquée (5 en excès)

1. Se connecter avec `finance`.
2. Menu **Factures** → **Saisir une facture** sur `BC-2026-0001`.
3. Renseigner :
   - N° facture fournisseur : `FA-2026-001`
   - Date de facture : date du jour
   - Ligne : quantité **60**, prix unitaire **10 000,00**, TVA **20 %**
4. **Enregistrer et rapprocher**.

Attendu : facture `BLOQUEE` immédiatement (le rapprochement est calculé à
l'enregistrement), avec un motif indiquant un excès de quantité (60 > 55 facturables).

Vérifications :

```sql
SELECT id, reference, supplier_invoice_number, validation_status, payment_status,
       subtotal_ht, tax_total, total_ttc, block_reason
FROM supplier_invoice
ORDER BY id DESC
LIMIT 1;
```

Attendu : `validation_status = BLOQUEE`, `payment_status = A_PAYER`,
`subtotal_ht = 600000.00`, `tax_total = 120000.00`, `total_ttc = 720000.00`,
`block_reason` non vide.

```sql
SELECT imr.accepted_qty, imr.billable_qty, imr.invoice_qty,
       imr.qty_status, imr.price_status, imr.tax_status,
       imr.overall_status, imr.message
FROM invoice_match_result imr
JOIN supplier_invoice si ON si.id = imr.supplier_invoice_id
WHERE si.supplier_invoice_number = 'FA-2026-001';
```

Attendu : `billable_qty = 55.000`, `invoice_qty = 60.000`,
`qty_status = ECHEC`, `overall_status = ECHEC`.

### Étape 10 — Rejeter, puis saisir 55 → 660 000 TTC validée, `A_PAYER`

1. Sur la facture bloquée, cliquer **Rejeter** avec un motif obligatoire
   (ex. `Quantité erronée, facture corrigée à 55`).
   Statut → `REJETEE`.
2. Revenir au BC `BC-2026-0001` → **Saisir une facture**.
3. Renseigner :
   - N° facture fournisseur : `FA-2026-002` (ou le même numéro corrigé :
     un numéro rejeté n'est plus soumis à l'anti-doublon)
   - Quantité **55**, prix **10 000,00**, TVA **20 %**
4. **Enregistrer et rapprocher** → statut `BROUILLON` (rapprochement OK).
5. Ouvrir la facture → **Valider**.

Vérifications :

```sql
SELECT id, reference, supplier_invoice_number, validation_status, payment_status,
       subtotal_ht, tax_total, total_ttc, validated_at
FROM supplier_invoice
WHERE supplier_invoice_number IN ('FA-2026-001', 'FA-2026-002')
ORDER BY id;
```

Attendu :
- `FA-2026-001` : `REJETEE` ;
- `FA-2026-002` : `VALIDEE`, `A_PAYER`, `subtotal_ht = 550000.00`,
  `tax_total = 110000.00`, `total_ttc = 660000.00`.

```sql
SELECT pol.quantity_ordered, pol.received_accepted_qty, pol.invoiced_qty
FROM purchase_order_line pol
JOIN purchase_order po ON po.id = pol.purchase_order_id
WHERE po.reference = 'BC-2026-0001';
```

Attendu : `invoiced_qty = 55.000` (le cumul facturé est mis à jour à la validation).

### Étape 11 — Ressaisir le même numéro de facture → refusé

1. Sur `BC-2026-0001`, cliquer de nouveau **Saisir une facture**.
2. Utiliser le même numéro que la facture **validée** (`FA-2026-002`), quantité 1.
3. Enregistrer.

Attendu : message d'erreur « **Ce numéro de facture existe déjà pour ce fournisseur.** »
Aucune nouvelle facture créée.

Vérification :

```sql
SELECT count(*) AS doublons
FROM supplier_invoice
WHERE supplier_id = (SELECT id FROM supplier WHERE code = 'FOUR-001')
  AND normalized_invoice_number = 'FA2026002'
  AND validation_status NOT IN ('ANNULEE', 'REJETEE');
```

Attendu : `1` (la facture valide existante), pas de second enregistrement.

> L'index unique partiel porte sur `(supplier_id, normalized_invoice_number)`
> hors statuts `ANNULEE` et `REJETEE`.

### Étape 12 — Payer 400 000 puis 260 000 → `PARTIELLEMENT_PAYEE` puis `SOLDEE`

1. Se connecter avec `finance` → menu **Paiements** → **Nouveau paiement**.
2. Sélectionner le fournisseur `FOUR-001 — Alpha Distribution` → **Charger les factures**.
3. Premier paiement :
   - Date : date du jour
   - Montant total : **400 000,00**
   - Mode : `Virement`
   - Affectation sur la facture validée : **400 000,00**
   - Enregistrer.
4. Vérifier le statut de la facture : `PARTIELLEMENT_PAYEE`, reste dû 260 000.
5. Second paiement :
   - Montant total : **260 000,00**
   - Affectation sur la même facture : **260 000,00**
   - Enregistrer.
6. Vérifier : `SOLDEE`, reste dû 0.

Vérifications :

```sql
SELECT p.reference AS paiement, p.payment_date, p.amount, p.method,
       si.reference AS facture, pa.amount AS affecte
FROM payment p
JOIN payment_allocation pa ON pa.payment_id = p.id
JOIN supplier_invoice si ON si.id = pa.invoice_id
WHERE si.supplier_invoice_number = 'FA-2026-002'
ORDER BY p.id;
```

Attendu : deux paiements `PAI-2026-0001` (400 000,00) et `PAI-2026-0002` (260 000,00),
chacun affecté à la facture.

```sqlSOLDEE
SELECT si.reference, si.total_ttc, si.payment_status,
       COALESCE(paid.amount, 0)                                   AS total_paye,
       COALESCE(cn.amount, 0)                                     AS avoirs_imputes,
       si.total_ttc - COALESCE(paid.amount, 0) - COALESCE(cn.amount, 0) AS reste_du
FROM supplier_invoice si
LEFT JOIN (
    SELECT invoice_id, sum(amount) AS amount
    FROM payment_allocation GROUP BY invoice_id
) paid ON paid.invoice_id = si.id
LEFT JOIN (
    SELECT invoice_id, sum(total_ttc) AS amount
    FROM supplier_credit_note
    WHERE status = 'IMPUTEE' GROUP BY invoice_id
) cn ON cn.invoice_id = si.id
WHERE si.supplier_invoice_number = 'FA-2026-002';
```

Attendu : `payment_status = SOLDEE`, `total_paye = 660000.00`, `reste_du = 0.00`.

### Étape 13 — Chaque action est auditée avec utilisateur et horodatage

```sql
SELECT al.id, u.username, al.action, al.entity_type, al.entity_id,
       al.created_at, al.new_values
FROM audit_log al
LEFT JOIN app_user u ON u.id = al.user_id
ORDER BY al.id;
```

Attendu (au minimum, dans l'ordre chronologique) :

| Action | Utilisateur attendu |
|---|---|
| `CREATION_DA` | demandeur |
| `SOUMISSION_DA` | demandeur |
| `SAISIE_PROFORMA` (×2) | acheteur |
| `SELECTION_PROFORMA` | acheteur |
| `CONTROLE_BUDGET` | finance |
| `APPROBATION_DA` | approbateur1 |
| `CREATION_BC` | acheteur |
| `SOUMISSION_BC` | acheteur |
| `APPROBATION_BC` | approbateur1 |
| `CREATION_RECEPTION` | magasinier |
| `VALIDATION_RECEPTION` | magasinier |
| `SAISIE_FACTURE` | finance |
| `FACTURE_BLOQUEE` | finance |
| `REJET_FACTURE` | finance |
| `VALIDATION_FACTURE` | finance |
| `CREATION_PAIEMENT` (×2) | finance |

Chaque ligne doit avoir `created_at` (horodatage) et `user_id` non nul.

Requête ciblée sur une transition sensible :

```sql
SELECT al.action, u.username, al.created_at,
       al.old_values->>'status' AS avant,
       al.new_values->>'status' AS apres
FROM audit_log al
JOIN app_user u ON u.id = al.user_id
WHERE al.entity_type = 'receipt'
ORDER BY al.id;
```

Attendu : `CREATION_RECEPTION` (BROUILLON) puis `VALIDATION_RECEPTION`
(`avant = BROUILLON`, `apres = VALIDEE`), par `magasinier`.

---

## 2. Tests des seuils d'approbation

Le mode cumulatif est actif par défaut. Les montants de référence sont HT.

### 2.1 Préparer le budget

Les quatre DA de test totalisent 12 000 002 Ar. Pour éviter un refus budgétaire,
augmentez temporairement le budget `CC-INFO` 2026 (à exécuter par vous) :

```sql
UPDATE budget
SET amount = 20000000.00
WHERE cost_center_id = (SELECT id FROM cost_center WHERE code = 'CC-INFO')
  AND fiscal_year = 2026;
```

> Alternative : recréer la base entre chaque test, ou utiliser des centres de coût
> différents avec des budgets suffisants.

### 2.2 Mode cumulatif (`APPROVAL_CUMULATIVE = true`)

Pour chaque cas : créer une DA de **100 unités** sur `CC-INFO`, saisir une pro-forma
avec le prix unitaire indiqué, sélectionner cette pro-forma (justification libre),
faire le contrôle budget, puis approuver depuis les comptes approbateurs.

| Prix unitaire | Montant HT | Niveaux requis (cumulatif) | Approbateurs |
|---:|---:|---|---|
| 10 000,00 | 1 000 000,00 | N1 | approbateur1 |
| 10 000,01 | 1 000 001,00 | N1 puis N2 | approbateur1 puis approbateur2 |
| 50 000,00 | 5 000 000,00 | N1 puis N2 | approbateur1 puis approbateur2 |
| 50 000,01 | 5 000 001,00 | N1 puis N2 puis N3 | approbateur1, approbateur2, approbateur3 |

Vérification générique (remplacer la référence) :

```sql
SELECT al.level, al.decision, u.username AS approbateur, al.decided_at
FROM approval_step al
JOIN app_user u ON u.id = al.approver_id
JOIN purchase_request pr ON pr.id = al.document_id
WHERE al.document_type = 'DA' AND pr.reference = 'DA-2026-XXXX'
ORDER BY al.level;
```

Attendu : les niveaux listés ci-dessus, dans l'ordre, sans doublon d'approbateur.

Contrôles négatifs à faire :

- Tenter d'approuver N2 avant N1 → refus
  « Niveau d'approbation non attendu : le niveau 1 doit être validé en premier. »
- Faire approuver N1 puis N2 par la **même** personne → refus
  « Une même personne ne peut pas valider deux niveaux du même document. »
  (Pour ce test, attribuez temporairement N2 à `approbateur1`, puis retirez le rôle.)

### 2.3 Mode non cumulatif (`APPROVAL_CUMULATIVE = false`)

1. Se connecter avec `admin` → **Référentiels** → paramètres.
2. Passer `APPROVAL_CUMULATIVE` à `false`.
3. Rejouer les quatre cas (nouvelle DA à chaque fois).

| Montant HT | Niveau requis (non cumulatif) | Approbateur |
|---:|---|---|
| 1 000 000,00 | N1 | approbateur1 |
| 1 000 001,00 | N2 | approbateur2 |
| 5 000 000,00 | N2 | approbateur2 |
| 5 000 001,00 | N3 | approbateur3 |

4. Remettre `APPROVAL_CUMULATIVE` à `true` à la fin.

Vérification des paramètres :

```sql
SELECT setting_key, setting_value
FROM app_setting
WHERE setting_key IN ('APPROVAL_CUMULATIVE', 'APPROVAL_AMOUNT_BASE');

SELECT level, max_amount
FROM approval_level
WHERE is_active
ORDER BY level;
```

### 2.4 Base TTC (`APPROVAL_AMOUNT_BASE = TTC`)

Optionnel : passer le paramètre à `TTC`, puis vérifier qu'une DA de 1 000 000 HT
(soit 1 200 000 TTC) exige N1 puis N2 (car 1 200 000 > 1 000 000). Remettre `HT`
ensuite.

---

## 3. Vérifications complémentaires

### 3.1 Retour fournisseur, stock et avoir

Après le scénario (55 acceptés, 55 facturés, facture soldée) :

1. Se connecter avec `magasinier`.
2. Menu **Retours** → **Nouveau retour** sur `BC-2026-0001`.
3. Saisir une quantité ≤ `acceptée − déjà retournée` (ex. **5**), motif obligatoire
   `Produits défectueux`.
4. Enregistrer → `RF-2026-0001` en `BROUILLON`.
5. Ouvrir le retour → **Valider**.

Attendu :

- Un mouvement `RETOUR_FOURNISSEUR` de 5 dans `stock_movement`.
- `purchase_order_line.returned_qty = 5.000`.
- Le reliquat du BC **n'est pas rouvert** (`quantity_ordered - received_accepted_qty`
  reste 45).
- La facture étant déjà soldée, un avoir automatique est créé s'il y avait une
  quantité facturée : il reste au statut `VALIDEE` (non imputé) et ne modifie pas le
  reste dû de la facture soldée.

Vérifications :

```sql
SELECT sm.movement_type, sm.quantity, sm.source_type, sm.created_at
FROM stock_movement sm
ORDER BY sm.id;

SELECT pol.returned_qty,
       pol.quantity_ordered - pol.received_accepted_qty AS reliquat
FROM purchase_order_line pol
JOIN purchase_order po ON po.id = pol.purchase_order_id
WHERE po.reference = 'BC-2026-0001';

SELECT cn.reference, cn.amount_ht, cn.tax_amount, cn.total_ttc, cn.status,
       si.reference AS facture, cn.imputed_at
FROM supplier_credit_note cn
LEFT JOIN supplier_invoice si ON si.id = cn.invoice_id
ORDER BY cn.id;
```

Attendu : `returned_qty = 5.000`, reliquat = `45.000`,
avoir `AV-2026-0001` au statut `VALIDEE` avec `imputed_at` nul.

### 3.2 Retour sur une facture non soldée et imputation d'avoir

Sur une nouvelle facture validée non payée (par ex. refaire un BC/réception/facture
pour 10 unités) :

1. Créer puis valider un retour fournisseur sur ces quantités.
2. Un avoir `VALIDEE` est généré.
3. Dans **Factures → Avoirs**, cliquer **Imputer** sur l'avoir.
4. Le statut passe à `IMPUTEE`, `imputed_at` est renseigné, et le reste dû de la
   facture diminue du TTC de l'avoir.

Vérification :

```sql
SELECT cn.reference, cn.status, cn.imputed_at,
       si.reference AS facture,
       si.total_ttc - COALESCE(paid.amount, 0) - COALESCE(cn2.amount, 0) AS reste_du
FROM supplier_credit_note cn
JOIN supplier_invoice si ON si.id = cn.invoice_id
LEFT JOIN (
    SELECT invoice_id, sum(amount) AS amount FROM payment_allocation GROUP BY invoice_id
) paid ON paid.invoice_id = si.id
LEFT JOIN (
    SELECT invoice_id, sum(total_ttc) AS amount
    FROM supplier_credit_note WHERE status = 'IMPUTEE' GROUP BY invoice_id
) cn2 ON cn2.invoice_id = si.id
WHERE cn.status = 'IMPUTEE'
ORDER BY cn.id DESC
LIMIT 1;
```

### 3.3 Exception motivée de rapprochement

1. Créer une facture avec un écart (prix ou quantité) hors tolérance → `BLOQUEE`.
2. Se connecter avec un **autre** utilisateur FINANCE que le créateur (ou ADMIN).
3. Sur la facture bloquée, saisir un **motif d'exception** et autoriser.
4. Attendu : statut `VALIDEE`, `exception_reason` renseigné,
   `exception_approved_by` différent de `created_by`.
5. Tenter l'exception avec le **créateur** de la facture → refus.

Vérification :

```sql
SELECT si.reference, si.validation_status, si.created_by,
       si.exception_approved_by, si.exception_reason, si.exception_approved_at
FROM supplier_invoice si
WHERE si.reference = 'FAC-2026-XXXX';
```

### 3.4 Immutabilité de l'audit et de l'approbation

Ces tables sont en ajout seul. Les commandes suivantes **doivent échouer**
(vous pouvez les exécuter, elles ne modifient rien grâce aux triggers) :

```sql
-- Doit lever une exception : "La table audit_log est en ajout seul..."
UPDATE audit_log SET action = 'TEST' WHERE id = (SELECT max(id) FROM audit_log);

-- Doit lever une exception
DELETE FROM approval_step WHERE id = (SELECT max(id) FROM approval_step);
```

### 3.5 Suppression physique interdite

```sql
-- Doit lever une exception : suppression physique interdite, utiliser ANNULE
DELETE FROM purchase_request WHERE reference = 'DA-2026-0001';
DELETE FROM purchase_order  WHERE reference = 'BC-2026-0001';
DELETE FROM supplier_invoice WHERE supplier_invoice_number = 'FA-2026-002';
```

### 3.6 Contraintes de quantité (réception)

La contrainte `chk_receipt_line_split` impose `reçu = accepté + refusé + quarantaine`.
Le cumul accepté + quarantaine ne peut pas dépasser le commandé
(`chk_po_line_received_not_over`).

Test : créer une réception avec `reçu = 10`, `accepté = 8`, `refusé = 0`
(10 ≠ 8) → l'enregistrement doit être refusé avec un message de validation.

### 3.7 Calculs HT / TVA / TTC et arrondis

Les tests unitaires couvrent déjà les calculs. En complément, vérifiez dans l'UI :

- Facture 55 × 10 000 = **550 000,00** HT
- TVA 20 % = **110 000,00**
- TTC = **660 000,00**
- `line_total_ht`, `subtotal_ht`, `tax_total`, `total_ttc` sont des `NUMERIC`
  (aucun `float`, aucun écart d'arrondi).

```sql
SELECT si.reference, si.subtotal_ht, si.tax_total, si.total_ttc,
       sil.quantity, sil.unit_price, sil.tax_rate, sil.line_total_ht
FROM supplier_invoice si
JOIN supplier_invoice_line sil ON sil.supplier_invoice_id = si.id
WHERE si.supplier_invoice_number = 'FA-2026-002';
```

Attendu : `550000.00`, `110000.00`, `660000.00`, `55.000`, `10000.00`, `20.00`,
`550000.00`.

---

## 4. Requêtes de synthèse (contrôle global)

### 4.1 Chaîne complète DA → BC → réception → facture → paiement

```sql
SELECT pr.reference AS da, pr.status AS da_statut,
       po.reference AS bc, po.status AS bc_statut, po.reception_status,
       r.reference AS reception, r.status AS reception_statut,
       si.reference AS facture, si.validation_status AS facture_statut,
       si.payment_status AS paiement_statut,
       si.total_ttc,
       COALESCE(paid.amount, 0) AS total_paye
FROM purchase_request pr
LEFT JOIN purchase_order po ON po.purchase_request_id = pr.id
LEFT JOIN receipt r ON r.purchase_order_id = po.id
LEFT JOIN supplier_invoice si ON si.purchase_order_id = po.id
LEFT JOIN (
    SELECT invoice_id, sum(amount) AS amount
    FROM payment_allocation GROUP BY invoice_id
) paid ON paid.invoice_id = si.id
WHERE pr.reference = 'DA-2026-0001'
ORDER BY si.id;
```

### 4.2 Reliquats par ligne de BC

```sql
SELECT po.reference AS bc, prd.code AS article,
       pol.quantity_ordered,
       pol.received_accepted_qty,
       pol.quantity_ordered - pol.received_accepted_qty AS reliquat,
       pol.invoiced_qty,
       pol.returned_qty,
       pol.quantity_ordered - pol.invoiced_qty AS reste_a_facturer
FROM purchase_order_line pol
JOIN purchase_order po ON po.id = pol.purchase_order_id
JOIN product prd ON prd.id = pol.product_id
ORDER BY po.id, pol.id;
```

### 4.3 Mouvements de stock

```sql
SELECT sm.id, prd.code AS article, sm.movement_type, sm.quantity,
       sm.source_type, sm.source_line_id, sm.created_at
FROM stock_movement sm
JOIN product prd ON prd.id = sm.product_id
ORDER BY sm.id;
```

Rappels attendus :

- Après approbation du BC : **0 ligne**.
- Après réception validée : **1 ligne `RECEPTION`**.
- Après retour validé : **1 ligne `RETOUR_FOURNISSEUR`**.
- Une réception ne doit jamais produire deux fois le même mouvement.

### 4.4 Solde des factures

```sql
SELECT si.reference, si.supplier_invoice_number, si.validation_status,
       si.payment_status, si.total_ttc,
       COALESCE(paid.amount, 0) AS paye,
       COALESCE(cn.amount, 0)   AS avoirs,
       si.total_ttc - COALESCE(paid.amount, 0) - COALESCE(cn.amount, 0) AS reste_du
FROM supplier_invoice si
LEFT JOIN (
    SELECT invoice_id, sum(amount) AS amount FROM payment_allocation GROUP BY invoice_id
) paid ON paid.invoice_id = si.id
LEFT JOIN (
    SELECT invoice_id, sum(total_ttc) AS amount
    FROM supplier_credit_note WHERE status = 'IMPUTEE' GROUP BY invoice_id
) cn ON cn.invoice_id = si.id
ORDER BY si.id;
```

### 4.5 Journal d'audit complet

```sql
SELECT al.id, al.created_at, u.username, al.action, al.entity_type, al.entity_id,
       al.ip,
       al.old_values,
       al.new_values
FROM audit_log al
LEFT JOIN app_user u ON u.id = al.user_id
ORDER BY al.id DESC;
```

### 4.6 Séquence de numérotation

```sql
SELECT doc_type, year, last_number
FROM document_sequence
ORDER BY doc_type, year;
```

---

## 5. Réinitialisation (optionnel)

Pour rejouer le scénario depuis zéro, vous pouvez recréer la base
(**opération destructive**, à faire uniquement si vous acceptez de perdre les données) :

```bash
dropdb -U postgres gestion_achat
createdb -U postgres gestion_achat
psql -U postgres -d gestion_achat -v ON_ERROR_STOP=1 -f backend/database/schema.sql
```

---

## 6. Critères d'acceptation — récapitulatif

| # | Critère | Vérification |
|---|---|---|
| 1 | DA soumise, pro-formas comparées, offre retenue justifiée | §1, requêtes `proforma` |
| 2 | Approbation N1 à 1 000 000 Ar | §1.5, `approval_step` |
| 3 | Créateur non approbateur (requête forgée incluse) | §1.4, 403 puis erreur métier |
| 4 | BC approuvé sans mouvement de stock | §1.6, `count(stock_movement)=0` |
| 5 | Réception 60/5 → 55 stock, reliquat 45 | §1.7, `stock_movement`, `purchase_order_line` |
| 6 | Revalidation sans nouveau mouvement | §1.8, `count=1` |
| 7 | Facture de 60 bloquée | §1.9, `validation_status=BLOQUEE` |
| 8 | Facture 55 validée, 660 000 TTC, `A_PAYER` | §1.10 |
| 9 | Doublon de facture refusé | §1.11 |
| 10 | Paiements 400 000 + 260 000 → `SOLDEE` | §1.12 |
| 11 | Audit complet (utilisateur + horodatage) | §1.13 |
| 12 | Seuils 1 000 000 / 1 000 001 / 5 000 000 / 5 000 001, cumulatif et non cumulatif | §2 |
| 13 | Tests unitaires sans base | §0.5 |
