<?php
require_once __DIR__ . '/includes/helpers.php';

$date = request_str('date', date('Y-m-d'));
$slot = request_str('slot', '18:00:00');
if (strlen($slot) === 5) {
    $slot .= ':00';
}
$seating = seating_for_time($slot);

$sqlFor = [];

$mark = sql_mark();
$bookings = (int) q(
    "SELECT COUNT(*) FROM reservation
     WHERE reservation_date = ? AND status <> 'cancelled'",
    [$date],
    'Count non-cancelled bookings on the selected date.'
)->fetchColumn();
$sqlFor['bookings'] = sql_since($mark);

$mark = sql_mark();
$guests = (int) q(
    "SELECT COALESCE(SUM(number_of_guests), 0) FROM reservation
     WHERE reservation_date = ? AND status <> 'cancelled'",
    [$date],
    'Sum guest counts for non-cancelled bookings on the selected date.'
)->fetchColumn();
$sqlFor['guests'] = sql_since($mark);

$mark = sql_mark();
$pending = (int) q(
    "SELECT COUNT(*) FROM reservation WHERE status = 'pending'",
    [],
    'Count reservations that are still pending confirmation.'
)->fetchColumn();
$sqlFor['pending'] = sql_since($mark);

$mark = sql_mark();
$unpaid = (int) q(
    "SELECT COUNT(*) FROM reservation r
     WHERE r.status <> 'cancelled'
       AND (
         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) -
         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id)
       ) > 0",
    [],
    'Count unpaid reservations that still have a balance.'
)->fetchColumn();
$sqlFor['unpaid'] = sql_since($mark);

$mark = sql_mark();
$collected = (float) q(
    "SELECT COALESCE(SUM(amount), 0) FROM payment WHERE DATE(payment_date) = ?",
    [$date],
    'Sum payments collected on this date.'
)->fetchColumn();
$sqlFor['collected'] = sql_since($mark);

$mark = sql_mark();
$expected = (float) q(
    "SELECT COALESCE(SUM(p.total_amount), 0)
     FROM purchase p
     JOIN reservation r ON r.reservation_id = p.reservation_id
     WHERE r.reservation_date = ? AND r.status <> 'cancelled'",
    [$date],
    'Sum package charges for non-cancelled bookings on this date.'
)->fetchColumn();
$sqlFor['expected'] = sql_since($mark);

$mark = sql_mark();
$free = $seating ? available_tables($date, $slot, 1) : [];
$sqlAvail = sql_since($mark);
$totalTables = (int) q("SELECT COUNT(*) FROM dining_table", [], 'Count how many dining tables exist.')->fetchColumn();
$sqlFor['free'] = sql_since($mark);

$weekStart = date('Y-m-d', strtotime($date . ' -6 days'));
$mark = sql_mark();
$top = q(
    "SELECT bp.package_name, SUM(p.quantity) AS heads
     FROM purchase p
     JOIN buffet_package bp ON bp.package_id = p.package_id
     JOIN reservation r ON r.reservation_id = p.reservation_id
     WHERE r.status <> 'cancelled'
       AND r.reservation_date BETWEEN ? AND ?
     GROUP BY bp.package_id, bp.package_name
     ORDER BY heads DESC
     LIMIT 1",
    [$weekStart, $date],
    'Find the buffet package with the most heads sold in the last 7 days.'
)->fetch();
$sqlFor['top'] = sql_since($mark);

$mark = sql_mark();
$trend = q(
    "SELECT reservation_date AS d, COUNT(*) AS bookings, SUM(number_of_guests) AS guests
     FROM reservation
     WHERE status <> 'cancelled'
       AND reservation_date BETWEEN ? AND ?
     GROUP BY reservation_date
     ORDER BY reservation_date",
    [$weekStart, $date],
    'List booking and guest counts for each day in the last 7 days.'
)->fetchAll();
$sqlFor['trend'] = sql_since($mark);

