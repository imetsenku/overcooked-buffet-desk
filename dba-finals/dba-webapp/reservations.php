<?php
require_once __DIR__ . '/includes/helpers.php';

$from = request_str('from', date('Y-m-d', strtotime('-30 days')));
$to = request_str('to', date('Y-m-d', strtotime('+60 days')));
$status = request_str('status');
$pay = request_str('pay');
if (!in_array($pay, ['unpaid', 'partial', 'paid'], true)) {
    $pay = '';
}
$qraw = request_str('q', '');
$idOnly = $qraw !== '' && str_starts_with($qraw, '#');
$qtext = ltrim($qraw, '#');

$billedSql = '(SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id)';
$paidSql = '(SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id)';

$sql = "SELECT r.reservation_id, c.name, t.table_number,
               r.reservation_date, r.reservation_time,
               r.number_of_guests, r.status,
               $billedSql AS billed,
               $paidSql AS paid
        FROM reservation r
        JOIN customer c ON c.customer_id = r.customer_id
        JOIN dining_table t ON t.table_id = r.table_id
        WHERE r.reservation_date BETWEEN ? AND ?";
$params = [$from, $to];
if ($status) {
    $sql .= ' AND r.status = ?';
    $params[] = $status;
}
if ($pay === 'unpaid') {
    $sql .= " AND $billedSql > 0.009 AND $paidSql < 0.009";
} elseif ($pay === 'partial') {
    $sql .= " AND $paidSql > 0.009 AND $paidSql + 0.009 < $billedSql";
} elseif ($pay === 'paid') {
    $sql .= " AND $paidSql + 0.009 >= $billedSql";
}
if ($qtext !== '') {
    if ($idOnly) {
        $sql .= ' AND CAST(r.reservation_id AS CHAR) LIKE ?';
        $params[] = $qtext;
    } else {
        $like = '%' . $qtext . '%';
        $sql .= ' AND (
            c.name LIKE ?
            OR c.email LIKE ?
            OR c.contact_number LIKE ?
            OR t.table_number LIKE ?
            OR CAST(r.reservation_id AS CHAR) LIKE ?
        )';
        array_push($params, $like, $like, $like, $like, $like);
    }
}
$sql .= ' ORDER BY r.reservation_date, r.reservation_time';
$why = 'List reservations in the date range with customer, table, status, billed, and paid.';
$mark = sql_mark();
$rows = q($sql, $params, $why)->fetchAll();
$sqlReservations = sql_since($mark);

$pageTitle = 'Reservations';
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Reservations</h1>
        <p class="lede sql-head">Bookings with customer and table (not raw IDs). <?= sql_icon('Reservations', $sqlReservations) ?></p>
    </div>
    <a class="btn" href="reservation_form.php">New reservation</a>
</div>

<form method="get" class="card actions" style="align-items:end">
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <label>Status
        <select name="status">
            <option value="">All</option>
            <?php foreach (['pending','confirmed','completed','cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Payment
        <select name="pay">
            <option value="">All</option>
            <?php foreach (['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid'] as $value => $label): ?>
                <option value="<?= $value ?>" <?= $pay === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Search
        <input type="search" name="q" value="<?= h($qraw) ?>" placeholder="Name, phone, table, #id">
    </label>
    <button type="submit" class="secondary">Filter</button>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr><th>ID</th><th>Customer</th><th>Table</th><th>Date</th><th>Time</th><th>Guests</th><th>Status</th><th>Payment</th></tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="8" class="empty">No reservations match this date range<?= $qtext !== '' ? ' and search' : '' ?>. Try another filter or 2026-12-05.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><a href="reservation_view.php?id=<?= (int) $row['reservation_id'] ?>">#<?= (int) $row['reservation_id'] ?></a></td>
                <td><?= h($row['name']) ?></td>
                <td><?= h($row['table_number']) ?></td>
                <td><?= h($row['reservation_date']) ?></td>
                <td><?= h(substr((string) $row['reservation_time'], 0, 5)) ?></td>
                <td><?= (int) $row['number_of_guests'] ?></td>
                <td><?= status_badge($row['status']) ?></td>
                <td>
                    <?php
                    $billed = (float) $row['billed'];
                    $paidAmt = (float) $row['paid'];
                    echo payment_badge(payment_state($billed, $paidAmt));
                    ?>
                    <div class="muted"><?= money($paidAmt) ?> / <?= money($billed) ?></div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
