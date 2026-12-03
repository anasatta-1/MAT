<?php
declare(strict_types=1);
$pageTitle='Workload'; require_once __DIR__.'/includes/auth.php'; require_auth();
$u=current_user();$ids=can_view_team()?team_user_ids($pdo,$u,true):[(int)$u['id']];$search=trim((string)($_GET['q']??''));$department=(int)($_GET['department']??0);
$in=team_placeholders($ids);
$sql="SELECT u.id,u.full_name,u.role,d.name department_name,COUNT(CASE WHEN t.status<>'Closed' THEN 1 END) open_count,COUNT(CASE WHEN t.status<>'Closed' AND COALESCE(t.expected_close_at,CONCAT(t.expected_submit_date,' 23:59:59'))<NOW() THEN 1 END) overdue_count,COUNT(CASE WHEN t.status='Closed' AND t.closed_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) THEN 1 END) completed_30 FROM users u LEFT JOIN departments d ON d.id=u.department_id LEFT JOIN tickets t ON t.assigned_to=u.id AND EXISTS(SELECT 1 FROM projects px WHERE px.id=t.project_id AND px.company_id=u.company_id) WHERE u.company_id=? AND u.id IN ($in)";
$args=array_merge([(int)$u['company_id']],$ids);if($search!==''){$sql.=' AND (u.full_name LIKE ? OR u.user_code LIKE ?)';$args[]='%'.$search.'%';$args[]='%'.$search.'%';}if($department>0){$sql.=' AND u.department_id=?';$args[]=$department;}$sql.=' GROUP BY u.id,u.full_name,u.role,d.name ORDER BY overdue_count DESC,open_count DESC,u.full_name';$q=$pdo->prepare($sql);$q->execute($args);$rows=$q->fetchAll();
require __DIR__.'/includes/header.php';
?>
<p class="muted">Open work, overdue assignments and tickets completed in the last 30 days.</p>
<?php if(can_view_team()): ?><form class="card listing-filters" method="get" data-listing-form="workload"><input type="hidden" name="apply" value="1"><div class="field"><label for="workloadSearch">Search employees</label><input id="workloadSearch" name="q" value="<?=e($search)?>" placeholder="Name or account code"></div><div class="field"><label for="workloadDepartment">Department</label><select id="workloadDepartment" name="department"><option value="0">All departments</option><?php $dep=$pdo->prepare('SELECT id,name FROM departments WHERE company_id=? ORDER BY name');$dep->execute([(int)$u['company_id']]);foreach($dep->fetchAll() as $dpt): ?><option value="<?=$dpt['id']?>" <?=$department===(int)$dpt['id']?'selected':''?>><?=e($dpt['name'])?></option><?php endforeach; ?></select></div><div class="listing-filter-actions"><button class="button button-dark">Show workload</button><a class="button button-light" data-listing-reset href="workload.php">Clear</a></div></form><?php endif; ?>
<div data-listing-region="workload">
<?php if (!$rows): ?>
  <div class="card empty">No employees match these filters.</div>
<?php else: ?>
  <div class="section-head workload-heading"><h2><?=can_view_team() ? "Employee status" : "Your status"?></h2><span class="listing-summary"><?=count($rows)?> <?=count($rows) === 1 ? "employee" : "employees"?></span></div>
  <div class="workload-grid">
    <?php foreach ($rows as $row):
      $open = (int)$row["open_count"];
      $overdue = (int)$row["overdue_count"];
      $status = $overdue ? "overdue" : ($open ? "current" : "clear");
    ?>
    <article class="card workload-card">
      <div class="employee-name"><span class="avatar" aria-hidden="true"><?=e(function_exists("mb_substr") ? mb_substr($row["full_name"], 0, 1) : substr($row["full_name"], 0, 1))?></span><div><h3 dir="auto"><?=e($row["full_name"])?></h3><p class="muted"><?=e(role_label($row["role"]))?> · <?=e($row["department_name"] ?: "No department")?></p></div></div>
      <span class="workload-status status-<?=$status?>"><?=$overdue ? "Needs attention" : ($open ? "No overdue work" : "No open work")?></span>
      <dl class="workload-metrics"><div><dt>Open</dt><dd><?=$open?></dd></div><div class="<?=$overdue ? "overdue-metric" : ""?>"><dt>Overdue</dt><dd><?=$overdue?></dd></div><div><dt>Done · 30 days</dt><dd><?=(int)$row["completed_30"]?></dd></div></dl>
    </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
</div>
<?php require __DIR__.'/includes/footer.php'; ?>
