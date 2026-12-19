<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$mark = sql_mark();
$row = $id ? reservation_totals($id) : [];
$sqlReservation = sql_since($mark);
if (!$row) {
    flash('Reservation not found.', 'err');
    redirect('reservations.php');
}

$locked = reservation_locked($row);
$nextStatuses = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['completed', 'cancelled'],
    'completed' => [],
    'cancelled' => ['pending'], // undo a mistaken cancel
][$row['status']] ?? [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action', '');
    $writeMark = sql_mark();
    $writeTitle = 'Reservation updated';
    try {
        if ($action === 'status') {
            $next = post('status');
            if (!in_array($next, $nextStatuses, true)) {
                throw new RuntimeException('That status change is not allowed.');
            }
            q('UPDATE reservation SET status = ? WHERE reservation_id = ?', [$next, $id], 'Change this reservation status (pending, confirmed, completed, or cancelled).');
            flash('Status updated to ' . $next . '.');
            $writeTitle = 'Reservation status updated';
        } elseif ($action === 'delete_reservation') {
            q('DELETE FROM reservation WHERE reservation_id = ?', [$id], 'Delete this reservation; purchases and payments are removed with it.');
            flash('Reservation deleted (purchases and payments cascaded).');
            stash_write_sql('Reservation deleted', sql_since($writeMark));
            redirect('reservations.php');
        } elseif ($action === 'add_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            $packageId = (int) post('package_id', '0');
            $qty = (int) post('quantity', '0');
            if ($qty < 1) {
                throw new RuntimeException('Quantity must be at least 1.');
            }
            $pkg = assert_package_matches_seating($packageId, seating_for_time((string) $row['reservation_time']) ?? '');
            q(
                'INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)',
                [$id, $packageId, $qty, $qty * (float) $pkg['price_per_head']],
                'Add a package line to this reservation.'
            );
            flash('Purchase added.');
            $writeTitle = 'Purchase added';
        } elseif ($action === 'update_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            $pid = (int) post('purchase_id', '0');
            $packageId = (int) post('package_id', '0');
            $qty = (int) post('quantity', '0');
            if ($qty < 1) {
                throw new RuntimeException('Quantity must be at least 1.');
            }
            $pkg = assert_package_matches_seating($packageId, seating_for_time((string) $row['reservation_time']) ?? '', false);
            $old = (float) q('SELECT total_amount FROM purchase WHERE purchase_id = ? AND reservation_id = ?', [$pid, $id], 'Get the old line total.')->fetchColumn();
            if ((float) $row['billed'] - $old + $qty * (float) $pkg['price_per_head'] + 0.009 < (float) $row['paid']) {
                throw new RuntimeException('The new total would be less than what was already paid. Remove the payment first.');
            }
            q(
                'UPDATE purchase SET package_id = ?, quantity = ?, total_amount = ? WHERE purchase_id = ? AND reservation_id = ?',
                [$packageId, $qty, $qty * (float) $pkg['price_per_head'], $pid, $id],
                'Update this purchase line and recalculate its total.'
            );
            flash('Purchase updated.');
            $writeTitle = 'Purchase updated';
        } elseif ($action === 'delete_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            $old = (float) q('SELECT total_amount FROM purchase WHERE purchase_id = ? AND reservation_id = ?', [(int) post('purchase_id', '0'), $id], 'Get the line total.')->fetchColumn();
            if ((float) $row['billed'] - $old + 0.009 < (float) $row['paid']) {
                throw new RuntimeException('Removing this would make the total less than what was paid. Remove the payment first.');
            }
            q('DELETE FROM purchase WHERE purchase_id = ? AND reservation_id = ?', [(int) post('purchase_id', '0'), $id], 'Remove this package line from the reservation.');
            flash('Purchase removed.');
            $writeTitle = 'Purchase removed';
        } elseif ($action === 'add_payment') {
            if (($row['status'] ?? '') === 'cancelled') {
                throw new RuntimeException('Cannot take payment on a cancelled reservation.');
            }
            $amount = (float) post('amount', '0');
            $method = post('payment_method');
            $methods = ['cash', 'card', 'gcash', 'bank_transfer'];
            if ($amount <= 0 || !in_array($method, $methods, true)) {
                throw new RuntimeException('Enter a positive amount and a payment method.');
            }
            $remaining = (float) $row['balance'];
            if ($amount > $remaining + 0.009) {
                throw new RuntimeException('Amount exceeds remaining balance of ' . money($remaining) . '.');
            }
            q(
                'INSERT INTO payment (reservation_id, amount, payment_method) VALUES (?, ?, ?)',
                [$id, $amount, $method],
                'Record a payment against this reservation.'
            );
            flash('Payment recorded.');
            $writeTitle = 'Payment recorded';
        } elseif ($action === 'delete_payment') {
            if ($locked) {
                throw new RuntimeException('Cannot remove payments on a completed or cancelled reservation.');
            }
            q('DELETE FROM payment WHERE payment_id = ? AND reservation_id = ?', [(int) post('payment_id', '0'), $id], 'Remove this payment record.');
            flash('Payment removed.');
            $writeTitle = 'Payment removed';
        }
        stash_write_sql($writeTitle, sql_since($writeMark));
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
        stash_write_sql('Reservation change failed', sql_since($writeMark));
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
        stash_write_sql('Reservation change failed', sql_since($writeMark));
    }
    redirect('reservation_view.php?id=' . $id);
}

