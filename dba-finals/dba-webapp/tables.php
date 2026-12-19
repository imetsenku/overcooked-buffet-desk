<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('table_id', '0');
    $writeMark = sql_mark();
    try {
        q('DELETE FROM dining_table WHERE table_id = ?', [$id], 'Delete this table if it has no reservations.');
        flash('Table deleted.');
        stash_write_sql('Table deleted', sql_since($writeMark));
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
        stash_write_sql('Table delete failed', sql_since($writeMark));
    }
    redirect('tables.php');
}

$date = request_str('date', date('Y-m-d'));
$time = substr(request_str('time', '18:00'), 0, 5);
$seating = seating_for_time($time);
$mark = sql_mark();
$rows = q('SELECT * FROM dining_table ORDER BY capacity, table_number', [], 'List all dining tables for the floor plan.')->fetchAll();
$booked = seating_bookings($date, $time);
$sqlTables = sql_since($mark);
$zones = [];
foreach ($rows as $row) {
    $zones[(int) $row['capacity']][] = $row;
}

$pageTitle = 'Dining tables';
$nav = 'tables';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <form method="get" class="actions" style="align-items:flex-end">
        <label>Date <input type="date" name="date" value="<?= h($date) ?>"></label>
        <label>Time <input type="time" name="time" value="<?= h($time) ?>"></label>
        <button type="submit">Show</button>
    </form>
    <a class="btn" href="table_form.php">New table</a>
</div>
<p class="lede sql-head"><?php if ($seating): ?>Gold tables are free for <?= h($seating) ?>. Maroon tables stay reserved for that seating until the booking is completed or cancelled.<?php else: ?>Choose a time from 11:30 to 23:30. Lunch runs until 18:00 and dinner starts at 18:00.<?php endif; ?> Click a table to edit or delete it. <?= sql_icon('Dining tables floor plan', $sqlTables) ?></p>

<div class="room">
    <div class="buffet">🍛 🍤 Buffet station 🍲 🍰</div>
    <?php foreach ($zones as $cap => $tables): ?>
    <section class="zone">
        <h3><?= $cap ?>-seater area</h3>
        <div class="zone-grid">
        <?php foreach ($tables as $t):
            $booking = $booked[(int) $t['table_id']] ?? null;
            $taken = $booking !== null;
            $guest = $taken ? booking_guest_label($booking) : '';
            $side = (int) ceil($cap / 2);
        ?>
            <details class="tbl <?= $taken ? 'busy' : '' ?>" name="tbl">
                <summary aria-label="Table <?= h($t['table_number']) ?>, <?= $cap ?> seats, <?= $taken ? 'booked by ' . h($guest) : 'free' ?>">
                    <span class="chairs"><?= str_repeat('<i></i>', $side) ?></span>
                    <span class="top <?= $cap <= 4 ? 'round' : '' ?>" style="--w:<?= max(5, $side * 1.9) ?>rem"><?= h($t['table_number']) ?><small><?= $taken ? 'Booked ' . h($guest) : 'Free' ?></small></span>
                    <span class="chairs"><?= str_repeat('<i></i>', $cap - $side) ?></span>
                </summary>
                <div class="menu">
                    <?php if ($taken): ?>
                        <a class="guest" href="reservation_view.php?id=<?= (int) $booking['reservation_id'] ?>"><?= h($guest) ?></a>
                    <?php endif; ?>
                    <div class="menu-actions">
                    <a class="btn small" href="table_form.php?id=<?= (int) $t['table_id'] ?>">Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this table?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="table_id" value="<?= (int) $t['table_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                        <?= sql_icon('Delete table', [sql_entry('DELETE FROM dining_table WHERE table_id = ?', [(int) $t['table_id']], 'Delete this table if it has no reservations.')]) ?>
                    </form>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
    <div class="door">Entrance</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
