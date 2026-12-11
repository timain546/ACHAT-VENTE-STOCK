<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// ---------------------------------------------------------------------------
// Authentification
// ---------------------------------------------------------------------------
$routes->get('/', 'Achat\Auth::login');
$routes->get('login', 'Achat\Auth::login');
$routes->post('login', 'Achat\Auth::attempt');
$routes->get('logout', 'Achat\Auth::logout');

// ---------------------------------------------------------------------------
// Groupe /achats (module ACHAT uniquement)
// ---------------------------------------------------------------------------
$routes->group('achats', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('/', 'Achat\Dashboard::index');

    // Demandes d'achat -------------------------------------------------------
    $routes->get('demandes', 'Achat\PurchaseRequest::index');
    $routes->get('demandes/creer', 'Achat\PurchaseRequest::create', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes', 'Achat\PurchaseRequest::store', ['filter' => 'role:DEMANDEUR']);
    $routes->get('demandes/(:num)', 'Achat\PurchaseRequest::show/$1');
    $routes->get('demandes/(:num)/modifier', 'Achat\PurchaseRequest::edit/$1', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes/(:num)/modifier', 'Achat\PurchaseRequest::update/$1', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes/(:num)/soumettre', 'Achat\PurchaseRequest::submit/$1', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes/(:num)/dupliquer', 'Achat\PurchaseRequest::duplicate/$1', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes/(:num)/annuler', 'Achat\PurchaseRequest::cancel/$1', ['filter' => 'role:DEMANDEUR']);
    $routes->post('demandes/(:num)/budget', 'Achat\PurchaseRequest::budgetCheck/$1', ['filter' => 'role:FINANCE']);

    // Pro-formas -------------------------------------------------------------
    $routes->get('demandes/(:num)/proformas/creer', 'Achat\Proforma::create/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('demandes/(:num)/proformas', 'Achat\Proforma::store/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('demandes/(:num)/proformas/selectionner', 'Achat\Proforma::select/$1', ['filter' => 'role:ACHETEUR']);
    $routes->get('demandes/(:num)/proformas/comparer', 'Achat\Proforma::compare/$1');

    // Approbations -----------------------------------------------------------
    $routes->get('approbations', 'Achat\Approval::index', ['filter' => 'role:APPROBATEUR_N1,APPROBATEUR_N2,APPROBATEUR_N3']);
    $routes->post('approbations/(:alpha)/(:num)/approuver', 'Achat\Approval::approve/$1/$2', ['filter' => 'role:APPROBATEUR_N1,APPROBATEUR_N2,APPROBATEUR_N3']);
    $routes->post('approbations/(:alpha)/(:num)/rejeter', 'Achat\Approval::reject/$1/$2', ['filter' => 'role:APPROBATEUR_N1,APPROBATEUR_N2,APPROBATEUR_N3']);

    // Bons de commande -------------------------------------------------------
    $routes->get('commandes', 'Achat\PurchaseOrder::index');
    $routes->get('commandes/creer/(:num)', 'Achat\PurchaseOrder::create/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/creer/(:num)', 'Achat\PurchaseOrder::create/$1', ['filter' => 'role:ACHETEUR']);
    $routes->get('commandes/(:num)', 'Achat\PurchaseOrder::show/$1');
    $routes->get('commandes/(:num)/modifier', 'Achat\PurchaseOrder::edit/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/(:num)/modifier', 'Achat\PurchaseOrder::edit/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/(:num)/soumettre', 'Achat\PurchaseOrder::submit/$1', ['filter' => 'role:ACHETEUR']);
    $routes->get('commandes/(:num)/avenant', 'Achat\PurchaseOrder::amend/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/(:num)/avenant', 'Achat\PurchaseOrder::amend/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/(:num)/cloturer', 'Achat\PurchaseOrder::close/$1', ['filter' => 'role:ACHETEUR']);
    $routes->post('commandes/(:num)/annuler', 'Achat\PurchaseOrder::cancel/$1', ['filter' => 'role:ACHETEUR']);

    // Réceptions -------------------------------------------------------------
    $routes->get('receptions', 'Achat\Receipt::index');
    $routes->get('receptions/creer/(:num)', 'Achat\Receipt::create/$1', ['filter' => 'role:MAGASINIER']);
    $routes->post('receptions/creer/(:num)', 'Achat\Receipt::create/$1', ['filter' => 'role:MAGASINIER']);
    $routes->get('receptions/(:num)', 'Achat\Receipt::show/$1');
    $routes->post('receptions/(:num)/valider', 'Achat\Receipt::validateReceipt/$1', ['filter' => 'role:MAGASINIER']);
    $routes->post('receptions/lignes/(:num)/liberer-quarantaine', 'Achat\Receipt::releaseQuarantine/$1', ['filter' => 'role:MAGASINIER']);
    $routes->post('receptions/lignes/(:num)/refuser-quarantaine', 'Achat\Receipt::refuseQuarantine/$1', ['filter' => 'role:MAGASINIER']);

    // Retours fournisseurs ---------------------------------------------------
    $routes->get('retours', 'Achat\SupplierReturn::index', ['filter' => 'role:MAGASINIER']);
    $routes->get('retours/creer/(:num)', 'Achat\SupplierReturn::create/$1', ['filter' => 'role:MAGASINIER']);
    $routes->post('retours/creer/(:num)', 'Achat\SupplierReturn::create/$1', ['filter' => 'role:MAGASINIER']);
    $routes->get('retours/(:num)', 'Achat\SupplierReturn::show/$1', ['filter' => 'role:MAGASINIER']);
    $routes->post('retours/(:num)/valider', 'Achat\SupplierReturn::validateReturn/$1', ['filter' => 'role:MAGASINIER']);

    // Factures, avoirs -------------------------------------------------------
    $routes->get('factures', 'Achat\Invoice::index', ['filter' => 'role:FINANCE']);
    $routes->get('factures/creer/(:num)', 'Achat\Invoice::create/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/creer/(:num)', 'Achat\Invoice::create/$1', ['filter' => 'role:FINANCE']);
    $routes->get('factures/avoirs', 'Achat\Invoice::credits', ['filter' => 'role:FINANCE']);
    $routes->post('factures/avoirs/(:num)/valider', 'Achat\Invoice::validateCredit/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/avoirs/(:num)/imputer', 'Achat\Invoice::imputeCredit/$1', ['filter' => 'role:FINANCE']);
    $routes->get('factures/(:num)', 'Achat\Invoice::show/$1', ['filter' => 'role:FINANCE']);
    $routes->get('factures/(:num)/modifier', 'Achat\Invoice::edit/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/modifier', 'Achat\Invoice::edit/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/valider', 'Achat\Invoice::validateInvoice/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/exception', 'Achat\Invoice::exception/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/rejeter', 'Achat\Invoice::reject/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/annuler', 'Achat\Invoice::cancel/$1', ['filter' => 'role:FINANCE']);
    $routes->post('factures/(:num)/avoir', 'Achat\Invoice::createCreditNote/$1', ['filter' => 'role:FINANCE']);

    // Paiements --------------------------------------------------------------
    $routes->get('paiements', 'Achat\Payment::index', ['filter' => 'role:FINANCE']);
    $routes->get('paiements/creer', 'Achat\Payment::create', ['filter' => 'role:FINANCE']);
    $routes->post('paiements/creer', 'Achat\Payment::create', ['filter' => 'role:FINANCE']);
    $routes->get('paiements/(:num)', 'Achat\Payment::show/$1', ['filter' => 'role:FINANCE']);

    // Référentiels et audit --------------------------------------------------
    $routes->get('admin/referentiels', 'Achat\Referential::index', ['filter' => 'role:ADMIN']);
    $routes->post('admin/parametres', 'Achat\Referential::saveSetting', ['filter' => 'role:ADMIN']);
    $routes->post('admin/utilisateurs', 'Achat\Referential::storeUser', ['filter' => 'role:ADMIN']);
    $routes->post('admin/utilisateurs/(:num)', 'Achat\Referential::updateUser/$1', ['filter' => 'role:ADMIN']);
    $routes->post('admin/fournisseurs', 'Achat\Referential::storeSupplier', ['filter' => 'role:ADMIN']);
    $routes->post('admin/fournisseurs/(:num)', 'Achat\Referential::updateSupplier/$1', ['filter' => 'role:ADMIN']);
    $routes->post('admin/articles', 'Achat\Referential::storeProduct', ['filter' => 'role:ADMIN']);
    $routes->post('admin/articles/(:num)', 'Achat\Referential::updateProduct/$1', ['filter' => 'role:ADMIN']);
    $routes->post('admin/taux-tva', 'Achat\Referential::storeTaxRate', ['filter' => 'role:ADMIN']);
    $routes->post('admin/centres-cout', 'Achat\Referential::storeCostCenter', ['filter' => 'role:ADMIN']);
    $routes->post('admin/centres-cout/(:num)', 'Achat\Referential::updateCostCenter/$1', ['filter' => 'role:ADMIN']);
    $routes->post('admin/budgets', 'Achat\Referential::saveBudget', ['filter' => 'role:ADMIN']);
    $routes->post('admin/seuils', 'Achat\Referential::saveApprovalLevel', ['filter' => 'role:ADMIN']);

    $routes->get('audit', 'Achat\Audit::index', ['filter' => 'role:ADMIN']);
});
