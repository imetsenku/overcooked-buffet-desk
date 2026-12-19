<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$mark = sql_mark();
$existing = $id ? reservation_totals($id) : null;
$sqlExisting = sql_since($mark);
if ($id && !$existing) {
    flash('Reservation not found.', 'err');
    redirect('reservations.php');
}

if ($existing && reservation_locked($existing)) {
    flash('Completed or cancelled reservations cannot be edited.', 'err');
    redirect('reservation_view.php?id=' . $id);
}

$mark = sql_mark();
$customers = q('SELECT customer_id, name, contact_number FROM customer ORDER BY name', [], 'List customers to pick who is booking.')->fetchAll();
$sqlCustomers = sql_since($mark);
$mark = sql_mark();
$allPackages = q('SELECT * FROM buffet_package WHERE is_active = 1 ORDER BY package_name', [], 'List active buffet packages for the first purchase.')->fetchAll();
$sqlPackages = sql_since($mark);

$date = request_str('reservation_date', $existing['reservation_date'] ?? date('Y-m-d'));
$timeRaw = request_str('reservation_time', isset($existing['reservation_time']) ? substr((string) $existing['reservation_time'], 0, 5) : '18:00');
$time = strlen($timeRaw) === 5 ? $timeRaw . ':00' : $timeRaw;
$guests = (int) request_str('number_of_guests', (string) ($existing['number_of_guests'] ?? '2'));
if ($guests < 1) {
    $guests = 1;
}
$seating = seating_for_time($time);
$packages = array_values(array_filter(
    $allPackages,
    fn(array $p): bool => $seating !== null && package_matches_seating((string) $p['package_name'], $seating)
));

$mark = sql_mark();
$tables = available_tables($date, $time, $guests, $id > 0 ? $id : null);
$sqlTables = sql_since($mark);

