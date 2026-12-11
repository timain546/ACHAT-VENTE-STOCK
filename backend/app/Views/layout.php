<?php
$user  = current_user();
$roles = $user['roles'];
$uri   = trim((string) service('request')->getUri()->getPath(), '/');

// Retrouver uniquement la partie située après /achats, afin que les sous-pages
// surlignent leur menu principal sans activer accidentellement un autre lien.
$modulePath = '';
if (preg_match('#(?:^|/)achats(?:/(.*))?$#', $uri, $matches)) {
    $modulePath = trim($matches[1] ?? '', '/');
}

$isActive = static function (string $route) use ($modulePath): bool {
    $route = trim($route, '/');

    return $route === ''
        ? $modulePath === ''
        : $modulePath === $route || str_starts_with($modulePath, $route . '/');
};
$initials = mb_strtoupper(mb_substr($user['full_name'] ?? 'U', 0, 1));
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($title ?? 'Module Achat') ?> — Achat / Vente / Stock</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= base_url('assets/css/app.css') ?>" rel="stylesheet">
</head>
<body>
<aside class="app-sidebar" id="appSidebar">
    <a class="sidebar-brand" href="<?= achat_url() ?>">
        <span class="brand-mark"><i class="bi bi-box-seam"></i></span>
        <span class="brand-text">Achat &amp; Stock<small>Gestion d'entreprise</small></span>
    </a>

    <?php if ($user['id']): ?>
    <div class="sidebar-scroll">
        <div class="sidebar-label">Navigation</div>
        <nav class="sidebar-nav">
            <a class="sidebar-link <?= $isActive('') ? 'active' : '' ?>" href="<?= achat_url() ?>">
                <i class="bi bi-grid-1x2"></i><span>Tableau de bord</span>
            </a>
            <a class="sidebar-link <?= $isActive('demandes') ? 'active' : '' ?>" href="<?= achat_url('demandes') ?>">
                <i class="bi bi-file-earmark-text"></i><span>Demandes d'achat</span>
            </a>
            <?php if (has_role('APPROBATEUR_N1', 'APPROBATEUR_N2', 'APPROBATEUR_N3')): ?>
            <a class="sidebar-link <?= $isActive('approbations') ? 'active' : '' ?>" href="<?= achat_url('approbations') ?>">
                <i class="bi bi-check2-square"></i><span>Approbations</span>
            </a>
            <?php endif; ?>
            <a class="sidebar-link <?= $isActive('commandes') ? 'active' : '' ?>" href="<?= achat_url('commandes') ?>">
                <i class="bi bi-cart-check"></i><span>Commandes</span>
            </a>

            <?php if (has_role('MAGASINIER', 'ACHETEUR') || has_role('MAGASINIER')): ?>
            <div class="sidebar-label">Logistique</div>
            <?php endif; ?>
            <?php if (has_role('MAGASINIER', 'ACHETEUR')): ?>
            <a class="sidebar-link <?= $isActive('receptions') ? 'active' : '' ?>" href="<?= achat_url('receptions') ?>">
                <i class="bi bi-box-arrow-in-down"></i><span>Réceptions</span>
            </a>
            <?php endif; ?>
            <?php if (has_role('MAGASINIER')): ?>
            <a class="sidebar-link <?= $isActive('retours') ? 'active' : '' ?>" href="<?= achat_url('retours') ?>">
                <i class="bi bi-arrow-return-left"></i><span>Retours</span>
            </a>
            <?php endif; ?>

            <?php if (has_role('FINANCE')): ?>
            <div class="sidebar-label">Finance</div>
            <a class="sidebar-link <?= $isActive('factures') ? 'active' : '' ?>" href="<?= achat_url('factures') ?>">
                <i class="bi bi-receipt"></i><span>Factures</span>
            </a>
            <a class="sidebar-link <?= $isActive('paiements') ? 'active' : '' ?>" href="<?= achat_url('paiements') ?>">
                <i class="bi bi-cash-coin"></i><span>Paiements</span>
            </a>
            <?php endif; ?>

            <?php if (has_role('ADMIN')): ?>
            <div class="sidebar-label">Administration</div>
            <a class="sidebar-link <?= $isActive('admin/referentiels') ? 'active' : '' ?>" href="<?= achat_url('admin/referentiels') ?>">
                <i class="bi bi-sliders"></i><span>Référentiels</span>
            </a>
            <a class="sidebar-link <?= $isActive('audit') ? 'active' : '' ?>" href="<?= achat_url('audit') ?>">
                <i class="bi bi-journal-text"></i><span>Journal d'audit</span>
            </a>
            <?php endif; ?>
        </nav>
    </div>

    <div class="sidebar-user">
        <div class="dropdown">
            <button class="dropdown-toggle" type="button" data-bs-toggle="dropdown">
                <span class="user-avatar"><?= esc($initials) ?></span>
                <span class="flex-grow-1"><strong class="d-block small"><?= esc($user['full_name']) ?></strong><small class="text-secondary"><?= esc(implode(', ', $roles)) ?></small></span>
                <i class="bi bi-three-dots-vertical text-secondary"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end w-100">
                <li><a class="dropdown-item text-danger" href="<?= site_url('logout') ?>"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="app-shell">
    <header class="topbar">
        <div class="d-flex align-items-center gap-3 page-context">
            <button class="icon-button d-lg-none" id="sidebarToggle" type="button" aria-label="Ouvrir le menu"><i class="bi bi-list fs-5"></i></button>
            <div>
                <div class="breadcrumb"><span><?= esc($breadcrumb ?? 'Module Achat') ?></span></div>
                <h1><?= esc($title ?? 'Tableau de bord') ?></h1>
            </div>
        </div>
        <div class="topbar-actions">
            <span class="topbar-role badge text-bg-light border"><?= esc(implode(' · ', $roles) ?: 'Utilisateur') ?></span>
            <a class="icon-button" href="<?= site_url('logout') ?>" title="Déconnexion"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </header>

    <main class="content-shell">
        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert"><i class="bi bi-check-circle me-2"></i><?= esc(session()->getFlashdata('success')) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert"><i class="bi bi-exclamation-circle me-2"></i><?= esc(session()->getFlashdata('error')) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?= $content ?? '' ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('submit', function (e) { if (!confirm(el.getAttribute('data-confirm'))) e.preventDefault(); });
    });
    const sidebar = document.getElementById('appSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const toggle = document.getElementById('sidebarToggle');
    const closeSidebar = () => { sidebar?.classList.remove('show'); overlay?.classList.remove('show'); };
    toggle?.addEventListener('click', () => { sidebar?.classList.toggle('show'); overlay?.classList.toggle('show'); });
    overlay?.addEventListener('click', closeSidebar);
    window.addEventListener('resize', () => { if (window.innerWidth >= 992) closeSidebar(); });
</script>
</body>
</html>
