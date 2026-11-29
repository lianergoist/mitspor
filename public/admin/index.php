<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/csrf.php';
require_once __DIR__ . '/../../app/auth.php';

$userId = require_login();
$user = current_user($userId);

if ($user === null) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

if (!$user['is_admin']) {
    http_response_code(403);
    echo 'Ingen adgang.';
    exit;
}

$pdo = get_db();

// Konti, der har fået advarsel om sletning (se app/inactive_accounts.php).
$warned = $pdo->query(
    "SELECT id, display_name, email, last_active_at, inactivity_warning_level, inactivity_warned_at, storage_used_bytes
     FROM users
     WHERE status = 'active' AND inactivity_warning_level > 0
     ORDER BY last_active_at ASC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <title>Admin</title>
</head>
<body>

<p><a href="/admin/statistik.php">Statistik</a></p>

<h1>Inaktive konti med advarsel (<?= count($warned) ?>)</h1>
<p>Advarsel 1 sendes 30 dage før sletning, advarsel 2 syv dage før. Logger brugeren ind, nulstilles advarslen.</p>

<?php if (empty($warned)): ?>
    <p>Ingen konti har fået advarsel lige nu.</p>
<?php else: ?>
    <table>
        <tr><th>Navn</th><th>E-mail</th><th>Sidst aktiv</th><th>Advarsel</th><th>Sendt</th><th>Lager</th></tr>
        <?php foreach ($warned as $w): ?>
            <tr>
                <td><?= htmlspecialchars($w['display_name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($w['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $w['last_active_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= (int) $w['inactivity_warning_level'] ?></td>
                <td><?= htmlspecialchars((string) $w['inactivity_warned_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= number_format($w['storage_used_bytes'] / 1024 / 1024, 1, ',', '.') ?> MB</td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

</body>
</html>
