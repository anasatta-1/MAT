<?php
$pageTitle = 'Overview';
require_once __DIR__.'/includes/auth.php';
require_auth();
$u = current_user();
$companyId = (int)$u['company_id'];
$ids = team_user_ids($pdo, $u, true);
$scopeIn = team_placeholders($ids);
$firstMonth = (new DateTimeImmutable('first day of -5 months'))->format('Y-m-01');
$isCompanyView = is_manager();
$isDepartmentView = !$isCompanyView && is_department_lead() && !empty($u['department_id']);
$departmentId = $isDepartmentView ? (int)$u['department_id'] : 0;
$stats = ['employees'=>0,'projects'=>0,'tickets'=>0,'open'=>0,'closed'=>0,'audio'=>0,'new_employees'=>0];

if ($isCompanyView) {
    $queries = [
        'employees' => ['SELECT COUNT(*) FROM users WHERE company_id=? AND role="member"', [$companyId]],
        'projects' => ['SELECT COUNT(*) FROM projects WHERE company_id=?', [$companyId]],
        'tickets' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE p.company_id=?', [$companyId]],
        'open' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE p.company_id=? AND t.status<>"Closed"', [$companyId]],
        'closed' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE p.company_id=? AND t.status="Closed" AND t.closed_at>=?', [$companyId,$firstMonth]],
        'audio' => ['SELECT COUNT(*) FROM audio_logs WHERE company_id=?', [$companyId]],
        'new_employees' => ['SELECT COUNT(*) FROM users WHERE company_id=? AND created_at>=? AND role="member"', [$companyId,$firstMonth]],
    ];
    $departmentSql = 'SELECT COUNT(*) FROM departments WHERE company_id=?';
    $departmentArgs = [$companyId];
    $projectWhere = 'p.company_id=?'; $projectArgs = [$companyId];
    $ticketWhere = 'p.company_id=?'; $ticketArgs = [$companyId];
    $closedWhere = 'p.company_id=? AND t.status="Closed" AND t.closed_at>=?'; $closedArgs = [$companyId,$firstMonth];
    $employeeChartWhere = 'company_id=? AND role="member" AND created_at>=?'; $employeeChartArgs = [$companyId,$firstMonth];
} else {
    $departmentSql = 'SELECT COUNT(*) FROM departments WHERE company_id=?'.($isDepartmentView?' AND id=?':' AND id=0');
    $departmentArgs = $isDepartmentView ? [$companyId,$departmentId] : [$companyId];
    if ($isDepartmentView) {
        $projectWhere = 'p.company_id=? AND (p.department_id=? OR EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id IN ('.$scopeIn.')) OR EXISTS(SELECT 1 FROM tickets scoped_t WHERE scoped_t.project_id=p.id AND scoped_t.assigned_to IN ('.$scopeIn.')))';
        $projectArgs = [$companyId,$departmentId,...$ids,...$ids];
        $ticketWhere = 'p.company_id=? AND (p.department_id=? OR t.assigned_to IN ('.$scopeIn.'))';
        $ticketArgs = [$companyId,$departmentId,...$ids];
        $closedWhere = 'p.company_id=? AND (p.department_id=? OR t.assigned_to IN ('.$scopeIn.')) AND t.status="Closed" AND t.closed_at>=?';
        $closedArgs = [$companyId,$departmentId,...$ids,$firstMonth];
        $employeeScope = 'company_id=? AND department_id=? AND role="member"';
        $employeeScopeArgs = [$companyId,$departmentId];
        $audioWhere = 'company_id=? AND (user_id IN ('.$scopeIn.') OR project_id IN (SELECT id FROM projects WHERE company_id=? AND department_id=?))';
        $audioArgs = [$companyId,...$ids,$companyId,$departmentId];
    } else {
        $projectWhere = 'p.company_id=? AND (EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id IN ('.$scopeIn.')) OR EXISTS(SELECT 1 FROM tickets scoped_t WHERE scoped_t.project_id=p.id AND scoped_t.assigned_to IN ('.$scopeIn.')))';
        $projectArgs = [$companyId,...$ids,...$ids];
        $ticketWhere = 'p.company_id=? AND t.assigned_to IN ('.$scopeIn.')';
        $ticketArgs = [$companyId,...$ids];
        $closedWhere = 'p.company_id=? AND t.assigned_to IN ('.$scopeIn.') AND t.status="Closed" AND t.closed_at>=?';
        $closedArgs = [$companyId,...$ids,$firstMonth];
        $employeeScope = 'id IN ('.$scopeIn.') AND role="member"';
        $employeeScopeArgs = $ids;
        $audioWhere = 'company_id=? AND user_id IN ('.$scopeIn.')';
        $audioArgs = [$companyId,...$ids];
    }
    $queries = [
        'employees' => ['SELECT COUNT(*) FROM users WHERE '.$employeeScope, $employeeScopeArgs],
        'projects' => ['SELECT COUNT(*) FROM projects p WHERE '.$projectWhere, $projectArgs],
        'tickets' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE '.$ticketWhere, $ticketArgs],
        'open' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE '.$ticketWhere.' AND t.status<>"Closed"', $ticketArgs],
        'closed' => ['SELECT COUNT(*) FROM tickets t JOIN projects p ON p.id=t.project_id WHERE '.$closedWhere, $closedArgs],
        'audio' => ['SELECT COUNT(*) FROM audio_logs WHERE '.$audioWhere, $audioArgs],
        'new_employees' => ['SELECT COUNT(*) FROM users WHERE '.$employeeScope.' AND created_at>=?', [...$employeeScopeArgs,$firstMonth]],
    ];
    $employeeChartWhere = $employeeScope.' AND created_at>=?';
    $employeeChartArgs = [...$employeeScopeArgs,$firstMonth];
}
foreach ($queries as $key=>$query) { $s=$pdo->prepare($query[0]); $s->execute($query[1]); $stats[$key]=(int)$s->fetchColumn(); }
$s=$pdo->prepare($departmentSql); $s->execute($departmentArgs); $departmentCount=(int)$s->fetchColumn();
$s=$pdo->prepare("SELECT p.*,d.name department_name,(SELECT COUNT(*) FROM tickets t WHERE t.project_id=p.id) ticket_count FROM projects p LEFT JOIN departments d ON d.id=p.department_id WHERE $projectWhere ORDER BY p.created_at DESC,p.id DESC LIMIT 4");
$s->execute($projectArgs); $projects=$s->fetchAll();
$quickNotes=[];
try { $s=$pdo->prepare('SELECT q.body,q.created_at,p.name project_name FROM quick_notes q LEFT JOIN projects p ON p.id=q.project_id WHERE q.company_id=? AND q.user_id=? ORDER BY q.created_at DESC LIMIT 3'); $s->execute([$companyId,(int)$u['id']]); $quickNotes=$s->fetchAll(); } catch (Throwable $e) {}
$months=[]; $cursor=new DateTimeImmutable('first day of -5 months');
for($i=0;$i<6;$i++){ $key=$cursor->format('Y-m'); $months[$key]=['label'=>$cursor->format('M'),'closed'=>0,'employees'=>0]; $cursor=$cursor->modify('+1 month'); }
$s=$pdo->prepare("SELECT DATE_FORMAT(t.closed_at,'%Y-%m') month,COUNT(*) total FROM tickets t JOIN projects p ON p.id=t.project_id WHERE $closedWhere GROUP BY month"); $s->execute($closedArgs); $closedRows=$s->fetchAll();
$s=$pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') month,COUNT(*) total FROM users WHERE $employeeChartWhere GROUP BY month"); $s->execute($employeeChartArgs); $employeeRows=$s->fetchAll();
foreach($closedRows as $row){if(isset($months[$row['month']]))$months[$row['month']]['closed']=(int)$row['total'];}
foreach($employeeRows as $row){if(isset($months[$row['month']]))$months[$row['month']]['employees']=(int)$row['total'];}
$maxClosed=max(1,max(array_column($months,'closed'))); $maxEmployees=max(1,max(array_column($months,'employees')));
$departmentName = '';
if ($isDepartmentView) {
    $departmentStmt = $pdo->prepare('SELECT name FROM departments WHERE id=? AND company_id=? LIMIT 1');
    $departmentStmt->execute([$departmentId, $companyId]);
    $departmentName = (string)($departmentStmt->fetchColumn() ?: 'your department');
}
$scopeLabel = $isCompanyView ? 'Company-wide operating metrics and recent activity.' : ($isDepartmentView ? 'Activity and metrics for the '.$departmentName.' department.' : 'Metrics for your authorized tickets, projects, and team.');
require __DIR__.'/includes/header.php';
?>
<style>.analytics-intro{margin-bottom:22px}.analytics-intro h2{margin:0 0 5px;font-size:24px}.analytics-intro p{margin:0}.analytics-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.analytics-card{padding:18px}.analytics-card .stat-label{font-size:10px}.analytics-card .stat-value{font-size:28px}.analytics-card .stat-foot{font-size:11px}.analytics-layout{display:grid;grid-template-columns:1.2fr .8fr;gap:18px;margin-bottom:18px}.chart-card{padding:20px}.chart-card h2{font-size:17px;margin:0 0 3px}.chart-card p{margin:0 0 18px}.bar-chart{height:190px;display:flex;align-items:flex-end;gap:10px;border-bottom:1px solid var(--line);padding:0 4px}.bar-column{height:100%;flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:6px}.bar-value{font-size:10px;color:var(--muted)}.bar{width:100%;max-width:42px;min-height:3px;border-radius:6px 6px 0 0;background:#c21b23}.bar.employee{background:#0f172a}.bar-label{font-size:10px;color:var(--muted)}.metric-list{display:grid;gap:10px}.metric-row{display:flex;justify-content:space-between;align-items:center;padding:11px 12px;background:var(--sand);color:var(--ink);border-radius:8px;font-size:12px}.metric-row strong{font-size:18px;color:inherit}@media(max-width:900px){.analytics-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.analytics-layout{grid-template-columns:1fr}}@media(max-width:520px){.analytics-grid{gap:8px}.analytics-card{padding:14px}.analytics-card .stat-value{font-size:23px}.chart-card{padding:15px}.bar-chart{gap:5px}}</style>
<section class="analytics-intro"><div><h2>Workspace at a glance</h2><p class="muted"><?=e($scopeLabel)?></p></div><div class="overview-links"><a class="button button-light" href="projects.php"><?=ui_icon('projects')?> Projects</a><a class="button button-dark" href="workload.php"><?=ui_icon('metrics')?> Workload</a></div></section>
<section class="analytics-grid"><article class="card analytics-card"><span class="analytics-icon"><?=ui_icon('team')?></span><div class="stat-label">Employees</div><div class="stat-value"><?=$stats['employees']?></div><div class="stat-foot">+<?=$stats['new_employees']?> added in period</div></article><article class="card analytics-card"><span class="analytics-icon"><?=ui_icon('departments')?></span><div class="stat-label"><?=$isDepartmentView?'Your department':'Departments'?></div><div class="stat-value"><?=$departmentCount?></div><div class="stat-foot"><?=$isDepartmentView?'Department activity':'Company structure'?></div></article><article class="card analytics-card"><span class="analytics-icon"><?=ui_icon('projects')?></span><div class="stat-label">Projects</div><div class="stat-value"><?=$stats['projects']?></div><div class="stat-foot">Visible projects</div></article><article class="card analytics-card"><span class="analytics-icon"><?=ui_icon('mic')?></span><div class="stat-label">Recordings</div><div class="stat-value"><?=$stats['audio']?></div><div class="stat-foot">Audio archive</div></article></section>
<section class="analytics-layout"><article class="card chart-card"><h2>Tickets closed</h2><p class="muted">Monthly activity over the last six months.</p><div class="bar-chart"><?php foreach($months as $month): ?><div class="bar-column"><span class="bar-value"><?=$month['closed']?></span><div class="bar" style="height:<?=max(3,(int)round($month['closed']/$maxClosed*150))?>px"></div><span class="bar-label"><?=e($month['label'])?></span></div><?php endforeach; ?></div></article><article class="card chart-card"><h2>Workspace health</h2><p class="muted">Current workload and delivery signals.</p><div class="metric-list"><div class="metric-row"><span>All tickets</span><strong><?=$stats['tickets']?></strong></div><div class="metric-row"><span>Open tickets</span><strong><?=$stats['open']?></strong></div><div class="metric-row"><span>Closed this period</span><strong><?=$stats['closed']?></strong></div><div class="metric-row"><span><?=$isDepartmentView?'Department':'Departments'?></span><strong><?=$departmentCount?></strong></div></div></article></section>
<section class="analytics-layout"><article class="card chart-card"><h2>Employees added</h2><p class="muted">New employee accounts over the last six months.</p><div class="bar-chart"><?php foreach($months as $month): ?><div class="bar-column"><span class="bar-value"><?=$month['employees']?></span><div class="bar employee" style="height:<?=max(3,(int)round($month['employees']/$maxEmployees*150))?>px"></div><span class="bar-label"><?=e($month['label'])?></span></div><?php endforeach; ?></div></article></section>
<div class="section-head"><h2>Recent projects</h2><a class="button button-light" href="projects.php">View all →</a></div><div class="grid grid-2"><?php foreach($projects as $p): ?><article class="card project-card"><div style="display:flex;justify-content:space-between;gap:10px"><h3><?=e($p['name'])?></h3><span class="badge badge-<?=strtolower(str_replace(' ','-',$p['status']))?>"><?=e($p['status'])?></span></div><p><?=e($p['description'])?></p><p class="muted">Department: <?=e($p['department_name']?:'Unassigned')?></p><div class="project-meta"><div><label>Tickets</label><?=e((string)$p['ticket_count'])?></div><div><label>Created</label><?=e(date('M j, Y',strtotime($p['created_at'])))?></div></div><div class="card-actions"><a class="button button-dark" href="tickets.php?project=<?=$p['id']?>">Open tickets</a></div></article><?php endforeach; ?><?php if(!$projects): ?><div class="card empty">No projects are available in this view yet.</div><?php endif; ?></div>
<?php if($quickNotes): ?><div class="section-head"><h2>Your recent quick notes</h2></div><section class="quick-notes"><?php foreach($quickNotes as $note): ?><article class="quick-note"><?=nl2br(e($note['body']))?><time><?=e(date('M j, Y · H:i',strtotime($note['created_at'])))?></time></article><?php endforeach; ?></section><?php endif; ?>
<?php require __DIR__.'/includes/footer.php';
