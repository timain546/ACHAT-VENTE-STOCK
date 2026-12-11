<?php
$userRoles = static function (array $user): array {
    $codes = trim((string) ($user['role_codes'] ?? ''));
    if ($codes === '') {
        return [];
    }

    return array_map('trim', explode(',', $codes));
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h1 class="h3 mb-0">Référentiels et paramètres</h1>
        <p class="text-muted mb-0">Utilisateurs, fournisseurs, articles, TVA, centres de coût, budgets et seuils.</p>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-users" type="button">Utilisateurs</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-suppliers" type="button">Fournisseurs</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-products" type="button">Articles</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-taxes" type="button">TVA</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-budgets" type="button">Budgets</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-levels" type="button">Seuils</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-settings" type="button">Paramètres</button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tab-users">
        <div class="card mb-3">
            <div class="card-header">Nouvel utilisateur</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/utilisateurs') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-2"><input class="form-control" name="username" placeholder="Identifiant" required></div>
                    <div class="col-md-3"><input class="form-control" name="full_name" placeholder="Nom complet" required></div>
                    <div class="col-md-3"><input class="form-control" type="email" name="email" placeholder="Email"></div>
                    <div class="col-md-2"><input class="form-control" type="password" name="password" placeholder="Mot de passe" minlength="6" required></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Créer</button></div>
                    <div class="col-12">
                        <div class="d-flex flex-wrap gap-3 mt-1">
                            <?php foreach ($roles as $role): ?>
                                <label class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="roles[]" value="<?= esc($role['code']) ?>">
                                    <span class="form-check-label small"><?= esc($role['code']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header">Utilisateurs (<?= count($users) ?>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Identifiant</th><th>Nom complet</th><th>Email</th><th>Rôles</th><th>Actif</th><th style="min-width: 360px;">Mise à jour</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php $assigned = $userRoles($user); ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($user['username']) ?></td>
                            <td><?= esc($user['full_name']) ?></td>
                            <td><?= esc($user['email'] ?? '—') ?></td>
                            <td><?php foreach ($assigned as $code): ?><span class="badge text-bg-light border me-1"><?= esc($code) ?></span><?php endforeach; ?></td>
                            <td><?= $user['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                            <td>
                                <form method="post" action="<?= achat_url('admin/utilisateurs/' . $user['id']) ?>">
                                    <?= csrf_field() ?>
                                    <div class="row g-1 align-items-center">
                                        <div class="col-5"><input class="form-control form-control-sm" name="full_name" value="<?= esc($user['full_name']) ?>" required></div>
                                        <div class="col-4"><input class="form-control form-control-sm" type="email" name="email" value="<?= esc($user['email'] ?? '') ?>" placeholder="Email"></div>
                                        <div class="col-3"><input class="form-control form-control-sm" type="password" name="password" placeholder="Nouveau MDP"></div>
                                        <div class="col-12 d-flex flex-wrap gap-2 mt-1">
                                            <?php foreach ($roles as $role): ?>
                                                <label class="form-check mb-0">
                                                    <input class="form-check-input" type="checkbox" name="roles[]" value="<?= esc($role['code']) ?>" <?= in_array($role['code'], $assigned, true) ? 'checked' : '' ?>>
                                                    <span class="form-check-label small"><?= esc($role['code']) ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="col-8 d-flex align-items-center gap-2 mt-1">
                                            <label class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $user['is_active'] ? 'checked' : '' ?>>
                                                <span class="form-check-label small">Actif</span>
                                            </label>
                                        </div>
                                        <div class="col-4 text-end"><button class="btn btn-sm btn-outline-primary" type="submit">Enregistrer</button></div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-suppliers">
        <div class="card mb-3">
            <div class="card-header">Nouveau fournisseur</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/fournisseurs') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-2"><input class="form-control" name="code" placeholder="Code" required></div>
                    <div class="col-md-3"><input class="form-control" name="name" placeholder="Nom" required></div>
                    <div class="col-md-2"><input class="form-control" name="tax_number" placeholder="NIF / STAT"></div>
                    <div class="col-md-2"><input class="form-control" type="email" name="email" placeholder="Email"></div>
                    <div class="col-md-2"><input class="form-control" name="phone" placeholder="Téléphone"></div>
                    <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Créer</button></div>
                    <div class="col-12"><input class="form-control" name="address" placeholder="Adresse"></div>
                </div>
            </form>
        </div>
        <div class="card">
            <div class="card-header">Fournisseurs (<?= count($suppliers) ?>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Code</th><th>Nom</th><th>NIF</th><th>Email</th><th>Téléphone</th><th>Adresse</th><th>Actif</th><th style="min-width: 320px;">Mise à jour</th></tr></thead>
                    <tbody>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($supplier['code']) ?></td>
                            <td><?= esc($supplier['name']) ?></td>
                            <td><?= esc($supplier['tax_number'] ?? '—') ?></td>
                            <td><?= esc($supplier['email'] ?? '—') ?></td>
                            <td><?= esc($supplier['phone'] ?? '—') ?></td>
                            <td class="text-truncate" style="max-width: 180px;"><?= esc($supplier['address'] ?? '—') ?></td>
                            <td><?= $supplier['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                            <td>
                                <form method="post" action="<?= achat_url('admin/fournisseurs/' . $supplier['id']) ?>">
                                    <?= csrf_field() ?>
                                    <div class="row g-1">
                                        <div class="col-12"><input class="form-control form-control-sm" name="name" value="<?= esc($supplier['name']) ?>" required></div>
                                        <div class="col-6"><input class="form-control form-control-sm" name="tax_number" value="<?= esc($supplier['tax_number'] ?? '') ?>" placeholder="NIF"></div>
                                        <div class="col-6"><input class="form-control form-control-sm" name="phone" value="<?= esc($supplier['phone'] ?? '') ?>" placeholder="Téléphone"></div>
                                        <div class="col-12"><input class="form-control form-control-sm" type="email" name="email" value="<?= esc($supplier['email'] ?? '') ?>" placeholder="Email"></div>
                                        <div class="col-12"><input class="form-control form-control-sm" name="address" value="<?= esc($supplier['address'] ?? '') ?>" placeholder="Adresse"></div>
                                        <div class="col-6 d-flex align-items-center">
                                            <label class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $supplier['is_active'] ? 'checked' : '' ?>>
                                                <span class="form-check-label small">Actif</span>
                                            </label>
                                        </div>
                                        <div class="col-6 text-end"><button class="btn btn-sm btn-outline-primary" type="submit">Enregistrer</button></div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-products">
        <div class="card mb-3">
            <div class="card-header">Nouvel article</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/articles') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-2"><input class="form-control" name="code" placeholder="Code" required></div>
                    <div class="col-md-4"><input class="form-control" name="label" placeholder="Libellé" required></div>
                    <div class="col-md-2"><input class="form-control" name="unit" placeholder="Unité (unité, kg, L...)"></div>
                    <div class="col-md-3">
                        <select class="form-select" name="default_tax_rate_id">
                            <option value="">— TVA par défaut —</option>
                            <?php foreach ($taxRates as $tax): ?>
                                <option value="<?= (int) $tax['id'] ?>"><?= esc($tax['code'] . ' — ' . pct_fr($tax['rate'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Créer</button></div>
                </div>
            </form>
        </div>
        <div class="card">
            <div class="card-header">Articles (<?= count($products) ?>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Code</th><th>Libellé</th><th>Unité</th><th>TVA par défaut</th><th>Actif</th><th style="min-width: 380px;">Mise à jour</th></tr></thead>
                    <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($product['code']) ?></td>
                            <td><?= esc($product['label']) ?></td>
                            <td><?= esc($product['unit']) ?></td>
                            <td><?= esc($product['tax_label'] ?? '—') ?></td>
                            <td><?= $product['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                            <td>
                                <form method="post" action="<?= achat_url('admin/articles/' . $product['id']) ?>">
                                    <?= csrf_field() ?>
                                    <div class="row g-1 align-items-center">
                                        <div class="col-6"><input class="form-control form-control-sm" name="label" value="<?= esc($product['label']) ?>" required></div>
                                        <div class="col-3"><input class="form-control form-control-sm" name="unit" value="<?= esc($product['unit']) ?>"></div>
                                        <div class="col-3">
                                            <select class="form-select form-select-sm" name="default_tax_rate_id">
                                                <option value="">— TVA —</option>
                                                <?php foreach ($taxRates as $tax): ?>
                                                    <option value="<?= (int) $tax['id'] ?>" <?= (string) ($product['default_tax_rate_id'] ?? '') === (string) $tax['id'] ? 'selected' : '' ?>><?= esc($tax['code']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6 d-flex align-items-center">
                                            <label class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $product['is_active'] ? 'checked' : '' ?>>
                                                <span class="form-check-label small">Actif</span>
                                            </label>
                                        </div>
                                        <div class="col-6 text-end"><button class="btn btn-sm btn-outline-primary" type="submit">Enregistrer</button></div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-taxes">
        <div class="card mb-3">
            <div class="card-header">Nouveau taux de TVA</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/taux-tva') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-2"><input class="form-control" name="code" placeholder="Code" required></div>
                    <div class="col-md-4"><input class="form-control" name="label" placeholder="Libellé" required></div>
                    <div class="col-md-3"><input class="form-control" type="number" min="0" max="100" step="0.01" name="rate" placeholder="Taux (%)" required></div>
                    <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Créer</button></div>
                </div>
            </form>
        </div>
        <div class="card">
            <div class="card-header">Taux de TVA (<?= count($taxRates) ?>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Code</th><th>Libellé</th><th class="text-end">Taux</th><th>Actif</th></tr></thead>
                    <tbody>
                    <?php foreach ($taxRates as $tax): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($tax['code']) ?></td>
                            <td><?= esc($tax['label']) ?></td>
                            <td class="text-end"><?= pct_fr($tax['rate']) ?></td>
                            <td><?= $tax['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-budgets">
        <div class="card mb-3">
            <div class="card-header">Centres de coût</div>
            <form class="card-body mb-2" method="post" action="<?= achat_url('admin/centres-cout') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-3"><input class="form-control" name="code" placeholder="Code" required></div>
                    <div class="col-md-6"><input class="form-control" name="label" placeholder="Libellé" required></div>
                    <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Créer le centre</button></div>
                </div>
            </form>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Code</th><th>Libellé</th><th>Actif</th><th style="min-width: 320px;">Mise à jour</th></tr></thead>
                    <tbody>
                    <?php foreach ($costCenters as $center): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($center['code']) ?></td>
                            <td><?= esc($center['label']) ?></td>
                            <td><?= $center['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                            <td>
                                <form method="post" action="<?= achat_url('admin/centres-cout/' . $center['id']) ?>">
                                    <?= csrf_field() ?>
                                    <div class="row g-1 align-items-center">
                                        <div class="col-7"><input class="form-control form-control-sm" name="label" value="<?= esc($center['label']) ?>" required></div>
                                        <div class="col-3">
                                            <label class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $center['is_active'] ? 'checked' : '' ?>>
                                                <span class="form-check-label small">Actif</span>
                                            </label>
                                        </div>
                                        <div class="col-2 text-end"><button class="btn btn-sm btn-outline-primary" type="submit">OK</button></div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Définir un budget</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/budgets') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-4">
                        <select class="form-select" name="cost_center_id" required>
                            <option value="">— Centre de coût —</option>
                            <?php foreach ($costCenters as $center): ?>
                                <option value="<?= (int) $center['id'] ?>"><?= esc($center['code'] . ' — ' . $center['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2"><input class="form-control" type="number" min="2000" max="2200" name="fiscal_year" value="<?= date('Y') ?>" required></div>
                    <div class="col-md-4"><input class="form-control" type="number" min="0" step="0.01" name="amount" placeholder="Montant" required></div>
                    <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Enregistrer</button></div>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-header">Budgets (<?= count($budgets) ?>)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Exercice</th><th>Centre de coût</th><th class="text-end">Montant</th></tr></thead>
                    <tbody>
                    <?php foreach ($budgets as $budget): ?>
                        <tr>
                            <td><?= (int) $budget['fiscal_year'] ?></td>
                            <td><?= esc($budget['cost_center_code'] . ' — ' . $budget['cost_center_label']) ?></td>
                            <td class="text-end"><?= money_fr($budget['amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($budgets === []): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">Aucun budget.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-levels">
        <div class="card mb-3">
            <div class="card-header">Seuil d'approbation</div>
            <form class="card-body" method="post" action="<?= achat_url('admin/seuils') ?>">
                <?= csrf_field() ?>
                <div class="row g-2">
                    <div class="col-md-2"><input class="form-control" type="number" min="1" name="level" placeholder="Niveau" required></div>
                    <div class="col-md-4"><input class="form-control" name="label" placeholder="Libellé" required></div>
                    <div class="col-md-3"><input class="form-control" type="number" min="0.01" step="0.01" name="max_amount" placeholder="Montant max (vide = illimité)"></div>
                    <div class="col-md-2">
                        <label class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" checked>
                            <span class="form-check-label">Actif</span>
                        </label>
                    </div>
                    <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">OK</button></div>
                </div>
            </form>
        </div>
        <div class="card">
            <div class="card-header">Seuils configurés</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Niveau</th><th>Libellé</th><th class="text-end">Montant max</th><th>Actif</th></tr></thead>
                    <tbody>
                    <?php foreach ($levels as $level): ?>
                        <tr>
                            <td class="fw-semibold">N<?= (int) $level['level'] ?></td>
                            <td><?= esc($level['label']) ?></td>
                            <td class="text-end"><?= $level['max_amount'] === null ? 'Illimité' : money_fr($level['max_amount']) ?></td>
                            <td><?= $level['is_active'] ? '<span class="badge text-bg-success">Oui</span>' : '<span class="badge text-bg-secondary">Non</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-settings">
        <div class="card">
            <div class="card-header">Paramètres applicatifs</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Clé</th><th>Description</th><th style="min-width: 380px;">Valeur</th></tr></thead>
                    <tbody>
                    <?php foreach ($settings as $setting): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($setting['setting_key']) ?></td>
                            <td class="text-muted small"><?= esc($setting['description'] ?? '') ?></td>
                            <td>
                                <form method="post" action="<?= achat_url('admin/parametres') ?>" class="d-flex gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="setting_key" value="<?= esc($setting['setting_key']) ?>">
                                    <input class="form-control form-control-sm" name="setting_value" value="<?= esc($setting['setting_value']) ?>">
                                    <button class="btn btn-sm btn-outline-primary text-nowrap" type="submit">Enregistrer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
