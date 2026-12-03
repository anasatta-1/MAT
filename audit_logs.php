<?php
declare(strict_types=1);
$pageTitle = 'Interaction log';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/listing.php';
require_general_manager();
$user = current_user();
$securityStmt = $pdo->prepare('SELECT l.*,a.full_name actor_name,t.full_name target_name FROM security_audit_logs l LEFT JOIN users a ON a.id=l.actor_user_id LEFT JOIN users t ON t.id=l.target_user_id WHERE l.company_id=? ORDER BY l.created_at DESC,l.id DESC LIMIT 30');
$securityStmt->execute([(int)$user['company_id']]);
$securityEvents = $securityStmt->fetchAll();
$range = listing_parse_date_range('date_from', 'date_to');
$range['recent'] = false;
$search = trim((string)($_GET['q'] ?? ''));
$type = (string)($_GET['type'] ?? '');
$allowedTypes = ['', 'page_view', 'click', 'focus', 'input', 'change', 'submit', 'keyboard_activate'];
if (!in_array($type, $allowedTypes, true)) $type = '';
$where = 'company_id=?';
$args = [(int)$user['company_id']];
if ($search !== '') {
    $where .= ' AND (CONVERT(account_name USING utf8mb4) LIKE ? OR CONVERT(user_code USING utf8mb4) LIKE ? OR CONVERT(page_path USING utf8mb4) LIKE ? OR CONVERT(element_label USING utf8mb4) LIKE ?)';
    $like = '%' . $search . '%';
    array_push($args, $like, $like, $like, $like);
}
if ($type !== '') {
    $where .= ' AND CONVERT(interaction_type USING utf8mb4)=?';
    $args[] = $type;
}
$where .= listing_date_sql('created_at', $range, $args);
$logUnavailable = false;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_interaction_logs WHERE $where");
    $stmt->execute($args);
    $total = (int)$stmt->fetchColumn();
    $page = listing_page_state($total, $_GET['page'] ?? 1, 50);
    $stmt = $pdo->prepare("SELECT * FROM user_interaction_logs WHERE $where ORDER BY created_at DESC,id DESC LIMIT {$page['page_size']} OFFSET {$page['offset']}");
    $stmt->execute($args);
    $logs = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Manager interaction log unavailable: ' . $e->getMessage());
    $logUnavailable = true;
    $total = 0;
    $page = listing_page_state(0, 1, 50);
    $logs = [];
}
require __DIR__ . '/includes/header.php';
?>
<div class="section-head"><div><h2>Interaction log</h2><p class="muted">Review account activity, controls used, timestamps, and device details.</p></div><span data-listing-region="audit"><?=listing_summary_html($page, $total)?></span></div>
<section class="card security-audit"><div class="section-head"><div><h2>Account and PIN changes</h2><p class="muted">Recent employee account and PIN changes. PIN values are never recorded.</p></div></div><div class="audit-table-wrap"><table class="audit-table"><thead><tr><th>Date and time</th><th>Changed by</th><th>Account</th><th>Action</th></tr></thead><tbody><?php foreach($securityEvents as $event): ?><tr><td><?=e(date('Y-m-d H:i:s',strtotime($event['created_at'])))?></td><td><?=e($event['actor_name']?:'Deleted account')?></td><td><?=e($event['target_name']?:'Deleted account')?></td><td><?=e(str_replace('_',' ',ucfirst($event['action'])))?></td></tr><?php endforeach; ?></tbody></table><?php if(!$securityEvents): ?><div class="empty">No account changes have been recorded.</div><?php endif; ?></div></section>
<?php if ($logUnavailable): ?><div class="alert error">The interaction log database table is unavailable. Re-import the canonical database.sql into a fresh Matt Carbon database.</div><?php endif; ?>
<div class="card audit-notice">Interactions record the control or field label. Text entered into fields is not recorded.</div>
<form method="get" class="card listing-filters" data-listing-form="audit">
  <div class="field"><label for="auditSearch">Search account, page, or control</label><input id="auditSearch" name="q" value="<?=e($search)?>" placeholder="Name, user code, page, button"></div>
  <div class="field"><label for="auditType">Interaction type</label><select id="auditType" name="type"><option value="">All interactions</option><?php foreach(array_slice($allowedTypes, 1) as $eventType): ?><option value="<?=e($eventType)?>" <?=$type === $eventType ? 'selected' : ''?>><?=e(str_replace('_', ' ', ucfirst($eventType)))?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="auditFrom">Date from</label><input id="auditFrom" type="date" name="date_from" value="<?=e($range['from'])?>"></div>
  <div class="field"><label for="auditTo">Date through</label><input id="auditTo" type="date" name="date_to" value="<?=e($range['to'])?>"></div>
  <div class="listing-filter-actions"><button class="button button-dark" type="submit">Filter log</button><a data-listing-reset class="button button-light" href="audit_logs.php">Clear</a></div>
  <?php if ($range['error']): ?><span class="muted" role="alert"><?=e($range['error'])?></span><?php elseif ($range['recent']): ?><span class="muted">Showing the last 48 hours</span><?php endif; ?>
</form>
<div data-listing-region="audit"><div class="listing-controls"><?=listing_pagination_html($page, ['q' => $search, 'type' => $type, 'date_from' => $range['from'], 'date_to' => $range['to']])?></div>
<div class="card audit-table-wrap"><table class="audit-table"><thead><tr><th>Date and time</th><th>Account</th><th>Interaction</th><th>Control or field</th><th>Page</th><th>Device footprint</th></tr></thead><tbody>
<?php foreach ($logs as $log): ?>
<tr class="interaction-log-result">
  <td><?=e(date('Y-m-d H:i:s', strtotime($log['created_at'])))?></td>
  <td><strong><?=e($log['account_name'])?></strong><small>@<?=e($log['user_code'])?></small></td>
  <td><?=e(str_replace('_', ' ', ucfirst($log['interaction_type'])))?></td>
  <td><?=e($log['element_label'] ?: $log['element_name'] ?: $log['element_id'] ?: $log['element_type'] ?: '—')?><?php if ($log['element_id']): ?><small><?=e($log['element_type'])?> · #<?=e($log['element_id'])?></small><?php endif; ?></td>
  <td><code><?=e($log['page_path'])?></code></td>
  <td><strong><?=e($log['device_platform'] ?: 'Unknown device')?></strong><small><?=e($log['ip_address'] ?: 'Network unavailable')?> · <?=e($log['viewport'] ?: 'Screen unavailable')?></small><small><?=e($log['timezone'] ?: '')?> · <?=e($log['language'] ?: '')?></small><?php if ($log['device_id']): ?><small>Device ID: <?=e($log['device_id'])?></small><?php endif; ?><small class="browser-details"><strong>Browser details:</strong> <?=e($log['user_agent'] ?: 'Unavailable')?></small></td>
</tr>
<?php endforeach; ?>
</tbody></table><?php if (!$logs): ?><div class="empty">No interactions match these filters.</div><?php endif; ?></div>
<?=listing_pagination_html($page, ['q' => $search, 'type' => $type, 'date_from' => $range['from'], 'date_to' => $range['to']])?>
<style>.audit-notice{padding:14px 18px;margin-bottom:16px;color:var(--muted)}.audit-table-wrap{overflow:auto}.audit-table{min-width:900px}.audit-table td small{display:block;color:var(--muted);font-size:10px;margin-top:4px;max-width:320px;overflow-wrap:anywhere}.audit-table td code{font-size:11px;overflow-wrap:anywhere}.audit-table td .browser-details{max-width:360px}</style>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
