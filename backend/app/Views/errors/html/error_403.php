<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Accès refusé</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="card mx-auto" style="max-width: 560px;">
        <div class="card-body p-4 text-center">
            <h1 class="h3 text-danger">403 — Accès refusé</h1>
            <p class="text-muted"><?= esc($message ?? 'Vous n\'avez pas les droits nécessaires.') ?></p>
            <p class="mb-0"><a class="btn btn-outline-dark" href="<?= achat_url() ?>">Retour au tableau de bord</a></p>
        </div>
    </div>
</div>
</body>
</html>
