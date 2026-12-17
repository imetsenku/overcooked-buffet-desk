<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$GLOBALS['_sql_log'] = [];

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    require __DIR__ . '/../config/db.php';

    $dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<pre>Cannot connect to MySQL. Import sql/buffet_reservation.sql, then set host/user/password in config/db.php.' . "\n\n" . h($e->getMessage()) . '</pre>';
        exit;
    }
    return $pdo;
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money(float|string|null $n): string
{
    return '₱' . number_format((float) $n, 2);
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function sql_log(string $sql, array $params = [], string $why = ''): void
{
    $GLOBALS['_sql_log'][] = [
        'sql' => $sql,
        'params' => $params,
        'why' => $why !== '' ? $why : 'Runs this statement.',
    ];
}

function q(string $sql, array $params = [], string $why = ''): PDOStatement
{
    sql_log($sql, $params, $why);
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function constraint_message(PDOException $e): string
{
    $m = $e->getMessage();
    if (str_contains($m, 'uq_table_seating') || str_contains($m, 'uq_table_slot')) {
        return 'This table is already reserved for that seating.';
    }
    if (str_contains($m, 'email')) {
        return 'That email is already registered.';
    }
    if (str_contains($m, 'table_number')) {
        return 'That table number already exists.';
    }
    if (str_contains($m, 'package_name')) {
        return 'That package name already exists.';
    }
    if (str_contains($m, 'fk_reservation_customer') || str_contains($m, 'customer')) {
        return 'Cannot delete this customer while they have reservations.';
    }
    if (str_contains($m, 'fk_reservation_table') || str_contains($m, 'dining_table')) {
        return 'Cannot delete this table while it has reservations.';
    }
    if (str_contains($m, 'fk_purchase_package') || str_contains($m, 'buffet_package')) {
        return 'Cannot delete this package because it is used on a purchase. Deactivate it instead.';
    }
    return 'Database rejected the change: ' . $m;
}

function post(string $key, ?string $default = null): ?string
{
    if (!isset($_POST[$key])) {
        return $default;
    }
    $v = trim((string) $_POST[$key]);
    return $v === '' ? $default : $v;
}

function request_str(string $key, ?string $default = null): ?string
{
    $src = $_POST[$key] ?? $_GET[$key] ?? null;
    if ($src === null) {
        return $default;
    }
    $v = trim((string) $src);
    return $v === '' ? $default : $v;
}

function reservation_locked(?array $reservation): bool
{
    return in_array($reservation['status'] ?? '', ['cancelled', 'completed'], true);
}

function normalize_time(string $time): string
{
    $time = substr($time, 0, 8);
    return strlen($time) === 5 ? $time . ':00' : $time;
}

function seating_for_time(string $time): ?string
{
    $time = normalize_time($time);
    if ($time < '11:30:00' || $time > '23:30:00') {
        return null;
    }
    return $time < '18:00:00' ? 'lunch' : 'dinner';
}

function seating_match_sql(string $timeColumn): string
{
    return "CASE
        WHEN {$timeColumn} >= '11:30:00' AND {$timeColumn} < '18:00:00' THEN 'lunch'
        WHEN {$timeColumn} >= '18:00:00' AND {$timeColumn} <= '23:30:00' THEN 'dinner'
        ELSE NULL
    END";
}

function package_matches_seating(string $packageName, string $seating): bool
{
    return str_contains(strtolower($packageName), $seating);
}

function booking_guest_label(array $booking): string
{
    $clock = substr((string) ($booking['reservation_time'] ?? ''), 0, 5);
    $label = '#' . (int) $booking['reservation_id'] . ' ' . (string) $booking['name'];
    return $clock !== '' ? $label . ' · ' . $clock : $label;
}

function seating_bookings(string $date, string $time, ?int $ignoreReservationId = null): array
{
    $seating = seating_for_time($time);
    if ($seating === null) {
        return [];
    }
    $rows = q(
        'SELECT r.table_id, r.reservation_id, r.reservation_time, c.name
         FROM reservation r
         JOIN customer c ON c.customer_id = r.customer_id
         WHERE r.reservation_date = ?
           AND r.status IN (\'pending\',\'confirmed\')
           AND ' . seating_match_sql('r.reservation_time') . ' = ?
           AND r.reservation_id <> ?',
        [$date, $seating, $ignoreReservationId ?? 0],
        'Find who holds each table for this lunch or dinner seating.'
    )->fetchAll();
    $byTable = [];
    foreach ($rows as $row) {
        $byTable[(int) $row['table_id']] = $row;
    }
    return $byTable;
}

function assert_table_free_for_seating(int $tableId, string $date, string $time, ?int $ignoreReservationId = null): string
{
    $seating = seating_for_time($time);
    if ($seating === null) {
        throw new RuntimeException('Choose a time from 11:30 to 23:30. Lunch runs until 18:00 and dinner starts at 18:00.');
    }
    $taken = q(
        'SELECT reservation_id
         FROM reservation
         WHERE table_id = ?
           AND reservation_date = ?
           AND status IN (\'pending\',\'confirmed\')
           AND ' . seating_match_sql('reservation_time') . ' = ?
           AND reservation_id <> ?
         LIMIT 1',
        [$tableId, $date, $seating, $ignoreReservationId ?? 0],
        'Check that this table has no other active booking for the same seating.'
    )->fetch();
    if ($taken) {
        throw new RuntimeException('This table is already reserved for that seating.');
    }
    return $seating;
}

function assert_package_matches_seating(int $packageId, string $seating, bool $requireActive = true): array
{
    if ($seating !== 'lunch' && $seating !== 'dinner') {
        throw new RuntimeException('Choose a time from 11:30 to 23:30. Lunch runs until 18:00 and dinner starts at 18:00.');
    }
    $sql = 'SELECT package_id, package_name, price_per_head FROM buffet_package WHERE package_id = ?';
    if ($requireActive) {
        $sql .= ' AND is_active = TRUE';
    }
    $pkg = q($sql, [$packageId], 'Load the buffet package and check that it matches this seating.')->fetch();
    $wanted = $seating === 'lunch' ? 'Lunch Buffet' : 'Dinner Buffet';
    if (!$pkg || !package_matches_seating((string) $pkg['package_name'], $seating)) {
        throw new RuntimeException('This arrival time needs the ' . $wanted . '.');
    }
    return $pkg;
}

function assert_reservation_packages_match(int $reservationId, string $seating): void
{
    $names = q(
        'SELECT bp.package_name
         FROM purchase p
         JOIN buffet_package bp ON bp.package_id = p.package_id
         WHERE p.reservation_id = ?',
        [$reservationId],
        'Check that packages already on this booking match the seating.'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($names as $name) {
        if (!package_matches_seating((string) $name, $seating)) {
            $wanted = $seating === 'lunch' ? 'Lunch Buffet' : 'Dinner Buffet';
            throw new RuntimeException('Change the package to the ' . $wanted . ' before saving this time.');
        }
    }
}

function available_tables(string $date, string $time, int $guests, ?int $ignoreReservationId = null): array
{
    $seating = seating_for_time($time);
    if ($seating === null) {
        return [];
    }
    $sql = 'SELECT t.table_id, t.table_number, t.capacity
            FROM dining_table t
            WHERE t.capacity >= ?
              AND t.table_id NOT IN (
                  SELECT r.table_id
                  FROM reservation r
                  WHERE r.reservation_date = ?
                    AND r.status IN (\'pending\',\'confirmed\')
                    AND ' . seating_match_sql('r.reservation_time') . ' = ?
                    AND r.reservation_id <> ?
              )
            ORDER BY t.capacity, t.table_number';
    return q($sql, [$guests, $date, $seating, $ignoreReservationId ?? 0], 'Find tables free for this seating that fit the guest count. Completed and cancelled bookings do not hold the table.')->fetchAll();
}

function reservation_totals(int $id): array
{
    $sql = "SELECT r.*, c.name AS customer_name, c.contact_number, c.email,
                   t.table_number, t.capacity,
              (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) AS billed,
              (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS paid
            FROM reservation r
            JOIN customer c ON c.customer_id = r.customer_id
            JOIN dining_table t ON t.table_id = r.table_id
            WHERE r.reservation_id = ?";
    $row = q($sql, [$id], 'Load this reservation with customer, table, billed total, and amount paid.')->fetch();
    if (!$row) {
        return [];
    }
    $row['balance'] = (float) $row['billed'] - (float) $row['paid'];
    return $row;
}

function status_badge(string $status): string
{
    return '<span class="badge badge-' . h($status) . '">' . h($status) . '</span>';
}

function payment_state(float $billed, float $paid): string
{
    if ($paid + 0.009 >= $billed) {
        return 'paid';
    }
    if ($paid > 0.009) {
        return 'partial';
    }
    return 'unpaid';
}

function payment_badge(string $state): string
{
    $label = $state === 'partial' ? 'Partial' : ucfirst($state);
    return '<span class="badge badge-' . h($state) . '">' . h($label) . '</span>';
}
