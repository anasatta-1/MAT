<?php
$pageTitle = 'Team settings';
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/listing.php';
require_general_manager();
$u = current_user();
$company = (int)$u['company_id'];

$validSupervisor = static function (int $candidateId, int $userId = 0) use ($pdo, $company): ?int {
    if ($candidateId < 1) return null;
    $seen = [];
    $cursor = $candidateId;
    while ($cursor > 0) {
        if ($cursor === $userId || isset($seen[$cursor])) return null;
        $seen[$cursor] = true;
        $s = $pdo->prepare('SELECT supervisor_id FROM users WHERE id=? AND company_id=? AND role<>"admin"');
        $s->execute([$cursor, $company]);
        $next = $s->fetchColumn();
        if ($next === false) return null;
        $cursor = (int)$next;
    }
    return $candidateId;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'add_employee') {
            $code = strtolower(trim((string)($_POST['user_code'] ?? '')));
            $name = trim((string)($_POST['full_name'] ?? ''));
            $pin = trim((string)($_POST['pin'] ?? ''));
            $supervisor = (int)($_POST['supervisor_id'] ?? 0);
            $department = (int)($_POST['department_id'] ?? 0);
            $role = in_array($_POST['role'] ?? '', ['member','department_lead'], true) ? (string)$_POST['role'] : 'member';
            if (!preg_match('/^[a-z0-9._-]{2,50}$/', $code) || $name === '' || !pin_is_valid($pin)) {
                throw new RuntimeException('Enter a valid user code, name, and numeric PIN of 4–32 digits.');
            }
            if (!pin_is_unique($pdo, $pin)) throw new RuntimeException('That PIN is already assigned to an account.');
            $check = $pdo->prepare('SELECT 1 FROM users WHERE company_id=? AND user_code=?');
            $check->execute([$company, $code]);
            if ($check->fetchColumn()) throw new RuntimeException('That user code is already in use.');
            if ($supervisor && !$validSupervisor($supervisor)) throw new RuntimeException('Choose a valid supervisor without creating a reporting cycle.');
            if ($department) {
                $check = $pdo->prepare('SELECT 1 FROM departments WHERE id=? AND company_id=?');
                $check->execute([$department, $company]);
                if (!$check->fetchColumn()) throw new RuntimeException('Choose a valid department.');
            }
            if ($role === 'department_lead' && !$department) throw new RuntimeException('A department lead must belong to a department.');
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id) VALUES(?,?,?,?,?,?,?)');
            $insert->execute([$company, $code, $name, password_hash($pin, PASSWORD_DEFAULT), $role, $supervisor ?: null, $department ?: null]);
            $newId = (int)$pdo->lastInsertId();
            if ($role === 'department_lead') {
                $pdo->prepare('UPDATE users SET role="member" WHERE company_id=? AND department_id=? AND role="department_lead" AND id<>?')->execute([$company, $department, $newId]);
                $pdo->prepare('UPDATE departments SET lead_user_id=? WHERE id=? AND company_id=?')->execute([$newId, $department, $company]);
            }
            record_security_event($pdo, $company, (int)$u['id'], $newId, 'employee_created');
            $pdo->commit();
            flash('success', 'Employee added successfully.');
        } elseif ($action === 'update_employee') {
            $id = (int)($_POST['user_id'] ?? 0);
            $name = trim((string)($_POST['full_name'] ?? ''));
            $supervisor = (int)($_POST['supervisor_id'] ?? 0);
            $department = (int)($_POST['department_id'] ?? 0);
            $role = in_array($_POST['role'] ?? '', ['member','department_lead'], true) ? (string)$_POST['role'] : 'member';
            $pin = trim((string)($_POST['pin'] ?? ''));
            if ($name === '') throw new RuntimeException('Name is required.');
            $check = $pdo->prepare('SELECT id,role FROM users WHERE id=? AND company_id=? AND role NOT IN ("admin","general_manager")');
            $check->execute([$id, $company]);
            $existing = $check->fetch();
            if (!$existing) throw new RuntimeException('Employee not found.');
            if ($supervisor && !$validSupervisor($supervisor, $id)) throw new RuntimeException('Choose a valid supervisor without creating a reporting cycle.');
            if ($department) {
                $check = $pdo->prepare('SELECT 1 FROM departments WHERE id=? AND company_id=?');
                $check->execute([$department, $company]);
                if (!$check->fetchColumn()) throw new RuntimeException('Choose a valid department.');
            }
            if ($role === 'department_lead' && !$department) throw new RuntimeException('A department lead must belong to a department.');
            if ($pin !== '' && !pin_is_valid($pin)) throw new RuntimeException('PIN must contain 4–32 digits.');
            if ($pin !== '' && !pin_is_unique($pdo, $pin, $id)) throw new RuntimeException('That PIN is already assigned to an account.');

            $pdo->beginTransaction();
            $sql = 'UPDATE users SET full_name=?,supervisor_id=?,department_id=?,role=?';
            $values = [$name, $supervisor ?: null, $department ?: null, $role];
            if ($pin !== '') { $sql .= ',password_hash=?'; $values[] = password_hash($pin, PASSWORD_DEFAULT); }
            $sql .= ' WHERE id=? AND company_id=?';
            array_push($values, $id, $company);
            $pdo->prepare($sql)->execute($values);
            $pdo->prepare('UPDATE departments SET lead_user_id=NULL WHERE lead_user_id=?')->execute([$id]);
            if ($role === 'department_lead') {
                $pdo->prepare('UPDATE users SET role="member" WHERE company_id=? AND department_id=? AND role="department_lead" AND id<>?')->execute([$company, $department, $id]);
                $pdo->prepare('UPDATE departments SET lead_user_id=? WHERE id=? AND company_id=?')->execute([$id, $department, $company]);
            }
            record_security_event($pdo, $company, (int)$u['id'], $id, $pin !== '' ? 'employee_updated_pin_changed' : 'employee_updated');
            $pdo->commit();
            flash('success', 'Employee settings updated.');
        } elseif ($action === 'update_self_pin') {
            $pin = trim((string)($_POST['pin'] ?? ''));
            if (!pin_is_valid($pin)) throw new RuntimeException('PIN must contain 4–32 digits.');
            if (!pin_is_unique($pdo, $pin, (int)$u['id'])) throw new RuntimeException('That PIN is already assigned to an account.');
            $hash = password_hash($pin, PASSWORD_DEFAULT);
            $pdo->beginTransaction();
            $s = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=? AND company_id=? AND role="general_manager"');
            $s->execute([$hash, (int)$u['id'], $company]);
            if ($s->rowCount() !== 1) throw new RuntimeException('General Manager account not found.');
            record_security_event($pdo, $company, (int)$u['id'], (int)$u['id'], 'self_pin_changed');
            $pdo->commit();
            $_SESSION['user']['password_hash'] = $hash;
            flash('success', 'Your PIN was changed successfully.');
        } else {
            throw new RuntimeException('That team action is not available.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $e->getMessage());
    }
    header('Location: team.php');
    exit;
}

