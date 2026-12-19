<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('customer_id', '0');
    $writeMark = sql_mark();
    try {
        q('DELETE FROM customer WHERE customer_id = ?', [$id], 'Delete this customer if they have no reservations.');
        flash('Customer deleted.');
        stash_write_sql('Customer deleted', sql_since($writeMark));
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
        stash_write_sql('Customer delete failed', sql_since($writeMark));
    }
    redirect('customers.php');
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

$sort = request_str('sort', 'newest');
if (!in_array($sort, ['newest', 'oldest'], true)) {
    $sort = 'newest';
}

$qraw = request_str('q', '');
$idOnly = $qraw !== '' && str_starts_with($qraw, '#');
$qtext = ltrim($qraw, '#');

$sql = 'SELECT * FROM customer';
$where = [];
$params = [];
if ($from !== '' && $to !== '') {
    $where[] = 'DATE(created_at) BETWEEN ? AND ?';
    $params[] = $from;
    $params[] = $to;
} elseif ($from !== '') {
    $where[] = 'DATE(created_at) >= ?';
    $params[] = $from;
} elseif ($to !== '') {
    $where[] = 'DATE(created_at) <= ?';
    $params[] = $to;
}
if ($qtext !== '') {
    if ($idOnly) {
        $where[] = 'CAST(customer_id AS CHAR) LIKE ?';
        $params[] = $qtext;
    } else {
        $like = '%' . $qtext . '%';
        $where[] = '(name LIKE ? OR email LIKE ? OR contact_number LIKE ?)';
        array_push($params, $like, $like, $like);
    }
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= $sort === 'oldest' ? ' ORDER BY created_at ASC' : ' ORDER BY created_at DESC';

$filtered = $from !== '' || $to !== '' || $qtext !== '' || $sort !== 'newest';
$why = $filtered
    ? 'List customers filtered by created date, name, email, phone, or #id, then sort by date added.'
    : 'List all customers, newest first.';
$mark = sql_mark();
$rows = q($sql, $params, $why)->fetchAll();
$sqlCustomers = sql_since($mark);
if ($filtered) {
    $showSqlOpen = true;
}

$pageTitle = 'Customers';
$nav = 'customers';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Customers</h1>
        <p class="lede sql-head">People who book tables. <?= sql_icon('Customers', $sqlCustomers) ?></p>
    </div>
    <a class="btn" href="customer_form.php">New customer</a>
</div>

<form method="get" class="card actions" style="align-items:end">
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <label>Sort
        <select name="sort">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
        </select>
    </label>
    <label>Search
        <input type="search" name="q" value="<?= h($qraw) ?>" placeholder="Name, email, phone, #id">
    </label>
    <button type="submit" class="secondary">Filter</button>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr><th>ID</th><th>Name</th><th>Contact</th><th>Email</th><th>Created</th><th></th></tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="6" class="empty"><?= $filtered ? 'No customers match this filter.' : 'No customers found.' ?></td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['customer_id'] ?></td>
                <td><?= h($row['name']) ?></td>
                <td><?= h($row['contact_number']) ?></td>
                <td><?= h($row['email']) ?></td>
                <td><?= h($row['created_at']) ?></td>
                <td class="actions">
                    <a class="btn small ghost" href="customer_form.php?id=<?= (int) $row['customer_id'] ?>">Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this customer?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="customer_id" value="<?= (int) $row['customer_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                        <?= sql_icon('Delete customer', [sql_entry('DELETE FROM customer WHERE customer_id = ?', [(int) $row['customer_id']], 'Delete this customer if they have no reservations.')]) ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
