<?php
require_once __DIR__ . '/includes/helpers.php';

$from = request_str('from', '2026-12-01');
$to = request_str('to', '2026-12-31');
$report = request_str('report', 'billing');
$unpaidOnly = request_str('unpaid') === '1';

$queries = [
    'billing' => [
        'title' => 'Reservation billing summary',
        'why' => 'Show each reservation with billed amount, paid amount, and remaining balance.',
        'sql' => "SELECT r.reservation_id, c.name, t.table_number, r.reservation_date, r.reservation_time, r.status,
                         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) AS billed,
                         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS paid,
                         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) -
                         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS balance
                  FROM reservation r
                  JOIN customer c ON c.customer_id = r.customer_id
                  JOIN dining_table t ON t.table_id = r.table_id
                  WHERE r.reservation_date BETWEEN ? AND ?
                  ORDER BY r.reservation_date, r.reservation_time",
        'params' => [$from, $to],
    ],
    'occupancy' => [
        'title' => 'Daily occupancy',
        'why' => 'Count bookings and guests per day in the date range, skipping cancelled ones.',
        'sql' => "SELECT reservation_date, COUNT(*) AS bookings, SUM(number_of_guests) AS guests
                  FROM reservation
                  WHERE status <> 'cancelled' AND reservation_date BETWEEN ? AND ?
                  GROUP BY reservation_date
                  ORDER BY reservation_date",
        'params' => [$from, $to],
    ],
    'packages' => [
        'title' => 'Revenue by package',
        'why' => 'Sum heads sold and revenue for each buffet package in the date range.',
        'sql' => "SELECT bp.package_name, SUM(p.quantity) AS heads_sold, SUM(p.total_amount) AS revenue
                  FROM purchase p
                  JOIN buffet_package bp ON bp.package_id = p.package_id
                  JOIN reservation r ON r.reservation_id = p.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY bp.package_id, bp.package_name
                  ORDER BY revenue DESC",
        'params' => [$from, $to],
    ],
    'methods' => [
        'title' => 'Payments by method',
        'why' => 'Total how much was collected by cash, card, GCash, and bank transfer.',
        'sql' => "SELECT payment_method, COUNT(*) AS txns, SUM(amount) AS collected
                  FROM payment
                  WHERE DATE(payment_date) BETWEEN ? AND ?
                  GROUP BY payment_method
                  ORDER BY collected DESC",
        'params' => [$from, $to],
    ],
    'upcoming' => [
        'title' => 'Upcoming vs past',
        'why' => 'Split bookings in the range into upcoming (today or later) versus past.',
        'sql' => "SELECT
                    CASE WHEN reservation_date >= CURDATE() THEN 'upcoming' ELSE 'past' END AS period,
                    COUNT(*) AS bookings,
                    SUM(number_of_guests) AS guests
                  FROM reservation
                  WHERE status <> 'cancelled' AND reservation_date BETWEEN ? AND ?
                  GROUP BY CASE WHEN reservation_date >= CURDATE() THEN 'upcoming' ELSE 'past' END",
        'params' => [$from, $to],
    ],
    'customers' => [
        'title' => 'Top customers',
        'why' => 'Rank customers by visits and amount billed in the date range.',
        'sql' => "SELECT c.name, COUNT(DISTINCT r.reservation_id) AS visits,
                         COALESCE(SUM(p.total_amount), 0) AS billed
                  FROM customer c
                  JOIN reservation r ON r.customer_id = c.customer_id
                  LEFT JOIN purchase p ON p.reservation_id = r.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY c.customer_id, c.name
                  ORDER BY billed DESC, visits DESC",
        'params' => [$from, $to],
    ],
    'cancelled' => [
        'title' => 'Cancelled bookings',
        'why' => 'List cancelled reservations and the billed amount that was lost.',
        'sql' => "SELECT r.reservation_id, c.name, r.reservation_date,
                         COALESCE((SELECT SUM(total_amount) FROM purchase WHERE reservation_id = r.reservation_id), 0) AS lost_billed
                  FROM reservation r
                  JOIN customer c ON c.customer_id = r.customer_id
                  WHERE r.status = 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  ORDER BY r.reservation_date",
        'params' => [$from, $to],
    ],
    'package_stats' => [
        'title' => 'Package sales statistics',
        'why' => 'COUNT, SUM, AVG, MAX and MIN of purchase amounts per package.',
        'sql' => "SELECT bp.package_name, COUNT(*) AS orders, SUM(p.total_amount) AS revenue,
                         AVG(p.total_amount) AS average_sale, MAX(p.total_amount) AS highest_sale, MIN(p.total_amount) AS lowest_sale
                  FROM purchase p
                  JOIN buffet_package bp ON bp.package_id = p.package_id
                  JOIN reservation r ON r.reservation_id = p.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY bp.package_id, bp.package_name",
        'params' => [$from, $to],
    ],
    'repeat' => [
        'title' => 'Repeat customers',
        'why' => 'Use HAVING to keep customers with two or more bookings.',
        'sql' => "SELECT c.name, COUNT(*) AS visits
                  FROM customer c
                  JOIN reservation r ON r.customer_id = c.customer_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY c.customer_id, c.name
                  HAVING COUNT(*) >= 2
                  ORDER BY visits DESC",
        'params' => [$from, $to],
    ],
    'above_average' => [
        'title' => 'Customers who spent above average',
        'why' => 'Subquery compares each customer total with the average customer total.',
        'sql' => "SELECT c.name, SUM(p.total_amount) AS billed
                  FROM customer c
                  JOIN reservation r ON r.customer_id = c.customer_id
                  JOIN purchase p ON p.reservation_id = r.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY c.customer_id, c.name
                  HAVING SUM(p.total_amount) > (
                      SELECT AVG(x.total) FROM (
                          SELECT SUM(p2.total_amount) AS total
                          FROM purchase p2
                          JOIN reservation r2 ON r2.reservation_id = p2.reservation_id
                          WHERE r2.status <> 'cancelled' AND r2.reservation_date BETWEEN ? AND ?
                          GROUP BY r2.customer_id
                      ) x
                  )
                  ORDER BY billed DESC",
        'params' => [$from, $to, $from, $to],
    ],
];

