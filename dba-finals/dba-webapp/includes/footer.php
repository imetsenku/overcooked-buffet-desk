<?php
$writeSql = $GLOBALS['_write_sql'] ?? null;
$log = array_merge($writeSql['entries'] ?? [], $GLOBALS['_sql_log'] ?? []);
?>
    <?php if ($log && empty($hideSql)): ?>
    <details class="sql-panel" <?= !empty($showSqlOpen) ? 'open' : '' ?>>
        <summary>Show SQL (<?= count($log) ?> statement<?= count($log) === 1 ? '' : 's' ?>)</summary>
        <?php foreach ($log as $i => $entry): ?>
            <div class="sql-block">
                <div class="sql-label">Query <?= $i + 1 ?> — <span class="sql-why"><?= h($entry['why'] ?? 'Runs this statement.') ?></span></div>
                <pre><?= h(sql_shown($entry)) ?></pre>
                <?php if (!empty($entry['params'])): ?>
                    <div class="sql-params">Params: <?= h(json_encode(array_values($entry['params']), JSON_UNESCAPED_UNICODE)) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </details>
    <?php endif; ?>
</main></div>
<dialog class="sql-modal" id="sql-modal" aria-labelledby="sql-modal-title">
    <div class="sql-modal-head">
        <h2 id="sql-modal-title">SQL</h2>
        <button type="button" class="sql-modal-close" aria-label="Close">Close</button>
    </div>
    <div class="sql-modal-body" id="sql-modal-body"></div>
</dialog>
<footer><b>OverCooked</b><div style="margin:8px 0">Relational Database for Buffet Reservation and Sales Analysis</div>
<button class="btn s" onclick="var d=document.documentElement;d.dataset.theme=getComputedStyle(d).colorScheme==='dark'?'light':'dark';try{localStorage.theme=d.dataset.theme}catch(e){}">Toggle theme</button>
<small>Database Administration · Encio · Esmael · Fallorina · Fedelis · Umbao · © 2026</small></footer>
<script>
(function () {
    var modal = document.getElementById('sql-modal');
    var titleEl = document.getElementById('sql-modal-title');
    var bodyEl = document.getElementById('sql-modal-body');
    if (!modal || !titleEl || !bodyEl) return;

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderEntries(payload) {
        titleEl.textContent = payload.title || 'SQL';
        var html = '';
        (payload.entries || []).forEach(function (entry, i) {
            html += '<div class="sql-block">';
            html += '<div class="sql-label">Query ' + (i + 1) + ' — <span class="sql-why">' + escapeHtml(entry.why || 'Runs this statement.') + '</span></div>';
            html += '<pre>' + escapeHtml(entry.sql || '') + '</pre>';
            if (entry.params && entry.params.length) {
                html += '<div class="sql-params">Params: ' + escapeHtml(JSON.stringify(entry.params)) + '</div>';
            }
            html += '</div>';
        });
        bodyEl.innerHTML = html || '<p class="empty">No SQL was recorded for this feature.</p>';
    }

    document.addEventListener('click', function (event) {
        var icon = event.target.closest('.sql-icon');
        if (!icon) return;
        event.preventDefault();
        try {
            renderEntries(JSON.parse(icon.getAttribute('data-sql') || '{}'));
        } catch (e) {
            titleEl.textContent = 'SQL';
            bodyEl.innerHTML = '<p class="empty">Could not read this query.</p>';
        }
        if (typeof modal.showModal === 'function') modal.showModal();
        else modal.setAttribute('open', '');
    });

    modal.querySelector('.sql-modal-close').addEventListener('click', function () {
        modal.close();
    });
    modal.addEventListener('click', function (event) {
        if (event.target === modal) modal.close();
    });
})();
</script>
</body>
</html>
