<?php
require_once __DIR__ . '/helpers.php';
$pageTitle = $pageTitle ?? 'Buffet Desk';
$nav = $nav ?? '';
$cats = ['customers' => ['👤', 'Customers'], 'tables' => ['🪑', 'Dining Tables'], 'packages' => ['🍤', 'Buffet Packages'], 'reservations' => ['📅', 'Reservations'], 'purchases' => ['🧾', 'Purchases'], 'payments' => ['💳', 'Payments']];
function chips(array $cats, string $on): void {
    echo '<div class="chips"><a class="chip ' . ($on === 'dashboard' ? 'on' : '') . '" href="index.php"><b>🍽️</b>All Menu</a>';
    foreach ($cats as $k => [$icon, $label]) {
        echo '<a class="chip ' . ($on === $k ? 'on' : '') . '" href="' . $k . '.php"><b>' . $icon . '</b>' . $label . '</a>';
    }
    echo '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?> · OverCooked</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,800;1,600&family=Poppins:wght@400;500;600&display=swap">
<link rel="stylesheet" href="css/style.css">
<script>try { if (localStorage.theme) document.documentElement.dataset.theme = localStorage.theme; } catch (e) {}</script>
</head>
<body>
<div class="wrapw"><div class="top">
    <a class="logo" href="index.php">OverCooked<small>BUFFET DESK</small></a>
    <nav>
    <?php foreach (['dashboard' => ['index', 'Home'], 'reservations' => ['reservations', 'Reservations'], 'payments' => ['payments', 'Payments'], 'reports' => ['reports', 'Reports']] as $k => [$file, $label]): ?>
        <a class="<?= $nav === $k ? 'on' : '' ?>" href="<?= $file ?>.php"><?= $label ?></a>
    <?php endforeach; ?>
    </nav>
    <a class="btn" href="reservation_form.php">📅 Reserve a Table</a>
</div>
<?php if ($nav !== 'dashboard'): ?><div class="pg"><h1><?= h($pageTitle) ?></h1></div><?php endif; ?>
</div>
<?php if ($nav === 'dashboard'): ?>
<div class="wrapw"><div class="hero"><div>
    <h1>Authentic <em>Buffet</em><br>Bookings Start Here.</h1>
    <p>From table reservations to payments, keep every guest, package and peso in one relational database.</p>
    <a class="btn" href="reports.php">Explore Reports →</a>
</div><div class="plate"><span>🍛</span><span>🍤</span><span>🍢</span><span>🍲</span></div></div></div>
<?php endif; ?>
<div class="sheet"><main class="wrap">
<?php if ($nav !== 'dashboard') { chips($cats, $nav); } ?>
<?php
$flash = take_flash();
$writeSql = take_write_sql();
$GLOBALS['_write_sql'] = $writeSql;
if ($flash):
?>
    <div class="flash flash-<?= h($flash['type']) ?>">
        <span><?= h($flash['message']) ?></span>
        <?php if ($writeSql): ?><?= sql_icon($writeSql['title'] ?? 'Write SQL', $writeSql['entries'] ?? []) ?><?php endif; ?>
    </div>
<?php endif; ?>
