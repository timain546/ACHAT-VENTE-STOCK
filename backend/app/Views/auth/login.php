<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — Module Achat</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#0d1b2a;min-height:100vh;display:flex;align-items:center}.card{border:0;box-shadow:0 10px 30px rgba(0,0,0,.35)}</style>
</head>
<body>
<div class="container" style="max-width: 430px;">
    <div class="card">
        <div class="card-body p-4">
            <h1 class="h4 mb-1 text-center">Module Achat</h1>
            <p class="text-muted text-center mb-4">Achat – Vente – Stock – Inventaire</p>

            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger py-2"><?= esc(session()->getFlashdata('error')) ?></div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success py-2"><?= esc(session()->getFlashdata('success')) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= site_url('login') ?>">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="username">Nom d'utilisateur</label>
                    <input class="form-control" id="username" name="username" value="<?= old('username') ?>" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Mot de passe</label>
                    <input class="form-control" id="password" name="password" type="password" required>
                </div>
                <button class="btn btn-primary w-100" type="submit">Se connecter</button>
            </form>

            <hr class="my-4">
            <p class="small text-muted mb-1">Comptes de test (mot de passe : <strong>Passw0rd!</strong>) :</p>
            <p class="small text-muted mb-0">
                demandeur · acheteur · approbateur1 · approbateur2 · approbateur3 · magasinier · finance · admin
            </p>
        </div>
    </div>
</div>
</body>
</html>