$mark = sql_mark();
$purchases = q(
    'SELECT p.*, bp.package_name, bp.price_per_head
     FROM purchase p
     JOIN buffet_package bp ON bp.package_id = p.package_id
     WHERE p.reservation_id = ?
     ORDER BY p.purchase_id',
    [$id],
    'List package lines on this reservation with names and totals.'
)->fetchAll();
$sqlPurchases = sql_since($mark);

$mark = sql_mark();
$payments = q(
    'SELECT * FROM payment WHERE reservation_id = ? ORDER BY payment_date, payment_id',
    [$id],
    'List payments recorded for this reservation.'
)->fetchAll();
$sqlPayments = sql_since($mark);

$allPackages = q('SELECT package_id, package_name, price_per_head, is_active FROM buffet_package ORDER BY package_name', [], 'List packages so a new purchase line can be added.')->fetchAll();
$seating = seating_for_time((string) $row['reservation_time']);
$seatingPackages = array_values(array_filter(
    $allPackages,
    fn(array $p): bool => $seating !== null && package_matches_seating((string) $p['package_name'], $seating)
));
$activePackages = array_values(array_filter(
    $seatingPackages,
    fn(array $p): bool => (int) $p['is_active'] === 1
));
$editPurchaseId = (int) request_str('edit_purchase', '0');

$pageTitle = 'Reservation #' . $id;
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Reservation #<?= $id ?></h1>
        <p class="lede">
            <?= h($row['customer_name']) ?> · table <?= h($row['table_number']) ?>
            · <?= h($row['reservation_date']) ?> <?= h(substr((string) $row['reservation_time'], 0, 5)) ?>
            · <?= (int) $row['number_of_guests'] ?> guests
        </p>
    </div>
    <div class="actions">
        <?php if (!$locked): ?><a class="btn ghost" href="reservation_form.php?id=<?= $id ?>">Edit slot</a><?php endif; ?>
        <a class="btn secondary" href="reservations.php">Back</a>
    </div>
</div>

<div class="cards">
    <div class="card"><?= sql_icon('Reservation totals', $sqlReservation) ?><div class="k">Status</div><div class="v"><?= status_badge($row['status']) ?></div></div>
    <div class="card"><?= sql_icon('Billed', $sqlReservation) ?><div class="k">Billed</div><div class="v"><?= money($row['billed']) ?></div></div>
    <div class="card"><?= sql_icon('Paid', $sqlReservation) ?><div class="k">Paid</div><div class="v"><?= money($row['paid']) ?></div></div>
    <div class="card"><?= sql_icon('Balance', $sqlReservation) ?><div class="k">Balance</div><div class="v"><?= money($row['balance']) ?></div></div>
</div>

<section class="card stack">
    <h2>Status</h2>
    <div class="actions">
        <?php
        $statusButtons = [
            'pending' => ['label' => 'Set pending', 'class' => 'btn ghost'],
            'confirmed' => ['label' => 'Confirm', 'class' => ''],
            'completed' => ['label' => 'Complete', 'class' => 'secondary'],
            'cancelled' => ['label' => 'Cancel', 'class' => 'danger'],
        ];
        foreach ($statusButtons as $value => $btn):
            if (!in_array($value, $nextStatuses, true)) {
                continue;
            }
        ?>
            <form method="post">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="status" value="<?= h($value) ?>">
                <button type="submit"<?= $btn['class'] !== '' ? ' class="' . h($btn['class']) . '"' : '' ?>><?= h($btn['label']) ?></button>
                <?= sql_icon($btn['label'], [sql_entry('UPDATE reservation SET status = ? WHERE reservation_id = ?', [$value, $id], 'Change this reservation status (pending, confirmed, completed, or cancelled).')]) ?>
            </form>
        <?php endforeach; ?>
        <form method="post" onsubmit="return confirm('Delete this reservation and its purchases/payments? Prefer Cancel.')">
            <input type="hidden" name="action" value="delete_reservation">
            <button class="btn ghost danger" type="submit">Delete</button>
            <?= sql_icon('Delete reservation', [sql_entry('DELETE FROM reservation WHERE reservation_id = ?', [$id], 'Delete this reservation; purchases and payments are removed with it.')]) ?>
        </form>
    </div>
    <?php if ($row['status'] === 'cancelled'): ?>
        <p class="muted">Cancelled bookings stay in reports. Use Set pending if this was a mistake. Delete only removes the row (CASCADE).</p>
    <?php endif; ?>
    <?php if (!empty($row['notes'])): ?><p>Notes: <?= h($row['notes']) ?></p><?php endif; ?>
    <p class="muted"><?= h($row['contact_number']) ?> · <?= h($row['email']) ?></p>
</section>

