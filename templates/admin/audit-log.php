<?php
/** @var array $entries */
$activeNav = 'audit';
require __DIR__ . '/partials/header.php';
?>
<h1>Audit log</h1>
<p class="hint">Most recent 200 events. Older entries remain in the database for compliance retention.</p>
<div style="overflow-x:auto;">
<table class="data-table">
    <thead>
        <tr>
            <th>When</th>
            <th>Admin</th>
            <th>Action</th>
            <th>Entity</th>
            <th>Details</th>
            <th>IP address</th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($entries)): ?>
        <tr><td colspan="6">No audit events recorded yet.</td></tr>
    <?php endif; ?>
    <?php foreach ($entries as $entry): ?>
        <tr>
            <td><?= h((string) $entry['created_at']) ?></td>
            <td><?= $entry['username_snapshot'] !== null && $entry['username_snapshot'] !== '' ? h((string) $entry['username_snapshot']) : '&mdash;' ?></td>
            <td><?= h((string) $entry['action']) ?></td>
            <td><?= h(trim(($entry['entity_type'] ?? '') . ' ' . ($entry['entity_id'] ?? ''))) ?></td>
            <td><?= h((string) ($entry['details'] ?? '')) ?></td>
            <td><?= h((string) ($entry['ip_address'] ?? '')) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
