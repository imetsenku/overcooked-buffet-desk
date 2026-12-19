<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$mark = sql_mark();
$row = $id ? q('SELECT * FROM customer WHERE customer_id = ?', [$id], 'Load this customer for editing.')->fetch() : null;
$sqlCustomer = sql_since($mark);
if ($id && !$row) {
    flash('Customer not found.', 'err');
    redirect('customers.php');
}

$saveSql = $id
    ? 'UPDATE customer SET name = ?, contact_number = ?, email = ? WHERE customer_id = ?'
    : 'INSERT INTO customer (name, contact_number, email) VALUES (?, ?, ?)';
$saveWhy = $id ? 'Save changes to this customer.' : 'Add a new customer.';
$savePreview = [sql_entry($saveSql, $id ? ['?', '?', '?', $id] : ['?', '?', '?'], $saveWhy)];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = post('name');
    $contact = post('contact_number');
    $email = post('email');
    if (!$name || !$contact) {
        flash('Name and contact number are required.', 'err');
    } else {
        $writeMark = sql_mark();
        try {
            if ($id) {
                q($saveSql, [$name, $contact, $email, $id], $saveWhy);
                flash('Customer updated.');
                stash_write_sql('Customer updated', sql_since($writeMark));
            } else {
                q($saveSql, [$name, $contact, $email], $saveWhy);
                $id = (int) db()->lastInsertId();
                flash('Customer created.');
                stash_write_sql('Customer created', sql_since($writeMark));
            }
            redirect('customer_form.php?id=' . $id);
        } catch (PDOException $e) {
            flash(constraint_message($e), 'err');
            stash_write_sql('Customer save failed', sql_since($writeMark));
        }
    }
    $row = [
        'name' => $name,
        'contact_number' => $contact,
        'email' => $email,
    ];
}

$history = [];
$mark = sql_mark();
if ($id) {
    $history = q(
        'SELECT r.reservation_id, r.reservation_date, r.reservation_time, r.status,
                t.table_number, r.number_of_guests
         FROM reservation r
         JOIN dining_table t ON t.table_id = r.table_id
         WHERE r.customer_id = ?
         ORDER BY r.reservation_date DESC, r.reservation_time DESC',
        [$id],
        'List this customer\'s reservations with table and status.'
    )->fetchAll();
}
$sqlHistory = sql_since($mark);

$pageTitle = $id ? 'Edit customer' : 'New customer';
$nav = 'customers';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit customer' : 'New customer' ?></h1>
<p class="lede sql-head"><a href="customers.php">Back to list</a><?php if ($id): ?> <?= sql_icon('Customer record', $sqlCustomer) ?><?php endif; ?></p>

<form method="post" class="stack card">
    <label>Name
        <input name="name" required value="<?= h($row['name'] ?? '') ?>">
    </label>
    <div class="grid-2">
        <label>Contact number
            <input name="contact_number" required value="<?= h($row['contact_number'] ?? '') ?>">
        </label>
        <label>Email
            <input type="email" name="email" value="<?= h($row['email'] ?? '') ?>">
        </label>
    </div>
    <div class="sql-head">
        <button type="submit">Save</button>
        <?= sql_icon($id ? 'Update customer' : 'Create customer', $savePreview) ?>
    </div>
</form>

<?php if ($id): ?>
<h2 class="sql-head">Reservation history <?= sql_icon('Reservation history', $sqlHistory) ?></h2>
<div class="table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Date</th><th>Time</th><th>Table</th><th>Guests</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (!$history): ?>
            <tr><td colspan="6" class="empty">No reservations yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($history as $r): ?>
            <tr>
                <td><a href="reservation_view.php?id=<?= (int) $r['reservation_id'] ?>">#<?= (int) $r['reservation_id'] ?></a></td>
                <td><?= h($r['reservation_date']) ?></td>
                <td><?= h(substr((string) $r['reservation_time'], 0, 5)) ?></td>
                <td><?= h($r['table_number']) ?></td>
                <td><?= (int) $r['number_of_guests'] ?></td>
                <td><?= status_badge($r['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