$employeeRange = listing_parse_date_range('created_from','created_to');
$employeeRange['recent'] = false;
$employeeSearch = trim((string)($_GET['q'] ?? ''));
$employeeRole = (string)($_GET['role'] ?? '');
if (!in_array($employeeRole, ['','department_lead','member'], true)) $employeeRole = '';
$employeeDepartment = max(0, (int)($_GET['department_id'] ?? 0));

$where = 'u.company_id=? AND u.role NOT IN ("admin","general_manager")';
$args = [$company];
if ($employeeSearch !== '') { $where .= ' AND (CONVERT(u.full_name USING utf8mb4) LIKE ? OR CONVERT(u.user_code USING utf8mb4) LIKE ?)'; array_push($args, '%'.$employeeSearch.'%', '%'.$employeeSearch.'%'); }
if ($employeeRole !== '') { $where .= ' AND u.role=?'; $args[] = $employeeRole; }
if ($employeeDepartment > 0) { $where .= ' AND u.department_id=?'; $args[] = $employeeDepartment; }
$where .= listing_date_sql('u.created_at', $employeeRange, $args);
$total = 0; $people = []; $page = listing_page_state(0, $_GET['employee_page'] ?? 1, 20);

    $s = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where"); $s->execute($args); $total = (int)$s->fetchColumn();
    $page = listing_page_state($total, $_GET['employee_page'] ?? 1, 20);
    $s = $pdo->prepare("SELECT u.id,u.user_code,u.full_name,u.email,u.role,u.supervisor_id,u.department_id,u.created_at,d.name department_name,s.full_name supervisor_name FROM users u LEFT JOIN departments d ON d.id=u.department_id LEFT JOIN users s ON s.id=u.supervisor_id WHERE $where ORDER BY u.created_at DESC,u.id DESC LIMIT {$page['page_size']} OFFSET {$page['offset']}");
    $s->execute($args); $people = $s->fetchAll();
