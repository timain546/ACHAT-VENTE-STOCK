<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — Achat &amp; Stock</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --brand:#3157d5; }
        body { min-height:100vh; margin:0; background:#f3f5f8; font-family:Inter,"Segoe UI",sans-serif; }
        .login-page { min-height:100vh; display:grid; grid-template-columns:minmax(320px,1fr) minmax(420px,520px); }
        .login-visual { position:relative; overflow:hidden; display:flex; align-items:flex-end; padding:56px; color:#fff; background:linear-gradient(145deg,rgba(17,24,39,.2),rgba(49,87,213,.75)), radial-gradient(circle at 20% 20%,#4f72eb 0,#1e326f 44%,#111827 100%); }
        .login-visual::before { content:""; position:absolute; width:430px; height:430px; right:-140px; top:-150px; border:1px solid rgba(255,255,255,.12); border-radius:50%; box-shadow:0 0 0 65px rgba(255,255,255,.035),0 0 0 130px rgba(255,255,255,.025); }
        .visual-content { position:relative; max-width:520px; }
        .visual-icon { width:58px;height:58px;border-radius:16px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);font-size:1.55rem;margin-bottom:22px; }
        .visual-content h1 { font-size:clamp(2rem,4vw,3.2rem);line-height:1.05;font-weight:780;letter-spacing:-1.5px; }
        .visual-content p { max-width:440px;color:#d7deef;font-size:1.02rem; }
        .login-panel { display:flex; align-items:center; justify-content:center; padding:42px; background:#fff; }
        .login-card { width:min(390px,100%); }
        .login-card h2 { font-size:1.55rem;font-weight:760;letter-spacing:-.35px;margin-bottom:6px; }
        .form-label { color:#596174;font-size:.82rem;font-weight:700; }
        .form-control { min-height:48px;border:1px solid #dde2ea;border-radius:9px;padding:.75rem 1rem; }
        .form-control:focus { border-color:#91a5ed;box-shadow:0 0 0 .22rem rgba(49,87,213,.10); }
        .btn-primary { min-height:48px;border:0;border-radius:9px;background:var(--brand);font-weight:700; }
        .btn-primary:hover { background:#2547b4; }
        .accounts { border-top:1px solid #edf0f4;padding-top:18px;color:#8a91a1;line-height:1.7;font-size:.78rem; }
        @media (max-width:800px) { .login-page{grid-template-columns:1fr}.login-visual{display:none}.login-panel{padding:24px}.login-card{max-width:420px} }
    </style>
</head>
<body>
<div class="login-page">
    <section class="login-visual">
        <div class="visual-content">
            <span class="visual-icon"><i class="bi bi-box-seam"></i></span>
            <h1>Centralisez vos opérations</h1>
            <p>Gérez les demandes, commandes, réceptions, factures et paiements dans un même espace de travail.</p>
        </div>
    </section>
    <main class="login-panel">
        <div class="login-card">
            <h2>Bienvenue</h2>
            <p class="text-secondary mb-4">Connectez-vous à votre espace Achat &amp; Stock.</p>
            <?php if (session()->getFlashdata('error')): ?><div class="alert alert-danger py-2"><?= esc(session()->getFlashdata('error')) ?></div><?php endif; ?>
            <?php if (session()->getFlashdata('success')): ?><div class="alert alert-success py-2"><?= esc(session()->getFlashdata('success')) ?></div><?php endif; ?>
            <form method="post" action="<?= site_url('login') ?>">
                <?= csrf_field() ?>
                <div class="mb-3"><label class="form-label" for="username">Nom d'utilisateur</label><input class="form-control" id="username" name="username" value="<?= old('username') ?>" required autofocus></div>
                <div class="mb-4"><label class="form-label" for="password">Mot de passe</label><input class="form-control" id="password" name="password" type="password" required></div>
                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-box-arrow-in-right me-2"></i>Se connecter</button>
            </form>
            <div class="accounts mt-4"><strong>Comptes de démonstration</strong><br>Mot de passe : <strong>Passw0rd!</strong><br>demandeur · acheteur · approbateur1 · approbateur2 · approbateur3 · magasinier · finance · admin</div>
        </div>
    </main>
</div>
</body>
</html>
