<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('package_id', '0');
    $writeMark = sql_mark();
    try {
        q('DELETE FROM buffet_package WHERE package_id = ?', [$id], 'Delete this package if it is not used on a purchase.');
        flash('Package deleted.');
        stash_write_sql('Package deleted', sql_since($writeMark));
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
        stash_write_sql('Package delete failed', sql_since($writeMark));
    }
    redirect('packages.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'toggle') {
    $id = (int) post('package_id', '0');
    $writeMark = sql_mark();
    q('UPDATE buffet_package SET is_active = NOT is_active WHERE package_id = ?', [$id], 'Turn this package on or off without deleting it.');
    flash('Package status updated.');
    stash_write_sql('Package status updated', sql_since($writeMark));
    redirect('packages.php');
}

$mark = sql_mark();
$rows = q('SELECT * FROM buffet_package ORDER BY package_name', [], 'List all buffet packages and prices.')->fetchAll();
$sqlPackages = sql_since($mark);

$pageTitle = 'Buffet packages';
$nav = 'packages';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Buffet packages</h1>
        <p class="lede sql-head">Catalog of price-per-head offerings. Deactivate instead of deleting used packages. <?= sql_icon('Buffet packages', $sqlPackages) ?></p>
    </div>
    <a class="btn" href="package_form.php">New package</a>
</div>

<div class="table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Name</th><th>Description</th><th>Price / head</th><th>Active</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['package_id'] ?></td>
                <td><?= h($row['package_name']) ?></td>
                <td><?= h($row['description']) ?></td>
                <td><?= money($row['price_per_head']) ?></td>
                <td><?= ((int) $row['is_active']) ? 'Yes' : 'No' ?></td>
                <td class="actions">
                    <a class="btn small ghost" href="package_form.php?id=<?= (int) $row['package_id'] ?>">Edit</a>
                    <form method="post">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="package_id" value="<?= (int) $row['package_id'] ?>">
                        <button class="btn small secondary" type="submit"><?= ((int) $row['is_active']) ? 'Deactivate' : 'Activate' ?></button>
                        <?= sql_icon(((int) $row['is_active']) ? 'Deactivate package' : 'Activate package', [sql_entry('UPDATE buffet_package SET is_active = NOT is_active WHERE package_id = ?', [(int) $row['package_id']], 'Turn this package on or off without deleting it.')]) ?>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this package?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="package_id" value="<?= (int) $row['package_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                        <?= sql_icon('Delete package', [sql_entry('DELETE FROM buffet_package WHERE package_id = ?', [(int) $row['package_id']], 'Delete this package if it is not used on a purchase.')]) ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
