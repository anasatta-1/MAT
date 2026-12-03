<?php
declare(strict_types=1);
$pageTitle='Notifications';
require_once __DIR__.'/includes/auth.php'; require_auth(); require_once __DIR__.'/includes/notifications.php';
$u=current_user();$company=(int)$u['company_id'];$uid=(int)$u['id'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(($_POST['action']??'')==='read_all'){$s=$pdo->prepare('UPDATE user_notifications SET is_read=1 WHERE company_id=? AND user_id=?');$s->execute([$company,$uid]);}
    elseif(($_POST['action']??'')==='read'){$s=$pdo->prepare('UPDATE user_notifications SET is_read=1 WHERE id=? AND company_id=? AND user_id=?');$s->execute([(int)($_POST['id']??0),$company,$uid]);}
    header('Location: notifications.php');exit;
}
$s=$pdo->prepare('SELECT * FROM user_notifications WHERE company_id=? AND user_id=? ORDER BY created_at DESC,id DESC LIMIT 100');$s->execute([$company,$uid]);$rows=$s->fetchAll();
require __DIR__.'/includes/header.php';
?>
<div class="section-head"><div><h2>Recent updates</h2><p class="muted">Assignments and activity that need your attention.</p></div><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="read_all"><button class="button button-light">Mark all read</button></form></div>
<section class="card notification-list"><?php if(!$rows): ?><div class="empty">You’re all caught up.</div><?php else: foreach($rows as $n): ?><article class="notification-row <?=$n['is_read']?'read':'unread'?>"><div><strong><?=e($n['message'])?></strong><time class="muted"><?=e(date('M j, Y · H:i',strtotime($n['created_at'])))?></time><?php if($n['entity_type']==='ticket'): ?><p><a href="ticket.php?id=<?=(int)$n['entity_id']?>">Open ticket</a></p><?php elseif($n['entity_type']==='conversation'): ?><p><a href="chat.php?c=<?=(int)$n['entity_id']?>">Open chat</a></p><?php elseif($n['entity_type']==='assistant_report'): ?><p><a href="assistant.php?conversation=<?=(int)$n['entity_id']?>">فتح تقرير مدار / Open Madar report</a></p><?php endif; ?></div><?php if(!$n['is_read']): ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?=$n['id']?>"><button class="button button-light">Mark read</button></form><?php endif; ?></article><?php endforeach; endif; ?></section>
<style>.notification-list{padding:0}.notification-row{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;padding:15px 18px;border-bottom:1px solid var(--line)}.notification-row:last-child{border-bottom:0}.notification-row.unread{border-inline-start:4px solid var(--accent);background:var(--accent-soft)}.notification-row time{display:block;font-size:11px;margin-top:4px}.notification-row p{margin:5px 0 0}</style>
<?php require __DIR__.'/includes/footer.php'; ?>
