<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$mark = sql_mark();
$row = $id ? q('SELECT * FROM dining_table WHERE table_id = ?', [$id], 'Load this table for editing.')->fetch() : null;
$sqlTable = sql_since($mark);
if ($id && !$row) {
    flash('Table not found.', 'err');
    redirect('tables.php');
}

$saveSql = $id
    ? 'UPDATE dining_table SET table_number = ?, capacity = ? WHERE table_id = ?'
    : 'INSERT INTO dining_table (table_number, capacity) VALUES (?, ?)';
$saveWhy = $id ? 'Save this table number and capacity.' : 'Add a new dining table.';
$savePreview = [sql_entry($saveSql, $id ? ['?', '?', $id] : ['?', '?'], $saveWhy)];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $number = post('table_number');
    $capacity = (int) post('capacity', '0');
    if (!$number || $capacity < 1) {
        flash('Table number and a capacity greater than 0 are required.', 'err');
    } else {
        $writeMark = sql_mark();
        try {
            if ($id) {
                q($saveSql, [$number, $capacity, $id], $saveWhy);
                flash('Table updated.');
                stash_write_sql('Table updated', sql_since($writeMark));
            } else {
                q($saveSql, [$number, $capacity], $saveWhy);
                flash('Table created.');
                stash_write_sql('Table created', sql_since($writeMark));
            }
            redirect('tables.php');
        } catch (PDOException $e) {
            flash(constraint_message($e), 'err');
            stash_write_sql('Table save failed', sql_since($writeMark));
        }
    }
    $row = ['table_number' => $number, 'capacity' => $capacity];
}

$pageTitle = $id ? 'Edit table' : 'New table';
$nav = 'tables';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit table' : 'New table' ?></h1>
<p class="lede sql-head"><a href="tables.php">Back to list</a><?php if ($id): ?> <?= sql_icon('Table record', $sqlTable) ?><?php endif; ?></p>
<form method="post" class="stack card">
    <div class="grid-2">
        <label>Table number
            <input name="table_number" required value="<?= h((string) ($row['table_number'] ?? '')) ?>" placeholder="T4">
        </label>
        <label>Capacity
            <input type="number" min="1" name="capacity" required value="<?= h((string) ($row['capacity'] ?? '4')) ?>">
        </label>
    </div>
    <div class="sql-head">
        <button type="submit">Save</button>
        <?= sql_icon($id ? 'Update table' : 'Create table', $savePreview) ?>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
