<?php
$user  = current_user();
$roles = $user['roles'];
$uri   = service('request')->getUri()->getPath();
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? 'Module Achat') ?> — Achat / Vente / Stock</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; }
        .navbar-brand { font-weight: 700; letter-spacing: .3px; }
        .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .table > :not(caption) > * > * { vertical-align: middle; }
        .doc-link { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        .timeline { border-left: 3px solid #dee2e6; margin-left: .5rem; padding-left: 1rem; }
        .timeline-item { position: relative; margin-bottom: 1rem; }
        .timeline-item::before { content: ''; position: absolute; left: -1.42rem; top: .35rem; width: .7rem; height: .7rem; background: #0d6efd; border-radius: 50%; }
        .small-label { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: #6c757d; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?= achat_url() ?>"><i class="bi bi-box-seam me-1"></i> Achat / Vente / Stock</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <?php if ($user['id']): ?>
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link <?= str_contains($uri, '/achats') && ! str_contains($uri, '/demandes') ? 'active' : '' ?>" href="<?= achat_url() ?>"><i class="bi bi-speedometer2"></i> Tableau de bord</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= achat_url('demandes') ?>"><i class="bi bi-file-earmark-text"></i> Demandes</a></li>
                <?php if (has_role('APPROBATEUR_N1', 'APPROBATEUR_N2', 'APPROBATEUR_N3')): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('approbations') ?>"><i class="bi bi-check2-square"></i> Approbations</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="<?= achat_url('commandes') ?>"><i class="bi bi-cart-check"></i> Commandes</a></li>
                <?php if (has_role('MAGASINIER', 'ACHETEUR')): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('receptions') ?>"><i class="bi bi-box-arrow-in-down"></i> Réceptions</a></li>
                <?php endif; ?>
                <?php if (has_role('MAGASINIER')): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('retours') ?>"><i class="bi bi-arrow-return-left"></i> Retours</a></li>
                <?php endif; ?>
                <?php if (has_role('FINANCE')): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('factures') ?>"><i class="bi bi-receipt"></i> Factures</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('paiements') ?>"><i class="bi bi-cash-coin"></i> Paiements</a></li>
                <?php endif; ?>
                <?php if (has_role('ADMIN')): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('admin/referentiels') ?>"><i class="bi bi-sliders"></i> Référentiels</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= achat_url('audit') ?>"><i class="bi bi-journal-text"></i> Audit</a></li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i> <?= esc($user['full_name']) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text small text-muted"><?= esc(implode(', ', $roles)) ?></span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="<?= site_url('logout') ?>"><i class="bi bi-box-arrow-right"></i> Déconnexion</a></li>
                    </ul>
                </li>
            </ul>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main class="container-fluid pb-5">
    <?php if (session()->getFlashdata('success')): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= esc(session()->getFlashdata('success')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= esc(session()->getFlashdata('error')) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?= $content ?? '' ?>
</main>

<footer class="text-center text-muted small py-3">
    Module Achat — CodeIgniter 4 + PostgreSQL — <?= date('Y') ?>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('submit', function (e) {
            if (!confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });
</script>
</body>
</html>