$mark = sql_mark();
$packs = q("SELECT bp.package_name, bp.description, bp.price_per_head, COUNT(r.reservation_id) AS orders,
           COALESCE(SUM(CASE WHEN r.reservation_id IS NOT NULL THEN p.total_amount END), 0) AS revenue
    FROM buffet_package bp
    LEFT JOIN purchase p ON p.package_id = bp.package_id
    LEFT JOIN reservation r ON r.reservation_id = p.reservation_id AND r.status <> 'cancelled'
    WHERE bp.is_active = 1
    GROUP BY bp.package_id, bp.package_name, bp.description, bp.price_per_head
    ORDER BY revenue DESC", [], 'Rank active packages by revenue.')->fetchAll();
$sqlFor['packs'] = sql_since($mark);

$mark = sql_mark();
$all = q("SELECT
    (SELECT COALESCE(SUM(amount),0) FROM payment) AS collected,
    (SELECT COALESCE(SUM(p.total_amount),0) FROM purchase p JOIN reservation r USING (reservation_id) WHERE r.status <> 'cancelled') -
    (SELECT COALESCE(SUM(y.amount),0) FROM payment y JOIN reservation r USING (reservation_id) WHERE r.status <> 'cancelled') AS pending,
    (SELECT COALESCE(SUM(number_of_guests),0) FROM reservation WHERE status <> 'cancelled') AS guests", [], 'Totals for the sales highlights.')->fetch();
$sqlFor['highlights'] = sql_since($mark);
$pageTitle = 'Dashboard';
$nav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="head"><h2>Browse by Category</h2><a href="reports.php">View reports →</a></div>
<?php chips($cats, 'dashboard'); ?>
<div class="sec"><h2 class="sql-head">Our <em>Signature</em> Packages <?= sql_icon('Signature packages', $sqlFor['packs']) ?></h2></div>
<p class="subt">Buffet packages ranked by sales.</p>
<div class="dishes">
<?php foreach ($packs as $i => $p): ?>
    <div class="dish"><span class="em"><?= ['🍤', '🍛', '🍰'][$i % 3] ?></span>
        <div class="price"><div><small>PRICE</small><?= '₱' . number_format((float) $p['price_per_head']) ?></div></div>
        <i><?= $i === 0 && $p['revenue'] > 0 ? 'Best seller' : 'Package' ?></i>
        <h3><?= h($p['package_name']) ?></h3><p><?= h($p['description']) ?></p>
        <div class="meta"><?= (int) $p['orders'] ?> orders · <?= money($p['revenue']) ?> billed</div>
        <a class="btn s" href="reservation_form.php">🛒 Reserve</a>
    </div>
<?php endforeach; ?>
</div>
<div class="leg"><div class="big">🍲</div><div><h2>Built on a <em>Relational</em> Core</h2><p class="muted">Six tables joined by keys, so every record stays consistent.</p><div class="pts"><div class="pt"><div class="ic">🔑</div><div><b>No Double Booking</b><span>A table cannot be booked twice for the same date and time.</span></div></div><div class="pt"><div class="ic">📊</div><div><b>Accurate Sales Reports</b><span>Aggregate functions, joins and subqueries answer business questions.</span></div></div><div class="pt"><div class="ic">🧾</div><div><b>Clean 3NF Records</b><span>Related tables are linked by keys.</span></div></div></div></div></div>
<div class="sec"><h2>Sales <em>Highlights</em></h2></div>
<p class="subt">Live from your reservations, purchases and payments.</p>
<div class="hl">
    <div class="q dk"><?= sql_icon('Total collected', $sqlFor['highlights']) ?><big><?= money($all['collected']) ?></big><span>total collected</span></div>
    <div class="q lt"><?= sql_icon('Pending balance', $sqlFor['highlights']) ?><big><?= money($all['pending']) ?></big><span>pending balance</span></div>
    <div class="q lt"><?= sql_icon('Guests across active reservations', $sqlFor['highlights']) ?><big><?= (int) $all['guests'] ?> guests</big><span>across active reservations</span></div>
    <div class="q dk"><?= sql_icon('Top-earning package', $sqlFor['packs']) ?><big><?= h($packs[0]['package_name'] ?? '—') ?></big><span>is the top-earning package</span></div>
</div>
<div class="sec"><h2>Daily <em>Dashboard</em></h2></div>
<div class="row">
    <div>
        <h1>Dashboard</h1>
        <p class="lede">Overview of bookings, guests, payments, and open tables for the date you pick.</p>
    </div>
    <form method="get" class="actions">
        <label>Date
            <input type="date" name="date" value="<?= h($date) ?>">
        </label>
        <label>Free-table slot
            <input type="time" name="slot" value="<?= h(substr($slot, 0, 5)) ?>">
        </label>
        <button type="submit">Refresh</button>
    </form>
</div>

<div class="cards">
    <div class="card"><?= sql_icon('Bookings', $sqlFor['bookings']) ?><div class="k">Bookings</div><div class="v"><?= $bookings ?></div></div>
    <div class="card"><?= sql_icon('Guests', $sqlFor['guests']) ?><div class="k">Guests</div><div class="v"><?= $guests ?></div></div>
    <div class="card"><?= sql_icon('Pending (all dates)', $sqlFor['pending']) ?><div class="k">Pending (all dates)</div><div class="v"><?= $pending ?></div></div>
    <div class="card"><?= sql_icon('Unpaid reservations', $sqlFor['unpaid']) ?><div class="k">Unpaid reservations</div><div class="v"><?= $unpaid ?></div></div>
    <div class="card"><?= sql_icon('Collected this date', $sqlFor['collected']) ?><div class="k">Collected this date</div><div class="v"><?= money($collected) ?></div></div>
    <div class="card"><?= sql_icon('Expected revenue', $sqlFor['expected']) ?><div class="k">Expected revenue</div><div class="v"><?= money($expected) ?></div></div>
    <div class="card"><?= sql_icon('Free tables', $sqlFor['free']) ?><div class="k"><?= $seating ? 'Free tables · ' . h($seating) : 'Not a seating time' ?></div><div class="v"><?= $seating ? count($free) . ' / ' . $totalTables : '—' ?></div></div>
    <div class="card"><?= sql_icon('Top package (7 days)', $sqlFor['top']) ?><div class="k">Top package (7 days)</div><div class="v"><?= h($top['package_name'] ?? '—') ?></div></div>
</div>

<section class="card">
    <?php
    $mark = sql_mark();
    $bookedByTable = seating_bookings($date, $slot);
    $tableMode = 'view';
    $freeIds = array_column($free, 'table_id');
    ob_start();
    require __DIR__ . '/includes/floor.php';
    $floorHtml = ob_get_clean();
    $sqlFor['floor'] = array_merge($sqlAvail, sql_since($mark));
    ?>
    <h2 class="sql-head">Floor at <?= h(substr($slot, 0, 5)) ?><?= $seating ? ' · ' . h($seating) : '' ?> <?= sql_icon('Floor plan', $sqlFor['floor']) ?></h2>
    <?php if (!$seating): ?>
        <p class="empty">Choose a time from 11:30 to 23:30. Lunch runs until 18:00 and dinner starts at 18:00.</p>
    <?php endif; ?>
    <?= $floorHtml ?>
</section>

<section class="card">
    <h2 class="sql-head">Last 7 days <?= sql_icon('Last 7 days', $sqlFor['trend']) ?></h2>
    <?php if (!$trend): ?>
        <p class="empty">No non-cancelled bookings in this window. Try date 2026-12-05.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Bookings</th><th>Guests</th></tr></thead>
                <tbody>
                <?php foreach ($trend as $row): ?>
                    <tr>
                        <td><?= h($row['d']) ?></td>
                        <td><?= h((string) $row['bookings']) ?></td>
                        <td><?= h((string) $row['guests']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
