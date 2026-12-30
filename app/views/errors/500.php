<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something Went Wrong | Laboratory Lending System</title>
    <link href="<?= BASE_URL ?>/assets/vendor/bootstrap/bootstrap.min.css" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 text-center">
    <div class="px-3">
        <h1 class="display-4"><?= $databaseDown ? '503' : '500' ?></h1>
        <p class="text-muted"><?= htmlspecialchars($message) ?></p>
        <a href="<?= BASE_URL ?>/" class="btn btn-outline-secondary">Back to Home</a>
    </div>
</body>
</html>