<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$mark = sql_mark();
$row = $id ? q('SELECT * FROM buffet_package WHERE package_id = ?', [$id], 'Load this package for editing.')->fetch() : null;
$sqlPackage = sql_since($mark);
if ($id && !$row) {
    flash('Package not found.', 'err');
    redirect('packages.php');
}

$saveSql = $id
    ? 'UPDATE buffet_package SET package_name = ?, description = ?, price_per_head = ?, is_active = ? WHERE package_id = ?'
    : 'INSERT INTO buffet_package (package_name, description, price_per_head, is_active) VALUES (?, ?, ?, ?)';
$saveWhy = $id ? 'Save this package name, price, and active flag.' : 'Add a new buffet package.';
$savePreview = [sql_entry($saveSql, $id ? ['?', '?', '?', '?', $id] : ['?', '?', '?', '?'], $saveWhy)];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = post('package_name');
    $desc = post('description', '');
    $price = post('price_per_head', '0');
    $active = post('is_active') === '1' ? 1 : 0;
    if (!$name || (float) $price < 0) {
        flash('Name and a non-negative price are required.', 'err');
    } else {
        $writeMark = sql_mark();
        try {
            if ($id) {
                q($saveSql, [$name, $desc, $price, $active, $id], $saveWhy);
                flash('Package updated.');
                stash_write_sql('Package updated', sql_since($writeMark));
            } else {
                q($saveSql, [$name, $desc, $price, $active], $saveWhy);
                flash('Package created.');
                stash_write_sql('Package created', sql_since($writeMark));
            }
            redirect('packages.php');
        } catch (PDOException $e) {
            flash(constraint_message($e), 'err');
            stash_write_sql('Package save failed', sql_since($writeMark));
        }
    }
    $row = [
        'package_name' => $name,
        'description' => $desc,
        'price_per_head' => $price,
        'is_active' => $active,
    ];
}

$pageTitle = $id ? 'Edit package' : 'New package';
$nav = 'packages';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit package' : 'New package' ?></h1>
<p class="lede sql-head"><a href="packages.php">Back to list</a><?php if ($id): ?> <?= sql_icon('Package record', $sqlPackage) ?><?php endif; ?></p>
<form method="post" class="stack card">
    <label>Package name
        <input name="package_name" required value="<?= h($row['package_name'] ?? '') ?>">
    </label>
    <label>Description
        <input name="description" value="<?= h($row['description'] ?? '') ?>">
    </label>
    <div class="grid-2">
        <label>Price per head
            <input type="number" step="0.01" min="0" name="price_per_head" required value="<?= h((string) ($row['price_per_head'] ?? '0')) ?>">
        </label>
        <label>Active
            <select name="is_active">
                <option value="1" <?= ((int) ($row['is_active'] ?? 1)) ? 'selected' : '' ?>>Yes</option>
                <option value="0" <?= !((int) ($row['is_active'] ?? 1)) ? 'selected' : '' ?>>No</option>
            </select>
        </label>
    </div>
    <div class="sql-head">
        <button type="submit">Save</button>
        <?= sql_icon($id ? 'Update package' : 'Create package', $savePreview) ?>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