$savePreview = $id
    ? [sql_entry(
        'UPDATE reservation
                 SET customer_id = ?, table_id = ?, reservation_date = ?, reservation_time = ?,
                     number_of_guests = ?, notes = ?
                 WHERE reservation_id = ?',
        ['?', '?', '?', '?', '?', '?', $id],
        'Save the booking customer, table, date, time, guests, and notes.'
    )]
    : [
        sql_entry(
            'INSERT INTO customer (name, contact_number, email) VALUES (?, ?, ?)',
            ['?', '?', '?'],
            'Create a new customer while making this booking. Runs only when Register new customer is selected.'
        ),
        sql_entry(
            'INSERT INTO reservation
                (customer_id, table_id, reservation_date, reservation_time, number_of_guests, status, notes)
             VALUES (?, ?, ?, ?, ?, \'pending\', ?)',
            ['?', '?', '?', '?', '?', '?'],
            'Create a pending reservation for this customer and table seating.'
        ),
        sql_entry(
            'INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)',
            ['?', '?', '?', '?'],
            'Add the first package line and store quantity times price as the total.'
        ),
    ];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'save') {
    $customerMode = post('customer_mode', 'existing');
    $customerId = (int) post('customer_id', '0');
    $tableId = (int) post('table_id', '0');
    $notes = post('notes', '');
    $packageId = (int) post('package_id', '0');
    $qty = (int) post('quantity', (string) $guests);
    $writeMark = sql_mark();

    try {
        if (($customerMode !== 'new' && $customerId < 1) || $tableId < 1) {
            throw new RuntimeException('Choose a customer and an available table.');
        }

        $table = q('SELECT * FROM dining_table WHERE table_id = ?', [$tableId], 'Load the chosen table so guest count can be checked against capacity.')->fetch();
        if (!$table) {
            throw new RuntimeException('Table not found.');
        }
        if ($guests > (int) $table['capacity']) {
            throw new RuntimeException('Guest count exceeds table capacity (' . $table['capacity'] . ').');
        }
        $seating = assert_table_free_for_seating($tableId, $date, $time, $id > 0 ? $id : null);
        if ($id) {
            assert_reservation_packages_match($id, $seating);
        }

        db()->beginTransaction();
        if ($customerMode === 'new') {
            $name = post('new_name');
            $contact = post('new_contact');
            if (!$name || !$contact) {
                throw new RuntimeException('New customer needs a name and contact number.');
            }
            q('INSERT INTO customer (name, contact_number, email) VALUES (?, ?, ?)', [$name, $contact, post('new_email')], 'Create a new customer while making this booking.');
            $customerId = (int) db()->lastInsertId();
        }
        if ($id) {
            q(
                'UPDATE reservation
                 SET customer_id = ?, table_id = ?, reservation_date = ?, reservation_time = ?,
                     number_of_guests = ?, notes = ?
                 WHERE reservation_id = ?',
                [$customerId, $tableId, $date, $time, $guests, $notes, $id],
                'Save the booking customer, table, date, time, guests, and notes.'
            );
            db()->commit();
            flash('Reservation updated.');
            stash_write_sql('Reservation updated', sql_since($writeMark));
            redirect('reservation_view.php?id=' . $id);
        }

        if ($packageId < 1 || $qty < 1) {
            throw new RuntimeException('Add a buffet package and quantity for a new booking.');
        }
        $pkg = assert_package_matches_seating($packageId, $seating);

        q(
            'INSERT INTO reservation
                (customer_id, table_id, reservation_date, reservation_time, number_of_guests, status, notes)
             VALUES (?, ?, ?, ?, ?, \'pending\', ?)',
            [$customerId, $tableId, $date, $time, $guests, $notes],
            'Create a pending reservation for this customer and table seating.'
        );
        $newId = (int) db()->lastInsertId();
        q(
            'INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)',
            [$newId, $packageId, $qty, $qty * (float) $pkg['price_per_head']],
            'Add the first package line and store quantity times price as the total.'
        );
        db()->commit();
        flash('Reservation created as pending.');
        stash_write_sql('Reservation created', sql_since($writeMark));
        redirect('reservation_view.php?id=' . $newId);
    } catch (PDOException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash(constraint_message($e), 'err');
        stash_write_sql('Reservation save failed', sql_since($writeMark));
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash($e->getMessage(), 'err');
        stash_write_sql('Reservation save failed', sql_since($writeMark));
    }
}

$pageTitle = $id ? 'Edit reservation' : 'New reservation';
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit reservation' : 'New reservation' ?></h1>
<p class="lede sql-head"><a href="reservations.php">Back to list</a>. Set date, time, and guests then refresh tables.<?php if ($id): ?> <?= sql_icon('Reservation record', $sqlExisting) ?><?php endif; ?></p>

<form method="post" class="stack">
    <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <div class="card actions" style="align-items:end">
        <label>Date <input type="date" name="reservation_date" value="<?= h($date) ?>" required></label>
        <label>Time <input type="time" name="reservation_time" value="<?= h(substr($time, 0, 5)) ?>" required></label>
        <p class="lede">11:30–17:59 is lunch. 18:00–23:30 is dinner. The package must match that seating.</p>
        <label>Guests <input type="number" min="1" name="number_of_guests" value="<?= $guests ?>" required></label>
        <button type="submit" class="secondary" name="action" value="find" formnovalidate>Find tables</button>
    </div>


    <fieldset>
        <legend class="sql-head">Customer <?= sql_icon('Customer list', $sqlCustomers) ?></legend>
        <?php if (!$id): ?>
        <label>Mode
            <select name="customer_mode" id="customer_mode">
                <option value="existing">Existing customer</option>
                <option value="new" <?= post('customer_mode') === 'new' ? 'selected' : '' ?>>Register new customer</option>
            </select>
        </label>
        <?php else: ?>
            <input type="hidden" name="customer_mode" value="existing">
        <?php endif; ?>
        <div id="existing-customer-fields">
            <label>Existing customer
                <select name="customer_id">
                    <option value="">Select…</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['customer_id'] ?>" <?= (int) post('customer_id', (string) ($existing['customer_id'] ?? 0)) === (int) $c['customer_id'] ? 'selected' : '' ?>>
                            <?= h($c['name']) ?> (<?= h($c['contact_number']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php if (!$id): ?>
        <div id="new-customer-fields" hidden>
            <div class="grid-3">
                <label>New name <input name="new_name" value="<?= h(post('new_name')) ?>"></label>
                <label>New contact <input name="new_contact" value="<?= h(post('new_contact')) ?>"></label>
                <label>New email <input type="email" name="new_email" value="<?= h(post('new_email')) ?>"></label>
            </div>
        </div>
        <?php endif; ?>
    </fieldset>
    <?php if (!$id): ?>
    <script>
    (function () {
        var mode = document.getElementById('customer_mode');
        var existing = document.getElementById('existing-customer-fields');
        var neu = document.getElementById('new-customer-fields');
        if (!mode || !existing || !neu) return;
        function setDisabled(root, disabled) {
            var fields = root.querySelectorAll('input, select, textarea');
            for (var i = 0; i < fields.length; i++) {
                fields[i].disabled = disabled;
            }
        }
        function sync() {
            var isNew = mode.value === 'new';
            existing.hidden = isNew;
            neu.hidden = !isNew;
            setDisabled(existing, isNew);
            setDisabled(neu, !isNew);
        }
        mode.addEventListener('change', sync);
        sync();
    })();
    </script>
    <?php endif; ?>

    <fieldset>
        <?php
        $sqlFloor = $sqlTables;
        $floorHtml = '';
        $picked = (int) post('table_id', (string) ($existing['table_id'] ?? 0));
        if ($seating && $tables) {
            $mark = sql_mark();
            $tableMode = 'pick';
            $freeIds = array_column($tables, 'table_id');
            $bookedByTable = seating_bookings($date, $time, $id > 0 ? $id : null);
            ob_start();
            require __DIR__ . '/includes/floor.php';
            $floorHtml = ob_get_clean();
            $sqlFloor = array_merge($sqlTables, sql_since($mark));
        }
        ?>
        <legend class="sql-head">Table for <?= h($date) ?> at <?= h(substr($time, 0, 5)) ?><?= $seating ? ' · ' . h($seating) : '' ?> · <?= $guests ?> guest(s) <?= sql_icon('Available tables', $sqlFloor) ?></legend>
        <?php if (!$seating): ?>
            <p class="empty">Choose a time from 11:30 to 23:30. Lunch runs until 18:00 and dinner starts at 18:00.</p>
        <?php elseif (!$tables): ?>
            <p class="empty">No table is free for this <?= h($seating) ?> seating and party size.</p>
        <?php else: ?>
            <?= $floorHtml ?>
        <?php endif; ?>
        <label>Notes
            <textarea name="notes"><?= h(post('notes', $existing['notes'] ?? '')) ?></textarea>
        </label>
    </fieldset>

    <?php if (!$id): ?>
    <fieldset>
        <legend class="sql-head">First package<?= $seating ? ' · ' . h($seating === 'lunch' ? 'Lunch Buffet' : 'Dinner Buffet') : '' ?> <?= sql_icon('Package list', $sqlPackages) ?></legend>
        <div class="grid-2">
            <label>Package
                <select name="package_id" required>
                    <?php foreach ($packages as $p): ?>
                        <option value="<?= (int) $p['package_id'] ?>" <?= (int) post('package_id', '0') === (int) $p['package_id'] ? 'selected' : '' ?>>
                            <?= h($p['package_name']) ?> · <?= money($p['price_per_head']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quantity (heads)
                <input type="number" min="1" name="quantity" value="<?= h(post('quantity', (string) $guests)) ?>">
            </label>
        </div>
    </fieldset>
    <?php endif; ?>

    <div class="sql-head">
        <button type="submit" name="action" value="save" <?= !$tables ? 'disabled' : '' ?>><?= $id ? 'Save changes' : 'Create pending reservation' ?></button>
        <?= sql_icon($id ? 'Update reservation' : 'Create reservation', $savePreview) ?>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