$pageTitle = 'Reports';
$nav = 'reports';
require __DIR__ . '/includes/header.php';
?>
<form method="get" class="actions" style="margin:24px 0 14px;align-items:flex-end">
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <button type="submit">Run</button>
</form>
<?php foreach ($queries as $key => $def):
    $mark = sql_mark();
    $rows = q($def['sql'], $def['params'], $def['why'])->fetchAll();
    $sqlReport = sql_since($mark);
?>
<div class="pane rep"><h3 class="sql-head"><?= h($def['title']) ?> <?= sql_icon($def['title'], $sqlReport) ?></h3><p><?= h($def['why']) ?></p>
    <div class="cc"><?php foreach (['COUNT(', 'SUM(', 'AVG(', 'MAX(', 'MIN(', 'LEFT JOIN', 'JOIN', 'GROUP BY', 'HAVING', '(SELECT'] as $word): if (str_contains($def['sql'], $word)): ?><span><?= $word === '(SELECT' ? 'SUBQUERY' : rtrim($word, '(') ?></span><?php endif; endforeach; ?></div>
    <table>
    <?php if (!$rows): ?><tr><td class="empty">No rows for this filter.</td></tr><?php else: ?>
        <tr><?php foreach (array_keys($rows[0]) as $col): ?><th><?= h(str_replace('_', ' ', $col)) ?></th><?php endforeach; ?></tr>
        <?php foreach ($rows as $r): ?><tr><?php foreach ($r as $col => $val): ?>
            <td><?= in_array($col, ['billed', 'paid', 'balance', 'revenue', 'collected', 'lost_billed', 'average_sale', 'highest_sale', 'lowest_sale'], true) ? money((float) $val) : h((string) $val) ?></td>
        <?php endforeach; ?></tr><?php endforeach; ?>
    <?php endif; ?>
    </table>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