<div class="split" style="margin-top:1rem">
    <section class="card">
        <h2 class="sql-head">Purchases <?= sql_icon('Purchases', $sqlPurchases) ?></h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Package</th><th>Qty</th><th>Total</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($purchases as $p): ?>
                    <?php $isEditing = !$locked && $editPurchaseId === (int) $p['purchase_id']; ?>
                    <tr>
                        <td>
                            <?php if ($isEditing): ?>
                            <form method="post" class="actions">
                                <input type="hidden" name="action" value="update_purchase">
                                <input type="hidden" name="purchase_id" value="<?= (int) $p['purchase_id'] ?>">
                                <select name="package_id">
                                    <?php foreach ($seatingPackages as $pkg): ?>
                                        <option value="<?= (int) $pkg['package_id'] ?>" <?= (int) $pkg['package_id'] === (int) $p['package_id'] ? 'selected' : '' ?>>
                                            <?= h($pkg['package_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" min="1" name="quantity" value="<?= (int) $p['quantity'] ?>" style="width:5rem">
                                <button class="btn small" type="submit">Save</button>
                                <?= sql_icon('Update purchase', [sql_entry('UPDATE purchase SET package_id = ?, quantity = ?, total_amount = ? WHERE purchase_id = ? AND reservation_id = ?', ['?', '?', '?', (int) $p['purchase_id'], $id], 'Update this purchase line and recalculate its total.')]) ?>
                                <a class="btn small ghost" href="reservation_view.php?id=<?= $id ?>">Cancel</a>
                            </form>
                            <?php else: ?>
                                <?= h($p['package_name']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $p['quantity'] ?></td>
                        <td><?= money($p['total_amount']) ?></td>
                        <td>
                            <?php if (!$locked): ?>
                            <div class="actions">
                                <?php if (!$isEditing): ?>
                                    <a class="btn small ghost" href="reservation_view.php?id=<?= $id ?>&amp;edit_purchase=<?= (int) $p['purchase_id'] ?>">Edit</a>
                                <?php endif; ?>
                                <form method="post" onsubmit="return confirm('Remove this package line?')">
                                    <input type="hidden" name="action" value="delete_purchase">
                                    <input type="hidden" name="purchase_id" value="<?= (int) $p['purchase_id'] ?>">
                                    <button class="btn small danger" type="submit">Remove</button>
                                    <?= sql_icon('Remove purchase', [sql_entry('DELETE FROM purchase WHERE purchase_id = ? AND reservation_id = ?', [(int) $p['purchase_id'], $id], 'Remove this package line from the reservation.')]) ?>
                                </form>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$purchases): ?>
                    <tr><td colspan="4" class="empty">No packages yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$locked): ?>
        <form method="post" class="actions" style="margin-top:0.8rem">
            <input type="hidden" name="action" value="add_purchase">
            <select name="package_id">
                <?php foreach ($activePackages as $pkg): ?>
                    <option value="<?= (int) $pkg['package_id'] ?>"><?= h($pkg['package_name']) ?> · <?= money($pkg['price_per_head']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" min="1" name="quantity" value="<?= (int) $row['number_of_guests'] ?>" style="width:5rem">
            <button type="submit"><?= $purchases ? 'Add another package' : 'Add package' ?></button>
            <?= sql_icon('Add purchase', [sql_entry('INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)', [$id, '?', '?', '?'], 'Add a package line to this reservation.')]) ?>
        </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 class="sql-head">Payments <?= sql_icon('Payments', $sqlPayments) ?></h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>When</th><th>Method</th><th>Amount</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td><?= h($pay['payment_date']) ?></td>
                        <td><?= h($pay['payment_method']) ?></td>
                        <td><?= money($pay['amount']) ?></td>
                        <td>
                            <?php if (!$locked): ?>
                            <form method="post" onsubmit="return confirm('Remove this payment?')">
                                <input type="hidden" name="action" value="delete_payment">
                                <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                <button class="btn small danger" type="submit">Remove</button>
                                <?= sql_icon('Remove payment', [sql_entry('DELETE FROM payment WHERE payment_id = ? AND reservation_id = ?', [(int) $pay['payment_id'], $id], 'Remove this payment record.')]) ?>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payments): ?>
                    <tr><td colspan="4" class="empty">No payments yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($row['status'] !== 'cancelled' && (float) $row['balance'] > 0): ?>
        <form method="post" class="actions" style="margin-top:0.8rem">
            <input type="hidden" name="action" value="add_payment">
            <input type="number" step="0.01" min="0.01" name="amount" placeholder="Amount" value="<?= h((string) $row['balance']) ?>" style="width:8rem">
            <select name="payment_method">
                <option value="cash">cash</option>
                <option value="card">card</option>
                <option value="gcash">gcash</option>
                <option value="bank_transfer">bank_transfer</option>
            </select>
            <button type="submit">Record payment</button>
            <?= sql_icon('Record payment', [sql_entry('INSERT INTO payment (reservation_id, amount, payment_method) VALUES (?, ?, ?)', [$id, '?', '?'], 'Record a payment against this reservation.')]) ?>
        </form>
        <?php elseif ((float) $row['balance'] <= 0): ?>
            <p class="muted">Fully paid.</p>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
