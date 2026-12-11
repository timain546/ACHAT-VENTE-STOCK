-- ============================================================================
--  MODULE ACHAT - SCHÉMA COMPLET (PostgreSQL)
--  Projet : Achat - Vente - Stock - Inventaire
--  Base cible : vide (créée par l'utilisateur)
--
--  Exécution (à faire par l'utilisateur, PAS par l'agent) :
--    createdb -U postgres gestion_achat
--    psql -U postgres -d gestion_achat -v ON_ERROR_STOP=1 -f backend/database/schema.sql
--
--  Comptes de test (mot de passe commun : Passw0rd!)
--    admin / demandeur / acheteur / approbateur1 / approbateur2
--    approbateur3 / magasinier / finance
--
--  Toutes les modifications ultérieures iront dans update_001.sql, etc.
-- ============================================================================

BEGIN;

-- ----------------------------------------------------------------------------
-- 0. Fonctions utilitaires
-- ----------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger AS $$
BEGIN
    NEW.updated_at = now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION forbid_mutation() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'La table % est en ajout seul : modification/suppression interdite', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION forbid_delete() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'Suppression physique interdite sur %. Utilisez le statut ANNULE.', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;

-- ----------------------------------------------------------------------------
-- 1. Référentiels et sécurité
-- ----------------------------------------------------------------------------

CREATE TABLE role (
    id          SERIAL PRIMARY KEY,
    code        VARCHAR(40) NOT NULL UNIQUE,
    label       VARCHAR(100) NOT NULL
);

CREATE TABLE app_user (
    id              SERIAL PRIMARY KEY,
    username        VARCHAR(60) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(150),
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE user_role (
    user_id     INTEGER NOT NULL REFERENCES app_user(id) ON DELETE CASCADE,
    role_id     INTEGER NOT NULL REFERENCES role(id) ON DELETE CASCADE,
    PRIMARY KEY (user_id, role_id)
);

CREATE TABLE cost_center (
    id          SERIAL PRIMARY KEY,
    code        VARCHAR(30) NOT NULL UNIQUE,
    label       VARCHAR(150) NOT NULL,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE budget (
    id              SERIAL PRIMARY KEY,
    cost_center_id  INTEGER NOT NULL REFERENCES cost_center(id),
    fiscal_year     INTEGER NOT NULL CHECK (fiscal_year BETWEEN 2000 AND 2200),
    amount          NUMERIC(14,2) NOT NULL CHECK (amount >= 0),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (cost_center_id, fiscal_year)
);

CREATE TABLE supplier (
    id          SERIAL PRIMARY KEY,
    code        VARCHAR(30) NOT NULL UNIQUE,
    name        VARCHAR(150) NOT NULL,
    tax_number  VARCHAR(50),
    email       VARCHAR(150),
    phone       VARCHAR(40),
    address     TEXT,
    is_active   BOOLEAN NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE tax_rate (
    id          SERIAL PRIMARY KEY,
    code        VARCHAR(30) NOT NULL UNIQUE,
    label       VARCHAR(100) NOT NULL,
    rate        NUMERIC(5,2) NOT NULL CHECK (rate >= 0 AND rate <= 100),
    is_active   BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE product (
    id              SERIAL PRIMARY KEY,
    code            VARCHAR(40) NOT NULL UNIQUE,
    label           VARCHAR(150) NOT NULL,
    unit            VARCHAR(30) NOT NULL DEFAULT 'unité',
    default_tax_rate_id INTEGER REFERENCES tax_rate(id),
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE app_setting (
    setting_key     VARCHAR(80) PRIMARY KEY,
    setting_value   TEXT NOT NULL,
    description     VARCHAR(255)
);

CREATE TABLE approval_level (
    id          SERIAL PRIMARY KEY,
    level       INTEGER NOT NULL UNIQUE CHECK (level > 0),
    label       VARCHAR(80) NOT NULL,
    max_amount  NUMERIC(14,2) CHECK (max_amount IS NULL OR max_amount > 0),
    is_active   BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE document_sequence (
    doc_type    VARCHAR(10) NOT NULL,
    year        INTEGER NOT NULL,
    last_number INTEGER NOT NULL DEFAULT 0 CHECK (last_number >= 0),
    PRIMARY KEY (doc_type, year)
);

-- Numérotation unique et sûre en concurrence.
CREATE OR REPLACE FUNCTION next_document_number(p_doc_type VARCHAR, p_year INTEGER)
RETURNS VARCHAR AS $$
DECLARE
    v_num INTEGER;
BEGIN
    INSERT INTO document_sequence (doc_type, year, last_number)
    VALUES (p_doc_type, p_year, 1)
    ON CONFLICT (doc_type, year)
    DO UPDATE SET last_number = document_sequence.last_number + 1
    RETURNING last_number INTO v_num;

    RETURN p_doc_type || '-' || p_year || '-' || lpad(v_num::text, 4, '0');
END;
$$ LANGUAGE plpgsql;

-- ----------------------------------------------------------------------------
-- 2. Demande d'achat, pro-forma, budget, approbations
-- ----------------------------------------------------------------------------

CREATE TABLE purchase_request (
    id                  SERIAL PRIMARY KEY,
    reference           VARCHAR(30) NOT NULL UNIQUE,
    requester_id        INTEGER NOT NULL REFERENCES app_user(id),
    cost_center_id      INTEGER NOT NULL REFERENCES cost_center(id),
    fiscal_year         INTEGER NOT NULL,
    need_description    TEXT NOT NULL,
    justification       TEXT NOT NULL,
    requested_date      DATE NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                        CHECK (status IN ('BROUILLON','SOUMIS','APPROUVE','REJETE','COMMANDE','ANNULE')),
    total_ht            NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_ht >= 0),
    selected_proforma_id INTEGER,
    submitted_at        TIMESTAMPTZ,
    approved_at         TIMESTAMPTZ,
    rejection_reason    TEXT,
    cancellation_reason TEXT,
    duplicated_from_id  INTEGER REFERENCES purchase_request(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE purchase_request_line (
    id                  SERIAL PRIMARY KEY,
    purchase_request_id INTEGER NOT NULL REFERENCES purchase_request(id) ON DELETE CASCADE,
    product_id          INTEGER NOT NULL REFERENCES product(id),
    description         TEXT,
    quantity            NUMERIC(14,3) NOT NULL CHECK (quantity > 0),
    estimated_unit_price NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (estimated_unit_price >= 0),
    line_total          NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (line_total >= 0),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE proforma (
    id                  SERIAL PRIMARY KEY,
    purchase_request_id INTEGER NOT NULL REFERENCES purchase_request(id) ON DELETE CASCADE,
    supplier_id         INTEGER NOT NULL REFERENCES supplier(id),
    reference           VARCHAR(80) NOT NULL,
    received_at         DATE NOT NULL DEFAULT CURRENT_DATE,
    delivery_days       INTEGER CHECK (delivery_days IS NULL OR delivery_days >= 0),
    quality_note        TEXT,
    conditions          TEXT,
    currency            VARCHAR(5) NOT NULL DEFAULT 'MGA',
    total_ht            NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_ht >= 0),
    is_selected         BOOLEAN NOT NULL DEFAULT FALSE,
    selection_justification TEXT,
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (purchase_request_id, supplier_id, reference)
);

ALTER TABLE purchase_request
    ADD CONSTRAINT fk_purchase_request_selected_proforma
    FOREIGN KEY (selected_proforma_id) REFERENCES proforma(id);

CREATE TABLE proforma_line (
    id                      SERIAL PRIMARY KEY,
    proforma_id             INTEGER NOT NULL REFERENCES proforma(id) ON DELETE CASCADE,
    purchase_request_line_id INTEGER NOT NULL REFERENCES purchase_request_line(id) ON DELETE CASCADE,
    quantity                NUMERIC(14,3) NOT NULL CHECK (quantity > 0),
    unit_price              NUMERIC(14,2) NOT NULL CHECK (unit_price >= 0),
    tax_rate_id             INTEGER NOT NULL REFERENCES tax_rate(id),
    tax_rate                NUMERIC(5,2) NOT NULL CHECK (tax_rate >= 0 AND tax_rate <= 100),
    line_total_ht           NUMERIC(14,2) NOT NULL CHECK (line_total_ht >= 0),
    UNIQUE (proforma_id, purchase_request_line_id)
);

CREATE TABLE budget_check (
    id                  SERIAL PRIMARY KEY,
    purchase_request_id INTEGER NOT NULL REFERENCES purchase_request(id) ON DELETE CASCADE,
    cost_center_id      INTEGER NOT NULL REFERENCES cost_center(id),
    fiscal_year         INTEGER NOT NULL,
    budget_amount       NUMERIC(14,2) NOT NULL CHECK (budget_amount >= 0),
    committed_before    NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (committed_before >= 0),
    requested_amount    NUMERIC(14,2) NOT NULL CHECK (requested_amount >= 0),
    available_amount    NUMERIC(14,2) NOT NULL,
    status              VARCHAR(20) NOT NULL CHECK (status IN ('OK','INSUFFISANT','EN_ATTENTE')),
    note                TEXT,
    checked_by          INTEGER NOT NULL REFERENCES app_user(id),
    checked_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE approval_step (
    id                  SERIAL PRIMARY KEY,
    document_type       VARCHAR(5) NOT NULL CHECK (document_type IN ('DA','BC')),
    document_id         INTEGER NOT NULL,
    document_version    INTEGER NOT NULL DEFAULT 1 CHECK (document_version > 0),
    level               INTEGER NOT NULL CHECK (level > 0),
    approver_id         INTEGER NOT NULL REFERENCES app_user(id),
    decision            VARCHAR(10) NOT NULL CHECK (decision IN ('APPROUVE','REJETE')),
    motif               TEXT,
    decided_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (document_type, document_id, document_version, level)
);

-- ----------------------------------------------------------------------------
-- 3. Bon de commande
-- ----------------------------------------------------------------------------

CREATE TABLE purchase_order (
    id                  SERIAL PRIMARY KEY,
    reference           VARCHAR(30) NOT NULL UNIQUE,
    purchase_request_id INTEGER NOT NULL REFERENCES purchase_request(id),
    supplier_id         INTEGER NOT NULL REFERENCES supplier(id),
    selected_proforma_id INTEGER REFERENCES proforma(id),
    status              VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                        CHECK (status IN ('BROUILLON','SOUMIS','APPROUVE','REJETE','CLOTURE','ANNULE')),
    reception_status    VARCHAR(20) NOT NULL DEFAULT 'NON_RECU'
                        CHECK (reception_status IN ('NON_RECU','PARTIEL','TOTAL')),
    version             INTEGER NOT NULL DEFAULT 1 CHECK (version > 0),
    currency            VARCHAR(5) NOT NULL DEFAULT 'MGA',
    subtotal_ht         NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (subtotal_ht >= 0),
    tax_total           NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (tax_total >= 0),
    total_ttc           NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_ttc >= 0),
    delivery_days       INTEGER CHECK (delivery_days IS NULL OR delivery_days >= 0),
    conditions          TEXT,
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    submitted_at        TIMESTAMPTZ,
    approved_at         TIMESTAMPTZ,
    rejection_reason    TEXT,
    cancellation_reason TEXT,
    closed_at           TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE purchase_order_line (
    id                      SERIAL PRIMARY KEY,
    purchase_order_id       INTEGER NOT NULL REFERENCES purchase_order(id) ON DELETE CASCADE,
    purchase_request_line_id INTEGER NOT NULL REFERENCES purchase_request_line(id),
    product_id              INTEGER NOT NULL REFERENCES product(id),
    description             TEXT,
    quantity_ordered        NUMERIC(14,3) NOT NULL CHECK (quantity_ordered > 0),
    unit_price              NUMERIC(14,2) NOT NULL CHECK (unit_price >= 0),
    tax_rate                NUMERIC(5,2) NOT NULL CHECK (tax_rate >= 0 AND tax_rate <= 100),
    line_total_ht           NUMERIC(14,2) NOT NULL CHECK (line_total_ht >= 0),
    received_accepted_qty   NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (received_accepted_qty >= 0),
    quarantine_qty          NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (quarantine_qty >= 0),
    invoiced_qty            NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (invoiced_qty >= 0),
    returned_qty            NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (returned_qty >= 0),
    created_at              TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_po_line_received_not_over
        CHECK (received_accepted_qty + quarantine_qty <= quantity_ordered)
);

CREATE TABLE purchase_order_version (
    id                  SERIAL PRIMARY KEY,
    purchase_order_id   INTEGER NOT NULL REFERENCES purchase_order(id) ON DELETE CASCADE,
    version             INTEGER NOT NULL,
    snapshot            JSONB NOT NULL,
    reason              TEXT NOT NULL,
    author_id           INTEGER NOT NULL REFERENCES app_user(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (purchase_order_id, version)
);

-- ----------------------------------------------------------------------------
-- 4. Réception, retour fournisseur, journal de stock
-- ----------------------------------------------------------------------------

CREATE TABLE receipt (
    id                  SERIAL PRIMARY KEY,
    reference           VARCHAR(30) NOT NULL UNIQUE,
    purchase_order_id   INTEGER NOT NULL REFERENCES purchase_order(id),
    supplier_bl_number  VARCHAR(80),
    received_at         TIMESTAMPTZ NOT NULL DEFAULT now(),
    status              VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                        CHECK (status IN ('BROUILLON','VALIDEE')),
    notes               TEXT,
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    validated_by        INTEGER REFERENCES app_user(id),
    validated_at        TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE receipt_line (
    id                  SERIAL PRIMARY KEY,
    receipt_id          INTEGER NOT NULL REFERENCES receipt(id) ON DELETE CASCADE,
    purchase_order_line_id INTEGER NOT NULL REFERENCES purchase_order_line(id),
    quantity_received   NUMERIC(14,3) NOT NULL CHECK (quantity_received >= 0),
    quantity_accepted   NUMERIC(14,3) NOT NULL CHECK (quantity_accepted >= 0),
    quantity_refused    NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (quantity_refused >= 0),
    quantity_quarantine NUMERIC(14,3) NOT NULL DEFAULT 0 CHECK (quantity_quarantine >= 0),
    refusal_reason      TEXT,
    quarantine_reason   TEXT,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_receipt_line_split
        CHECK (quantity_received = quantity_accepted + quantity_refused + quantity_quarantine),
    UNIQUE (receipt_id, purchase_order_line_id)
);

CREATE TABLE supplier_return (
    id                  SERIAL PRIMARY KEY,
    reference           VARCHAR(30) NOT NULL UNIQUE,
    purchase_order_id   INTEGER NOT NULL REFERENCES purchase_order(id),
    receipt_id          INTEGER REFERENCES receipt(id),
    supplier_id         INTEGER NOT NULL REFERENCES supplier(id),
    reason              TEXT NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                        CHECK (status IN ('BROUILLON','VALIDEE')),
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    validated_by        INTEGER REFERENCES app_user(id),
    validated_at        TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE supplier_return_line (
    id                  SERIAL PRIMARY KEY,
    supplier_return_id  INTEGER NOT NULL REFERENCES supplier_return(id) ON DELETE CASCADE,
    purchase_order_line_id INTEGER NOT NULL REFERENCES purchase_order_line(id),
    quantity            NUMERIC(14,3) NOT NULL CHECK (quantity > 0),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (supplier_return_id, purchase_order_line_id)
);

CREATE TABLE stock_movement (
    id                  SERIAL PRIMARY KEY,
    product_id          INTEGER NOT NULL REFERENCES product(id),
    movement_type       VARCHAR(30) NOT NULL
                        CHECK (movement_type IN ('RECEPTION','QUARANTAINE','QUARANTAINE_LIBERATION','RETOUR_FOURNISSEUR')),
    quantity            NUMERIC(14,3) NOT NULL CHECK (quantity > 0),
    source_type         VARCHAR(20) NOT NULL CHECK (source_type IN ('RECEIPT','SUPPLIER_RETURN')),
    source_line_id      INTEGER NOT NULL,
    purchase_order_line_id INTEGER NOT NULL REFERENCES purchase_order_line(id),
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (source_type, source_line_id, movement_type)
);

-- ----------------------------------------------------------------------------
-- 5. Facture, rapprochement, avoir, paiement
-- ----------------------------------------------------------------------------

CREATE TABLE supplier_invoice (
    id                      SERIAL PRIMARY KEY,
    reference               VARCHAR(30) NOT NULL UNIQUE,
    supplier_id             INTEGER NOT NULL REFERENCES supplier(id),
    purchase_order_id       INTEGER NOT NULL REFERENCES purchase_order(id),
    supplier_invoice_number VARCHAR(80) NOT NULL,
    normalized_invoice_number VARCHAR(80) NOT NULL,
    invoice_date            DATE NOT NULL,
    due_date                DATE,
    currency                VARCHAR(5) NOT NULL DEFAULT 'MGA',
    subtotal_ht             NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (subtotal_ht >= 0),
    tax_total               NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (tax_total >= 0),
    total_ttc               NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_ttc >= 0),
    validation_status       VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                            CHECK (validation_status IN ('BROUILLON','BLOQUEE','VALIDEE','REJETEE','ANNULEE')),
    payment_status          VARCHAR(25) NOT NULL DEFAULT 'A_PAYER'
                            CHECK (payment_status IN ('A_PAYER','PARTIELLEMENT_PAYEE','SOLDEE')),
    block_reason            TEXT,
    rejection_reason        TEXT,
    exception_reason        TEXT,
    exception_approved_by   INTEGER REFERENCES app_user(id),
    exception_approved_at   TIMESTAMPTZ,
    created_by              INTEGER NOT NULL REFERENCES app_user(id),
    validated_by            INTEGER REFERENCES app_user(id),
    validated_at            TIMESTAMPTZ,
    cancelled_at            TIMESTAMPTZ,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at              TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX ux_supplier_invoice_number
    ON supplier_invoice (supplier_id, normalized_invoice_number)
    WHERE validation_status NOT IN ('ANNULEE','REJETEE');

CREATE TABLE supplier_invoice_line (
    id                      SERIAL PRIMARY KEY,
    supplier_invoice_id     INTEGER NOT NULL REFERENCES supplier_invoice(id) ON DELETE CASCADE,
    purchase_order_line_id  INTEGER NOT NULL REFERENCES purchase_order_line(id),
    description             TEXT,
    quantity                NUMERIC(14,3) NOT NULL CHECK (quantity > 0),
    unit_price              NUMERIC(14,2) NOT NULL CHECK (unit_price >= 0),
    tax_rate                NUMERIC(5,2) NOT NULL CHECK (tax_rate >= 0 AND tax_rate <= 100),
    line_total_ht           NUMERIC(14,2) NOT NULL CHECK (line_total_ht >= 0),
    created_at              TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE invoice_match_result (
    id                      SERIAL PRIMARY KEY,
    supplier_invoice_id     INTEGER NOT NULL REFERENCES supplier_invoice(id) ON DELETE CASCADE,
    supplier_invoice_line_id INTEGER NOT NULL REFERENCES supplier_invoice_line(id) ON DELETE CASCADE,
    purchase_order_line_id  INTEGER NOT NULL REFERENCES purchase_order_line(id),
    accepted_qty            NUMERIC(14,3) NOT NULL,
    returned_qty            NUMERIC(14,3) NOT NULL,
    already_invoiced_qty    NUMERIC(14,3) NOT NULL,
    billable_qty            NUMERIC(14,3) NOT NULL,
    invoice_qty             NUMERIC(14,3) NOT NULL,
    expected_price          NUMERIC(14,2) NOT NULL,
    invoice_price           NUMERIC(14,2) NOT NULL,
    expected_tax_rate       NUMERIC(5,2) NOT NULL,
    invoice_tax_rate        NUMERIC(5,2) NOT NULL,
    qty_status              VARCHAR(10) NOT NULL CHECK (qty_status IN ('OK','ECHEC')),
    price_status            VARCHAR(10) NOT NULL CHECK (price_status IN ('OK','ECHEC')),
    tax_status              VARCHAR(10) NOT NULL CHECK (tax_status IN ('OK','ECHEC')),
    overall_status          VARCHAR(10) NOT NULL CHECK (overall_status IN ('OK','ECHEC')),
    message                 TEXT,
    created_at              TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE supplier_credit_note (
    id                  SERIAL PRIMARY KEY,
    reference           VARCHAR(30) NOT NULL UNIQUE,
    supplier_id         INTEGER NOT NULL REFERENCES supplier(id),
    invoice_id          INTEGER REFERENCES supplier_invoice(id),
    purchase_order_id   INTEGER REFERENCES purchase_order(id),
    amount_ht           NUMERIC(14,2) NOT NULL CHECK (amount_ht >= 0),
    tax_amount          NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (tax_amount >= 0),
    total_ttc           NUMERIC(14,2) NOT NULL DEFAULT 0 CHECK (total_ttc >= 0),
    reason              TEXT NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'BROUILLON'
                        CHECK (status IN ('BROUILLON','VALIDEE','IMPUTEE','ANNULEE')),
    created_by          INTEGER NOT NULL REFERENCES app_user(id),
    validated_by        INTEGER REFERENCES app_user(id),
    validated_at        TIMESTAMPTZ,
    imputed_at          TIMESTAMPTZ,
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE payment (
    id              SERIAL PRIMARY KEY,
    reference       VARCHAR(30) NOT NULL UNIQUE,
    supplier_id     INTEGER NOT NULL REFERENCES supplier(id),
    payment_date    DATE NOT NULL,
    amount          NUMERIC(14,2) NOT NULL CHECK (amount > 0),
    method          VARCHAR(40) NOT NULL,
    note            TEXT,
    created_by      INTEGER NOT NULL REFERENCES app_user(id),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE payment_allocation (
    id              SERIAL PRIMARY KEY,
    payment_id      INTEGER NOT NULL REFERENCES payment(id) ON DELETE CASCADE,
    invoice_id      INTEGER NOT NULL REFERENCES supplier_invoice(id),
    amount          NUMERIC(14,2) NOT NULL CHECK (amount > 0),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (payment_id, invoice_id)
);

-- ----------------------------------------------------------------------------
-- 6. Audit (ajout seul)
-- ----------------------------------------------------------------------------

CREATE TABLE audit_log (
    id          BIGSERIAL PRIMARY KEY,
    user_id     INTEGER REFERENCES app_user(id),
    action      VARCHAR(80) NOT NULL,
    entity_type VARCHAR(60) NOT NULL,
    entity_id   VARCHAR(60),
    old_values  JSONB,
    new_values  JSONB,
    ip          INET,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- ----------------------------------------------------------------------------
-- 7. Index
-- ----------------------------------------------------------------------------

CREATE INDEX idx_user_role_role ON user_role(role_id);
CREATE INDEX idx_budget_cost_center ON budget(cost_center_id);
CREATE INDEX idx_pr_requester ON purchase_request(requester_id);
CREATE INDEX idx_pr_cost_center ON purchase_request(cost_center_id);
CREATE INDEX idx_pr_status ON purchase_request(status);
CREATE INDEX idx_pr_selected_proforma ON purchase_request(selected_proforma_id);
CREATE INDEX idx_pr_line_request ON purchase_request_line(purchase_request_id);
CREATE INDEX idx_pr_line_product ON purchase_request_line(product_id);
CREATE INDEX idx_proforma_request ON proforma(purchase_request_id);
CREATE INDEX idx_proforma_supplier ON proforma(supplier_id);
CREATE INDEX idx_proforma_line_proforma ON proforma_line(proforma_id);
CREATE INDEX idx_proforma_line_pr_line ON proforma_line(purchase_request_line_id);
CREATE INDEX idx_budget_check_request ON budget_check(purchase_request_id);
CREATE INDEX idx_approval_step_doc ON approval_step(document_type, document_id);
CREATE INDEX idx_approval_step_approver ON approval_step(approver_id);
CREATE INDEX idx_po_request ON purchase_order(purchase_request_id);
CREATE INDEX idx_po_supplier ON purchase_order(supplier_id);
CREATE INDEX idx_po_status ON purchase_order(status);
CREATE INDEX idx_po_line_order ON purchase_order_line(purchase_order_id);
CREATE INDEX idx_po_line_pr_line ON purchase_order_line(purchase_request_line_id);
CREATE INDEX idx_po_line_product ON purchase_order_line(product_id);
CREATE INDEX idx_po_version_order ON purchase_order_version(purchase_order_id);
CREATE INDEX idx_receipt_po ON receipt(purchase_order_id);
CREATE INDEX idx_receipt_status ON receipt(status);
CREATE INDEX idx_receipt_line_receipt ON receipt_line(receipt_id);
CREATE INDEX idx_receipt_line_po_line ON receipt_line(purchase_order_line_id);
CREATE INDEX idx_supplier_return_po ON supplier_return(purchase_order_id);
CREATE INDEX idx_supplier_return_receipt ON supplier_return(receipt_id);
CREATE INDEX idx_supplier_return_line_return ON supplier_return_line(supplier_return_id);
CREATE INDEX idx_supplier_return_line_po_line ON supplier_return_line(purchase_order_line_id);
CREATE INDEX idx_stock_movement_product ON stock_movement(product_id);
CREATE INDEX idx_stock_movement_po_line ON stock_movement(purchase_order_line_id);
CREATE INDEX idx_invoice_supplier ON supplier_invoice(supplier_id);
CREATE INDEX idx_invoice_po ON supplier_invoice(purchase_order_id);
CREATE INDEX idx_invoice_validation_status ON supplier_invoice(validation_status);
CREATE INDEX idx_invoice_line_invoice ON supplier_invoice_line(supplier_invoice_id);
CREATE INDEX idx_invoice_line_po_line ON supplier_invoice_line(purchase_order_line_id);
CREATE INDEX idx_match_result_invoice ON invoice_match_result(supplier_invoice_id);
CREATE INDEX idx_credit_note_supplier ON supplier_credit_note(supplier_id);
CREATE INDEX idx_credit_note_invoice ON supplier_credit_note(invoice_id);
CREATE INDEX idx_payment_supplier ON payment(supplier_id);
CREATE INDEX idx_payment_allocation_payment ON payment_allocation(payment_id);
CREATE INDEX idx_payment_allocation_invoice ON payment_allocation(invoice_id);
CREATE INDEX idx_audit_entity ON audit_log(entity_type, entity_id);
CREATE INDEX idx_audit_user ON audit_log(user_id);
CREATE INDEX idx_audit_created ON audit_log(created_at);

-- ----------------------------------------------------------------------------
-- 8. Triggers
-- ----------------------------------------------------------------------------

CREATE TRIGGER trg_budget_updated_at BEFORE UPDATE ON budget
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
CREATE TRIGGER trg_pr_updated_at BEFORE UPDATE ON purchase_request
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
CREATE TRIGGER trg_po_updated_at BEFORE UPDATE ON purchase_order
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();
CREATE TRIGGER trg_invoice_updated_at BEFORE UPDATE ON supplier_invoice
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

CREATE TRIGGER trg_audit_log_append_only BEFORE UPDATE OR DELETE ON audit_log
    FOR EACH ROW EXECUTE FUNCTION forbid_mutation();
CREATE TRIGGER trg_approval_step_append_only BEFORE UPDATE OR DELETE ON approval_step
    FOR EACH ROW EXECUTE FUNCTION forbid_mutation();

CREATE TRIGGER trg_pr_no_delete BEFORE DELETE ON purchase_request
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_po_no_delete BEFORE DELETE ON purchase_order
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_receipt_no_delete BEFORE DELETE ON receipt
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_supplier_return_no_delete BEFORE DELETE ON supplier_return
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_invoice_no_delete BEFORE DELETE ON supplier_invoice
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_credit_note_no_delete BEFORE DELETE ON supplier_credit_note
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();
CREATE TRIGGER trg_payment_no_delete BEFORE DELETE ON payment
    FOR EACH ROW EXECUTE FUNCTION forbid_delete();

-- ----------------------------------------------------------------------------
-- 9. Données de départ
-- ----------------------------------------------------------------------------

INSERT INTO role (code, label) VALUES
    ('DEMANDEUR', 'Demandeur'),
    ('ACHETEUR', 'Acheteur'),
    ('APPROBATEUR_N1', 'Approbateur niveau 1'),
    ('APPROBATEUR_N2', 'Approbateur niveau 2'),
    ('APPROBATEUR_N3', 'Approbateur niveau 3'),
    ('MAGASINIER', 'Magasinier'),
    ('FINANCE', 'Finance'),
    ('ADMIN', 'Administrateur');

-- Mot de passe commun : Passw0rd!
INSERT INTO app_user (username, password_hash, full_name, email) VALUES
    ('admin',        '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Administrateur', 'admin@example.mg'),
    ('demandeur',    '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Rakoto Demandeur', 'demandeur@example.mg'),
    ('acheteur',     '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Rasoa Acheteur', 'acheteur@example.mg'),
    ('approbateur1', '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Randria Approbateur N1', 'n1@example.mg'),
    ('approbateur2', '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Ravelo Approbateur N2', 'n2@example.mg'),
    ('approbateur3', '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Razafy Approbateur N3', 'n3@example.mg'),
    ('magasinier',   '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Rabe Magasinier', 'magasin@example.mg'),
    ('finance',      '$2y$10$Wt/vA5eArln/xkhmsbwSyOnA4zEMxY.W/naBHqlh4LPRADkv/T.9G', 'Ranaivo Finance', 'finance@example.mg');

INSERT INTO user_role (user_id, role_id)
SELECT u.id, r.id FROM app_user u JOIN role r ON
    (u.username = 'admin' AND r.code = 'ADMIN') OR
    (u.username = 'demandeur' AND r.code = 'DEMANDEUR') OR
    (u.username = 'acheteur' AND r.code = 'ACHETEUR') OR
    (u.username = 'approbateur1' AND r.code = 'APPROBATEUR_N1') OR
    (u.username = 'approbateur2' AND r.code = 'APPROBATEUR_N2') OR
    (u.username = 'approbateur3' AND r.code = 'APPROBATEUR_N3') OR
    (u.username = 'magasinier' AND r.code = 'MAGASINIER') OR
    (u.username = 'finance' AND r.code = 'FINANCE');

INSERT INTO cost_center (code, label) VALUES
    ('CC-INFO', 'Informatique'),
    ('CC-LOG', 'Logistique'),
    ('CC-ADM', 'Administration');

INSERT INTO budget (cost_center_id, fiscal_year, amount)
SELECT cc.id, y.year, y.amount
FROM cost_center cc
JOIN (VALUES
    ('CC-INFO', 2026, 10000000.00),
    ('CC-INFO', 2027, 10000000.00),
    ('CC-LOG', 2026, 5000000.00),
    ('CC-LOG', 2027, 5000000.00),
    ('CC-ADM', 2026, 2000000.00),
    ('CC-ADM', 2027, 2000000.00)
) AS y(code, year, amount) ON y.code = cc.code;

INSERT INTO supplier (code, name, tax_number, email, phone, address) VALUES
    ('FOUR-001', 'Alpha Distribution', 'NIF-001', 'contact@alpha.mg', '034 00 000 01', 'Antananarivo'),
    ('FOUR-002', 'Beta Négoce', 'NIF-002', 'contact@beta.mg', '034 00 000 02', 'Toamasina');

INSERT INTO tax_rate (code, label, rate) VALUES
    ('TVA20', 'TVA 20 %', 20.00),
    ('TVA0', 'Exonéré', 0.00);

INSERT INTO product (code, label, unit, default_tax_rate_id)
SELECT v.code, v.label, v.unit, tr.id
FROM (VALUES
    ('ART-A4', 'Papier A4 (rame)', 'rame', 'TVA20'),
    ('ART-INK', 'Cartouche encre', 'unité', 'TVA20'),
    ('ART-LAP', 'Ordinateur portable', 'unité', 'TVA20'),
    ('ART-CHA', 'Chaise de bureau', 'unité', 'TVA20')
) AS v(code, label, unit, tax_code)
JOIN tax_rate tr ON tr.code = v.tax_code;

INSERT INTO approval_level (level, label, max_amount) VALUES
    (1, 'Niveau 1', 1000000.00),
    (2, 'Niveau 2', 5000000.00),
    (3, 'Niveau 3', NULL);

INSERT INTO app_setting (setting_key, setting_value, description) VALUES
    ('APPROVAL_CUMULATIVE', 'true',  'Validations cumulatives N1 puis N2 puis N3'),
    ('APPROVAL_AMOUNT_BASE', 'HT',   'Montant de référence pour les seuils : HT ou TTC'),
    ('BUDGET_CHECK_REQUIRED', 'true','Contrôle budgétaire obligatoire avant approbation'),
    ('MIN_PROFORMAS', '1',           'Nombre minimum de pro-formas avant approbation'),
    ('PRICE_TOLERANCE_PCT', '0',     'Tolérance de prix du rapprochement (en %)'),
    ('QTY_TOLERANCE_PCT', '0',       'Tolérance de quantité du rapprochement (en %)'),
    ('QUARANTINE_ENABLED', 'false',  'Quarantaine activée'),
    ('COMPANY_NAME', 'Ma Société',   'Nom affiché dans l''application'),
    ('CURRENCY', 'MGA',              'Devise par défaut');

COMMIT;
