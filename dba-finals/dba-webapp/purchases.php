<?php
require_once __DIR__ . '/includes/helpers.php';

$packages = q(
    'SELECT package_id, package_name FROM buffet_package ORDER BY package_name',
    [],
    'List buffet packages for the purchases filter.'
)->fetchAll();
$packageIds = array_map(static fn(array $row): int => (int) $row['package_id'], $packages);
$packageId = (int) request_str('package', '0');
if (!in_array($packageId, $packageIds, true)) {
    $packageId = 0;
}

$validDate = static function (string $value): bool {
    $parsed = DateTime::createFromFormat('Y-m-d', $value);
    return $parsed instanceof DateTime && $parsed->format('Y-m-d') === $value;
};
$from = request_str('from', '');
$to = request_str('to', '');
if (!$validDate($from)) {
    $from = '';
}
if (!$validDate($to)) {
    $to = '';
}

$qraw = request_str('q', '');
$idOnly = $qraw !== '' && str_starts_with($qraw, '#');
$qtext = ltrim($qraw, '#');

$sql = 'SELECT p.reservation_id, c.name AS customer, bp.package_name AS package,
               p.quantity AS pax, p.total_amount AS total,
               r.reservation_date, r.reservation_time
        FROM purchase p
        JOIN reservation r USING (reservation_id)
        JOIN customer c USING (customer_id)
        JOIN buffet_package bp USING (package_id)';
$where = [];
$params = [];
if ($packageId > 0) {
    $where[] = 'p.package_id = ?';
    $params[] = $packageId;
}
if ($from !== '' && $to !== '') {
    $where[] = 'r.reservation_date BETWEEN ? AND ?';
    $params[] = $from;
    $params[] = $to;
} elseif ($from !== '') {
    $where[] = 'r.reservation_date >= ?';
    $params[] = $from;
} elseif ($to !== '') {
    $where[] = 'r.reservation_date <= ?';
    $params[] = $to;
}
if ($qtext !== '') {
    if ($idOnly) {
        $where[] = 'CAST(p.reservation_id AS CHAR) LIKE ?';
        $params[] = $qtext;
    } else {
        $where[] = 'c.name LIKE ?';
        $params[] = '%' . $qtext . '%';
    }
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY r.reservation_date, r.reservation_time, p.purchase_id';

$filtered = $packageId > 0 || $from !== '' || $to !== '' || $qtext !== '';
$why = $filtered
    ? 'List purchases filtered by package, reservation date, and customer or #reservation id.'
    : 'List purchases with the customer and reservation date.';
$mark = sql_mark();
$rows = q($sql, $params, $why)->fetchAll();
$sqlPurchases = sql_since($mark);
if ($filtered) {
    $showSqlOpen = true;
}

$pageTitle = 'Purchases';
$nav = 'purchases';
require __DIR__ . '/includes/header.php';
?>
<p class="lede sql-head">Open a reservation to add or remove purchases. <?= sql_icon('Purchases', $sqlPurchases) ?></p>

<form method="get" class="card actions" style="align-items:end">
    <label>Package
        <select name="package">
            <option value="">All</option>
            <?php foreach ($packages as $pkg): ?>
                <option value="<?= (int) $pkg['package_id'] ?>" <?= $packageId === (int) $pkg['package_id'] ? 'selected' : '' ?>><?= h($pkg['package_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <label>Search
        <input type="search" name="q" value="<?= h($qraw) ?>" placeholder="Name or #id">
    </label>
    <button type="submit" class="secondary">Filter</button>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Reservation</th>
                <th>Customer</th>
                <th>Package</th>
                <th>Pax</th>
                <th>Total</th>
                <th>Reservation date</th>
                <th>Reservation time</th>
            </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="7" class="empty"><?= $filtered ? 'No purchases match this filter.' : 'No purchases yet.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><a href="reservation_view.php?id=<?= (int) $row['reservation_id'] ?>">#<?= (int) $row['reservation_id'] ?></a></td>
                <td><?= h($row['customer']) ?></td>
                <td><?= h($row['package']) ?></td>
                <td><?= (int) $row['pax'] ?></td>
                <td><?= money($row['total']) ?></td>
                <td><?= h($row['reservation_date']) ?></td>
                <td><?= h(substr((string) $row['reservation_time'], 0, 5)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
