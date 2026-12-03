<?php
declare(strict_types=1);
$pageTitle='Ticket discussion'; require_once __DIR__.'/includes/auth.php'; require_once __DIR__.'/includes/notifications.php'; require_auth();
$u=current_user();$ticketId=filter_var($_GET['id']??$_POST['ticket_id']??null,FILTER_VALIDATE_INT)?:0;$scope=team_user_ids($pdo,$u,true);
$s=$pdo->prepare('SELECT t.*,p.name project_name,p.company_id,u.full_name assignee FROM tickets t JOIN projects p ON p.id=t.project_id LEFT JOIN users u ON u.id=t.assigned_to WHERE t.id=? AND p.company_id=?');$s->execute([$ticketId,(int)$u['company_id']]);$ticket=$s->fetch();
if(!$ticket){http_response_code(404);exit('Ticket not found.');}
if(!is_manager()&&!in_array((int)$ticket['assigned_to'],$scope,true)){http_response_code(403);exit('Ticket is outside your permitted team.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$body=trim((string)($_POST['body']??''));
 if($body===''||mb_strlen($body)>4000){flash('error','Write a comment up to 4,000 characters.');}
 else{$pdo->beginTransaction();try{$s=$pdo->prepare('INSERT INTO ticket_comments(ticket_id,user_id,body) VALUES(?,?,?)');$s->execute([$ticketId,(int)$u['id'],$body]);ticket_activity($pdo,$ticketId,(int)$u['id'],'comment','Comment added');notify_ticket_watchers($pdo,$ticketId,(int)$u['company_id'],(int)$u['id'],'A ticket you follow has a new comment.');$pdo->commit();flash('success','Comment added.');}catch(Throwable $e){$pdo->rollBack();error_log('Ticket comment save failed: '.$e->getMessage());flash('error','The comment could not be saved.');}}
 header('Location: ticket.php?id='.$ticketId);exit;
}
$s=$pdo->prepare('SELECT c.*,u.full_name FROM ticket_comments c LEFT JOIN users u ON u.id=c.user_id WHERE c.ticket_id=? ORDER BY c.created_at DESC,c.id DESC');$s->execute([$ticketId]);$comments=$s->fetchAll();
$s=$pdo->prepare('SELECT a.*,u.full_name FROM ticket_activity a LEFT JOIN users u ON u.id=a.actor_user_id WHERE a.ticket_id=? ORDER BY a.created_at DESC,a.id DESC');$s->execute([$ticketId]);$activity=$s->fetchAll();
require __DIR__.'/includes/header.php';
?>
<p><a class="button button-light" href="tickets.php?project=<?=$ticket['project_id']?>">← Back to <?=$ticket['project_name']?'project tickets':'tickets'?></a></p>
<section class="card"><p class="eyebrow"><?=e($ticket['project_name'])?> · <?=e($ticket['status'])?></p><h2><?=e($ticket['title'])?></h2><p><?=nl2br(e($ticket['description']?:'No description provided.'))?></p><p class="muted">Assigned to <?=e($ticket['assignee']?:'Unassigned')?> · <?=e(ucfirst($ticket['priority']))?></p></section>
<div class="ticket-discussion-grid"><section class="card"><h2>Comments</h2><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="ticket_id" value="<?=$ticketId?>"><label for="ticketComment">Add a comment</label><textarea id="ticketComment" name="body" maxlength="4000" required></textarea><button class="button button-dark">Post comment</button></form><?php if(!$comments): ?><p class="muted">No comments yet.</p><?php endif; ?><?php foreach($comments as $c): ?><article class="ticket-comment"><strong><?=e($c['full_name']?:'Former employee')?></strong><time class="muted"><?=e(date('M j, Y · H:i',strtotime($c['created_at'])))?></time><p><?=nl2br(e($c['body']))?></p></article><?php endforeach; ?></section><section class="card"><h2>Activity</h2><?php foreach($activity as $a): ?><article class="ticket-event"><strong><?=e($a['event_text'])?></strong><p class="muted"><?=e($a['full_name']?:'System')?> · <?=e(date('M j, Y · H:i',strtotime($a['created_at'])))?></p></article><?php endforeach; ?></section></div>
<style>.ticket-discussion-grid{display:grid;grid-template-columns:1.5fr 1fr;gap:14px}.ticket-discussion-grid textarea{display:block;width:100%;min-height:100px;margin:7px 0 10px;padding:10px;border:1px solid var(--line);border-radius:8px;background:var(--surface);color:var(--ink);font:inherit}.ticket-comment,.ticket-event{padding:12px 0;border-bottom:1px solid var(--line)}.ticket-comment time{display:block;font-size:11px}.ticket-comment p{white-space:pre-wrap}.ticket-event p{margin:4px 0 0;font-size:11px}@media(max-width:750px){.ticket-discussion-grid{grid-template-columns:1fr}}</style>
<?php require __DIR__.'/includes/footer.php'; ?>
