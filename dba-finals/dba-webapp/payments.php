<?php
require_once __DIR__ . '/includes/helpers.php';

$methods = ['cash', 'card', 'gcash', 'bank_transfer'];
$method = request_str('method', '');
if (!in_array($method, $methods, true)) {
    $method = '';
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

$sql = 'SELECT p.reservation_id, c.name AS customer, p.amount, p.payment_method AS method, p.payment_date AS paid_on
        FROM payment p
        JOIN reservation r USING (reservation_id)
        JOIN customer c USING (customer_id)';
$where = [];
$params = [];
if ($method !== '') {
    $where[] = 'p.payment_method = ?';
    $params[] = $method;
}
if ($from !== '' && $to !== '') {
    $where[] = 'DATE(p.payment_date) BETWEEN ? AND ?';
    $params[] = $from;
    $params[] = $to;
} elseif ($from !== '') {
    $where[] = 'DATE(p.payment_date) >= ?';
    $params[] = $from;
} elseif ($to !== '') {
    $where[] = 'DATE(p.payment_date) <= ?';
    $params[] = $to;
}
if ($qtext !== '') {
    if ($idOnly) {
        $where[] = 'CAST(p.reservation_id AS CHAR) LIKE ?';
        $params[] = $qtext;
    } else {
        $like = '%' . $qtext . '%';
        $where[] = '(c.name LIKE ? OR CAST(p.reservation_id AS CHAR) LIKE ?)';
        $params[] = $like;
        $params[] = $like;
    }
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY p.payment_date DESC';

$filtered = $method !== '' || $from !== '' || $to !== '' || $qtext !== '';
$why = $filtered
    ? 'List payments filtered by method, paid-on date, and customer or reservation.'
    : 'List payments with the customer.';
$mark = sql_mark();
$rows = q($sql, $params, $why)->fetchAll();
$sqlPayments = sql_since($mark);
if ($filtered) {
    $showSqlOpen = true;
}

$pageTitle = 'Payments';
$nav = 'payments';
require __DIR__ . '/includes/header.php';
?>
<p class="lede sql-head">Open a reservation to add or remove payments. <?= sql_icon('Payments', $sqlPayments) ?></p>

<form method="get" class="card actions" style="align-items:end">
    <label>Method
        <select name="method">
            <option value="">All</option>
            <?php foreach ($methods as $option): ?>
                <option value="<?= h($option) ?>" <?= $method === $option ? 'selected' : '' ?>><?= h($option) ?></option>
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

<div class="table-wrap"><table>
<?php if (!$rows): ?><tr><td class="empty"><?= $filtered ? 'No payments match this filter.' : 'No payments yet.' ?></td></tr><?php else: ?>
<tr><?php foreach (array_keys($rows[0]) as $k): ?><th><?= h(str_replace('_', ' ', $k)) ?></th><?php endforeach; ?></tr>
<?php foreach ($rows as $r): ?><tr><?php foreach ($r as $k => $v): ?>
    <td><?php if ($k === 'reservation_id'): ?><a href="reservation_view.php?id=<?= (int) $v ?>">#<?= (int) $v ?></a><?php else: ?><?= $k === 'amount' ? money($v) : h((string) $v) ?><?php endif; ?></td>
<?php endforeach; ?></tr><?php endforeach; ?>
<?php endif; ?>
</table></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