$s = $pdo->prepare('SELECT id,full_name,role FROM users WHERE company_id=? AND role<>"admin" ORDER BY full_name'); $s->execute([$company]); $supervisors = $s->fetchAll();
$s = $pdo->prepare('SELECT id,name FROM departments WHERE company_id=? ORDER BY name'); $s->execute([$company]); $departments = $s->fetchAll();
require 'includes/header.php';
?>
<style>
.employee-modal{width:min(620px,calc(100% - 28px));max-width:none;max-height:calc(100dvh - 28px);overflow:auto;border:1px solid var(--line);border-radius:16px;padding:0;background:var(--surface,#fff);color:var(--ink,#1f2937);box-shadow:0 24px 70px #0f172a44}
.employee-modal::backdrop{background:#0f172a88}.employee-modal form{padding:24px}.employee-modal h2{margin:0 0 8px}.employee-modal .form-grid{margin-top:16px}.employee-modal .form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:20px}.employee-modal-header{display:flex;justify-content:space-between;align-items:start;gap:12px}.team-person-head{display:flex;justify-content:space-between;align-items:center;gap:12px}
</style>
<div class="section-head"><div><p class="eyebrow">Workspace administration</p><h2>People and reporting lines</h2><p class="muted">Create accounts, assign departments, and manage unique PINs.</p></div><button class="button button-red" type="button" id="openAddEmployee">＋ Add employee</button></div>
<section class="card self-pin-card"><h2>Change your General Manager PIN</h2><form method="post" class="team-edit"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_self_pin"><div class="field"><label for="selfPin">New PIN</label><input id="selfPin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4,32}" minlength="4" maxlength="32" autocomplete="new-password" required></div><button class="button button-dark" type="submit">Change my PIN</button></form></section>
<div class="team-layout"><section>
<div class="section-head compact"><h2>Employees</h2><span data-listing-region="directory"><?=listing_summary_html($page,$total)?></span></div>
<form method="get" class="card listing-filters" data-listing-form="directory">
<div class="field"><label for="employeeSearch">Search employees</label><input id="employeeSearch" name="q" value="<?=e($employeeSearch)?>" placeholder="Name or account code"></div>
<div class="field"><label for="employeeRole">Role</label><select id="employeeRole" name="role"><option value="">All roles</option><option value="department_lead" <?=$employeeRole==='department_lead'?'selected':''?>>Department lead</option><option value="member" <?=$employeeRole==='member'?'selected':''?>>Employee</option></select></div>
<div class="field"><label for="employeeDepartment">Department</label><select id="employeeDepartment" name="department_id"><option value="0">All departments</option><?php foreach($departments as $department): ?><option value="<?=$department['id']?>" <?=$employeeDepartment===(int)$department['id']?'selected':''?>><?=e($department['name'])?></option><?php endforeach; ?></select></div>
<div class="field"><label for="employeeDateFrom">Added from</label><input id="employeeDateFrom" type="date" name="created_from" value="<?=e($employeeRange['from'])?>"></div>
<div class="field"><label for="employeeDateTo">Added through</label><input id="employeeDateTo" type="date" name="created_to" value="<?=e($employeeRange['to'])?>"></div>
<div class="listing-filter-actions"><button class="button button-dark" type="submit">Search employees</button><a data-listing-reset class="button button-light" href="team.php">Clear</a></div><?php if($employeeRange['error']): ?><span class="muted" role="alert"><?=e($employeeRange['error'])?></span><?php endif; ?></form>
<div data-listing-region="directory"><div class="listing-controls"><?=listing_pagination_html($page,['q'=>$employeeSearch,'role'=>$employeeRole,'department_id'=>$employeeDepartment,'created_from'=>$employeeRange['from'],'created_to'=>$employeeRange['to']],'employee_page')?></div><div class="team-list">
<?php foreach($people as $person): ?><article class="card team-person"><div class="team-person-head"><div class="avatar"><?=e(strtoupper(substr($person['full_name'],0,1)))?></div><div><h3><?=e($person['full_name'])?></h3><span class="muted">@<?=e($person['user_code'])?> · <?=e(role_label($person['role']))?> · <?=e($person['department_name']?:'No department')?></span><small class="muted">Reports to <?=e($person['supervisor_name']?:'No supervisor')?></small></div><button class="button button-light" type="button" aria-label="Edit employee details" data-open-dialog="editEmployee<?=$person['id']?>">Edit</button></div>
<dialog class="employee-modal" id="editEmployee<?=$person['id']?>"><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_employee"><input type="hidden" name="user_id" value="<?=$person['id']?>"><div class="employee-modal-header"><div><h2>Edit <?=e($person['full_name'])?></h2><p class="muted">Update the account, department, reporting line, or PIN.</p></div><button class="button button-light" type="button" data-close-dialog>Close</button></div><div class="form-grid"><div class="field"><label for="personName<?=$person['id']?>">Name</label><input id="personName<?=$person['id']?>" name="full_name" value="<?=e($person['full_name'])?>" required></div><div class="field"><label for="personRole<?=$person['id']?>">Role</label><select id="personRole<?=$person['id']?>" name="role"><option value="member" <?=$person['role']==='member'?'selected':''?>>Employee</option><option value="department_lead" <?=$person['role']==='department_lead'?'selected':''?>>Department lead</option></select></div><div class="field"><label for="personDept<?=$person['id']?>">Department</label><select id="personDept<?=$person['id']?>" name="department_id"><option value="0">No department</option><?php foreach($departments as $department): ?><option value="<?=$department['id']?>" <?=((int)$person['department_id']===(int)$department['id'])?'selected':''?>><?=e($department['name'])?></option><?php endforeach; ?></select></div><div class="field"><label for="personSupervisor<?=$person['id']?>">Supervisor</label><select id="personSupervisor<?=$person['id']?>" name="supervisor_id"><option value="0">No supervisor</option><?php foreach($supervisors as $candidate): if((int)$candidate['id']===(int)$person['id'])continue; ?><option value="<?=$candidate['id']?>" <?=((int)$person['supervisor_id']===(int)$candidate['id'])?'selected':''?>><?=e($candidate['full_name'])?> (<?=e(role_label($candidate['role']))?>)</option><?php endforeach; ?></select></div><div class="field full"><label for="personPin<?=$person['id']?>">New PIN <span class="muted">(leave blank to keep the current PIN)</span></label><input id="personPin<?=$person['id']?>" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4,32}" minlength="4" maxlength="32" autocomplete="new-password"></div></div><div class="form-actions"><button class="button button-light" type="button" data-close-dialog>Cancel</button><button class="button button-dark" type="submit">Save changes</button></div></form></dialog></article><?php endforeach; ?>
<?php if(!$people): ?><div class="card empty">No employees match these filters.</div><?php endif; ?></div><?=listing_pagination_html($page,['q'=>$employeeSearch,'role'=>$employeeRole,'department_id'=>$employeeDepartment,'created_from'=>$employeeRange['from'],'created_to'=>$employeeRange['to']],'employee_page')?></div>
</section></div>
<dialog class="employee-modal" id="addEmployeeDialog"><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_employee"><div class="employee-modal-header"><div><h2>Add employee</h2><p class="muted">Create an employee account and choose the reporting line.</p></div><button class="button button-light" type="button" data-close-dialog>Close</button></div><div class="form-grid"><div class="field"><label for="newEmployeeName">Full name</label><input id="newEmployeeName" name="full_name" autocomplete="off" required></div><div class="field"><label for="newEmployeeCode">Account code</label><input id="newEmployeeCode" name="user_code" placeholder="e.g. alex" autocomplete="off" required></div><div class="field"><label for="newEmployeePin">PIN</label><input id="newEmployeePin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4,32}" minlength="4" maxlength="32" autocomplete="new-password" required></div><div class="field"><label for="newEmployeeRole">Role</label><select id="newEmployeeRole" name="role"><option value="member">Employee</option><option value="department_lead">Department lead</option></select></div><div class="field"><label for="newEmployeeDepartment">Department</label><select id="newEmployeeDepartment" name="department_id"><option value="0">No department</option><?php foreach($departments as $department): ?><option value="<?=$department['id']?>"><?=e($department['name'])?></option><?php endforeach; ?></select></div><div class="field"><label for="newEmployeeSupervisor">Supervisor</label><select id="newEmployeeSupervisor" name="supervisor_id"><option value="0">No supervisor</option><?php foreach($supervisors as $candidate): ?><option value="<?=$candidate['id']?>"><?=e($candidate['full_name'])?> (<?=e(role_label($candidate['role']))?>)</option><?php endforeach; ?></select></div></div><div class="form-actions"><button class="button button-light" type="button" data-close-dialog>Cancel</button><button class="button button-red" type="submit">Create employee</button></div></form></dialog>
<script>(()=>{const add=document.getElementById('addEmployeeDialog');document.getElementById('openAddEmployee')?.addEventListener('click',()=>add.showModal());document.addEventListener('click', event => { const open = event.target.closest('[data-open-dialog]'); const close = event.target.closest('[data-close-dialog]'); if (open) document.getElementById(open.dataset.openDialog)?.showModal(); if (close) close.closest('dialog')?.close(); });})();</script>
<?php require 'includes/footer.php';