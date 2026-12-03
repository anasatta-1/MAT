<?php
declare(strict_types=1);
$pageTitle = 'Chats';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notifications.php';
require_auth();
$me = current_user();
$companyId = (int)$me['company_id'];
$meId = (int)$me['id'];
$chatDir = __DIR__ . '/uploads/chat';
$chatTeamIds=team_user_ids($pdo,$me,true);
$chatProjects=[];
if(is_manager()){$q=$pdo->prepare('SELECT id,name FROM projects WHERE company_id=? ORDER BY name');$q->execute([$companyId]);$chatProjects=$q->fetchAll();}
elseif($chatTeamIds){$in=team_placeholders($chatTeamIds);$q=$pdo->prepare("SELECT DISTINCT p.id,p.name FROM projects p LEFT JOIN project_members pm ON pm.project_id=p.id LEFT JOIN tickets t ON t.project_id=p.id WHERE p.company_id=? AND (p.department_id=? OR pm.user_id IN ($in) OR t.assigned_to IN ($in)) ORDER BY p.name");$q->execute(array_merge([$companyId,(int)($me['department_id']??0)],$chatTeamIds,$chatTeamIds));$chatProjects=$q->fetchAll();}
$chatAssignees=[];
if(is_manager()){$q=$pdo->prepare('SELECT id,full_name FROM users WHERE company_id=? AND role<>? ORDER BY full_name');$q->execute([$companyId,'admin']);$chatAssignees=$q->fetchAll();}
elseif($chatTeamIds){$in=team_placeholders($chatTeamIds);$q=$pdo->prepare("SELECT id,full_name FROM users WHERE company_id=? AND role<>? AND id IN ($in) ORDER BY full_name");$q->execute(array_merge([$companyId,'admin'],$chatTeamIds));$chatAssignees=$q->fetchAll();}

function chat_redirect(string $query = ''): never {
    header('Location: chat.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}
function chat_require_participant(PDO $pdo, int $conversationId, int $companyId, int $userId): array {
    $stmt = $pdo->prepare('SELECT * FROM chat_conversations WHERE id=? AND company_id=? AND (user_one_id=? OR user_two_id=?) LIMIT 1');
    $stmt->execute([$conversationId, $companyId, $userId, $userId]);
    $row = $stmt->fetch();
    if (!$row) { http_response_code(404); exit('Chat not found.'); }
    return $row;
}
function chat_upload_signature(string $path, string $extension, string $mime): bool {
    $head = @file_get_contents($path, false, null, 0, 16);
    if (!is_string($head)) return false;
    if (in_array($extension, ['webm','ogg','mp3','wav','m4a'], true)) {
        if ($extension === 'webm') return str_starts_with($head, "\x1A\x45\xDF\xA3") || str_contains($mime, 'webm');
        if ($extension === 'ogg') return str_starts_with($head, 'OggS');
        if ($extension === 'wav') return strlen($head) >= 12 && substr($head,0,4)==='RIFF' && substr($head,8,4)==='WAVE';
        if ($extension === 'mp3') return str_starts_with($head,'ID3') || (strlen($head)>=2 && ord($head[0])===255 && (ord($head[1])&224)===224);
        if ($extension === 'm4a') return strlen($head)>=8 && substr($head,4,4)==='ftyp';
    }
    return true;
}

if (!is_dir($chatDir) && !@mkdir($chatDir, 0755, true) && !is_dir($chatDir)) {
    http_response_code(500);
    exit('Chat file storage is unavailable.');
}

if (isset($_GET['file'])) {
    $fileId = filter_var($_GET['file'], FILTER_VALIDATE_INT) ?: 0;
    $stmt = $pdo->prepare('SELECT m.* FROM chat_messages m JOIN chat_conversations c ON c.id=m.conversation_id WHERE m.id=? AND c.company_id=? AND (c.user_one_id=? OR c.user_two_id=?) AND m.message_type IN (\'voice\',\'document\') LIMIT 1');
    $stmt->execute([$fileId, $companyId, $meId, $meId]);
    $file = $stmt->fetch();
    if (!$file) { http_response_code(404); exit('File not found.'); }
    $key = basename((string)$file['file_key']);
    $root = realpath($chatDir);
    $path = realpath($chatDir . DIRECTORY_SEPARATOR . $key);
    if (!$root || !$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) { http_response_code(404); exit('File not found.'); }
    $voice = $file['message_type'] === 'voice';
    $original = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$file['original_filename']) ?: ($voice ? 'voice-message' : 'attachment');
    header('Content-Type: ' . (string)$file['mime_type']);
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: ' . ($voice ? 'inline' : 'attachment') . '; filename="' . $original . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$selectedId = filter_var($_GET['c'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$search = trim((string)($_GET['q'] ?? ''));
$searchResults = [];
if ($search !== '') {
    $stmt = $pdo->prepare('SELECT id,full_name,role FROM users WHERE company_id=? AND id<>? AND role<>\'admin\' AND full_name LIKE ? ORDER BY full_name LIMIT 20');
    $stmt->execute([$companyId, $meId, '%' . mb_substr($search,0,100) . '%']);
    $searchResults = $stmt->fetchAll();
}
if (($_GET['ajax'] ?? '') === 'employee_search') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $results = array_map(static fn(array $person): array => ['id'=>(int)$person['id'],'full_name'=>$person['full_name'],'role'=>role_label((string)$person['role'])], $searchResults);
    echo json_encode($results, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'start') {
            $targetId = filter_var($_POST['target_user_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $stmt = $pdo->prepare('SELECT id FROM users WHERE id=? AND company_id=? AND id<>? AND role<>\'admin\' LIMIT 1');
            $stmt->execute([$targetId, $companyId, $meId]);
            if (!$stmt->fetchColumn()) throw new RuntimeException('That employee is not available for chat.');
            $one = min($meId, $targetId); $two = max($meId, $targetId);
            $stmt = $pdo->prepare('INSERT INTO chat_conversations(company_id,user_one_id,user_two_id,last_message_at) VALUES(?,?,?,NULL) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $stmt->execute([$companyId, $one, $two]);
            $conversationId = (int)$pdo->lastInsertId();
            if ($conversationId < 1) {
                $stmt = $pdo->prepare('SELECT id FROM chat_conversations WHERE company_id=? AND user_one_id=? AND user_two_id=?');
                $stmt->execute([$companyId,$one,$two]); $conversationId=(int)$stmt->fetchColumn();
            }
            chat_redirect('c=' . $conversationId);
        }

        if($action==='create_ticket_from_chat'){
            $conversationId=(int)($_POST['conversation_id']??0);chat_require_participant($pdo,$conversationId,$companyId,$meId);
            $messageId=(int)($_POST['message_id']??0);$projectId=(int)($_POST['project_id']??0);
            $q=$pdo->prepare("SELECT m.body,u.full_name FROM chat_messages m JOIN users u ON u.id=m.sender_user_id WHERE m.id=? AND m.conversation_id=? AND m.message_type='text'");$q->execute([$messageId,$conversationId]);$source=$q->fetch();if(!$source)throw new RuntimeException('That message is unavailable.');
            $projectSql='SELECT id FROM projects WHERE id=? AND company_id=?';$projectArgs=[$projectId,$companyId];
            if(!is_manager()){$in=team_placeholders($chatTeamIds);$projectSql.=" AND (department_id=? OR EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=projects.id AND pm.user_id IN ($in)) OR EXISTS(SELECT 1 FROM tickets t WHERE t.project_id=projects.id AND t.assigned_to IN ($in)))";$projectArgs=array_merge($projectArgs,[(int)($me['department_id']??0)],$chatTeamIds,$chatTeamIds);}
            $q=$pdo->prepare($projectSql);$q->execute($projectArgs);if(!$q->fetchColumn())throw new RuntimeException('Choose a project in your permitted workspace.');
            $assignee=(int)($_POST['assigned_to']??0);$assigneeSql='SELECT id FROM users WHERE id=? AND company_id=? AND role<>?';$assigneeArgs=[$assignee,$companyId,'admin'];if(!is_manager()){$assigneeSql.=' AND id IN ('.team_placeholders($chatTeamIds).')';$assigneeArgs=array_merge($assigneeArgs,$chatTeamIds);}$q=$pdo->prepare($assigneeSql);$q->execute($assigneeArgs);if(!$q->fetchColumn())throw new RuntimeException('Choose an employee in your permitted team.');
            $title=mb_substr(trim(preg_replace('/\\s+/u',' ',$source['body'])),0,190);if($title==='')$title='Follow up from chat';$description='From a chat message by '.$source['full_name']."\n\n".$source['body'];
            $pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO tickets(project_id,title,description,priority,assigned_to,created_by) VALUES(?,?,?,\'normal\',?,?)');$q->execute([$projectId,$title,$description,$assignee,$meId]);$newTicket=(int)$pdo->lastInsertId();ticket_activity($pdo,$newTicket,$meId,'created','Created from a chat message');notify_user($pdo,$companyId,$assignee,$meId,'ticket_assigned','ticket',$newTicket,'You were assigned a ticket from chat.');$pdo->commit();flash('success','Chat message added as a ticket.');chat_redirect('c='.$conversationId);
        }
        if (!in_array($action, ['send_text','send_file'], true)) throw new RuntimeException('That chat action is not available.');
        $conversationId = filter_var($_POST['conversation_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        chat_require_participant($pdo, $conversationId, $companyId, $meId);
        $type = $action === 'send_text' ? 'text' : (string)($_POST['message_type'] ?? '');
        if ($type === 'text') {
            $body = trim((string)($_POST['body'] ?? ''));
            if ($body === '' || mb_strlen($body) > 10000) throw new RuntimeException('Enter a message up to 10,000 characters.');
            $stmt = $pdo->prepare('INSERT INTO chat_messages(conversation_id,sender_user_id,message_type,body) VALUES(?,?,\'text\',?)');
            $stmt->execute([$conversationId,$meId,$body]);
        } else {
            if (!in_array($type,['voice','document'],true)) throw new RuntimeException('Choose a voice message or document.');
            $upload = $_FILES['attachment'] ?? null;
            if (!$upload || !isset($upload['error']) || $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) throw new RuntimeException('Choose a valid file to send.');
            $maxBytes = $type === 'voice' ? 15 * 1024 * 1024 : 20 * 1024 * 1024;
            if ((int)$upload['size'] < 1 || (int)$upload['size'] > $maxBytes) throw new RuntimeException($type === 'voice' ? 'Voice messages must be 15 MB or smaller.' : 'Documents must be 20 MB or smaller.');
            $original = basename(str_replace('\\','/',(string)$upload['name']));
            $extension = strtolower(pathinfo($original,PATHINFO_EXTENSION));
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($upload['tmp_name']);
            if ($type === 'voice') {
                $allowed = ['webm'=>['audio/webm','video/webm','application/octet-stream'],'ogg'=>['audio/ogg','application/ogg','application/octet-stream'],'mp3'=>['audio/mpeg','audio/mp3','application/octet-stream'],'wav'=>['audio/wav','audio/x-wav','audio/vnd.wave','application/octet-stream'],'m4a'=>['audio/mp4','audio/x-m4a','application/octet-stream']];
                if (!isset($allowed[$extension]) || !in_array($mime,$allowed[$extension],true) || !chat_upload_signature($upload['tmp_name'],$extension,$mime)) throw new RuntimeException('Voice messages must be valid WAV, WebM, OGG, MP3, or M4A audio.');
            } else {
                $allowed = ['pdf'=>['application/pdf'],'txt'=>['text/plain'],'csv'=>['text/plain','text/csv','application/csv','application/vnd.ms-excel'],'doc'=>['application/msword','application/x-ole-storage'],'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip'],'xls'=>['application/vnd.ms-excel','application/x-ole-storage'],'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip'],'ppt'=>['application/vnd.ms-powerpoint','application/x-ole-storage'],'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation','application/zip'],'odt'=>['application/vnd.oasis.opendocument.text','application/zip'],'ods'=>['application/vnd.oasis.opendocument.spreadsheet','application/zip'],'odp'=>['application/vnd.oasis.opendocument.presentation','application/zip']];
                if (!isset($allowed[$extension]) || !in_array($mime,$allowed[$extension],true)) throw new RuntimeException('Choose a supported document: PDF, Office, OpenDocument, TXT, or CSV.');
            }
            if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/', $original)) $original = 'attachment.' . $extension;
            $fileKey = bin2hex(random_bytes(24)) . '.' . $extension;
            $destination = $chatDir . DIRECTORY_SEPARATOR . $fileKey;
            if (!move_uploaded_file($upload['tmp_name'],$destination)) throw new RuntimeException('The file could not be saved.');
            try {
                $stmt = $pdo->prepare('INSERT INTO chat_messages(conversation_id,sender_user_id,message_type,file_key,original_filename,mime_type,file_size) VALUES(?,?,?,?,?,?,?)');
                $stmt->execute([$conversationId,$meId,$type,$fileKey,mb_substr($original,0,255),$mime,(int)$upload['size']]);
            } catch (Throwable $e) { @unlink($destination); throw $e; }
        }
        $stmt = $pdo->prepare('UPDATE chat_conversations SET last_message_at=CURRENT_TIMESTAMP WHERE id=? AND company_id=?');
        $stmt->execute([$conversationId,$companyId]);
        $peerStmt=$pdo->prepare('SELECT CASE WHEN user_one_id=? THEN user_two_id ELSE user_one_id END FROM chat_conversations WHERE id=? AND company_id=?');$peerStmt->execute([$meId,$conversationId,$companyId]);$peerId=(int)$peerStmt->fetchColumn();notify_user($pdo,$companyId,$peerId,$meId,'chat_message','conversation',$conversationId,'You have a new message in Matt Carbon chat.');
        chat_redirect('c=' . $conversationId);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['flash'] = ['error',$e->getMessage()];
        $redirectConversation = (int)($_POST['conversation_id'] ?? 0);
        chat_redirect($redirectConversation > 0 ? 'c=' . $redirectConversation : '');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Matt Carbon chat request failed: ' . $e->getMessage());
        $_SESSION['flash'] = ['error','The chat message could not be sent. Please try again.'];
        $redirectConversation = (int)($_POST['conversation_id'] ?? 0);
        chat_redirect($redirectConversation > 0 ? 'c=' . $redirectConversation : '');
    }
}

$conversationListStmt = $pdo->prepare('SELECT c.id,c.last_message_at,peer.id peer_id,peer.full_name peer_name,peer.role peer_role,(SELECT CASE WHEN m.message_type=\'text\' THEN m.body WHEN m.message_type=\'voice\' THEN \'Voice message\' ELSE \'Document\' END FROM chat_messages m WHERE m.conversation_id=c.id ORDER BY m.id DESC LIMIT 1) last_message FROM chat_conversations c JOIN users peer ON peer.id=CASE WHEN c.user_one_id=? THEN c.user_two_id ELSE c.user_one_id END WHERE c.company_id=? AND (c.user_one_id=? OR c.user_two_id=?) ORDER BY COALESCE(c.last_message_at,c.created_at) DESC,c.id DESC');
$conversationListStmt->execute([$meId,$companyId,$meId,$meId]);
$conversations = $conversationListStmt->fetchAll();
$conversation = null; $messages = []; $messageCount = 0; $offset = max(0,min(100000,(int)($_GET['offset'] ?? 0)));
if ($selectedId > 0) {
    $conversation = chat_require_participant($pdo,$selectedId,$companyId,$meId);
    $peerId = (int)($conversation['user_one_id']===$meId ? $conversation['user_two_id'] : $conversation['user_one_id']);
    $stmt = $pdo->prepare('SELECT id,full_name,role FROM users WHERE id=? AND company_id=? LIMIT 1');
    $stmt->execute([$peerId,$companyId]); $peer = $stmt->fetch();
    if (!$peer) { http_response_code(404); exit('Employee not found.'); }
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM chat_messages WHERE conversation_id=?');
    $countStmt->execute([$selectedId]); $messageCount=(int)$countStmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT m.*,u.full_name sender_name FROM chat_messages m JOIN users u ON u.id=m.sender_user_id WHERE m.conversation_id=? ORDER BY m.id DESC LIMIT 50 OFFSET ' . $offset);
    $stmt->execute([$selectedId]); $messages=array_reverse($stmt->fetchAll());
}
require __DIR__ . '/includes/header.php';
?>
<style>
.chat-layout{display:grid;grid-template-columns:minmax(250px,320px) minmax(0,1fr);gap:16px;min-height:62vh}
.chat-panel{min-width:0;padding:0;overflow:hidden}.chat-panel-head{padding:18px 18px 13px;border-bottom:1px solid var(--line)}.chat-panel-head h2,.chat-room-head h2{margin:0;font-size:16px}.chat-panel-head p,.chat-room-head p{margin:4px 0 0}.chat-search{display:flex;gap:7px;margin-top:12px}.chat-search input{min-width:0;flex:1;border:1px solid var(--line);border-radius:6px;padding:10px;font:inherit}.chat-search button{white-space:nowrap}
.chat-search-results{padding:8px 12px;border-bottom:1px solid var(--line);background:var(--sand,#f8fafc)}.chat-search-results h3{margin:4px 5px 8px;font-size:11px;color:var(--muted)}.chat-person-result{width:100%;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 8px;border:0;border-radius:7px;background:transparent;color:var(--ink);text-align:left;font:inherit;cursor:pointer}.chat-person-result:hover,.chat-person-result:focus-visible{background:var(--surface,#fff);outline:2px solid var(--focus,#19734a)}.chat-person-result small{display:block;color:var(--muted);font-size:11px}
.chat-list{max-height:56vh;overflow:auto}.chat-list-item{display:flex;align-items:center;gap:11px;padding:13px 16px;border-bottom:1px solid var(--line);color:var(--ink);text-decoration:none}.chat-list-item:hover,.chat-list-item.active{background:var(--sand,#f8fafc)}.chat-avatar{display:grid;place-items:center;flex:0 0 38px;width:38px;height:38px;border-radius:50%;background:#fee2e2;color:#991b1b;font-weight:700}.chat-list-copy{min-width:0;flex:1}.chat-list-copy strong,.chat-list-copy span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.chat-list-copy strong{font-size:13px}.chat-list-copy span{color:var(--muted);font-size:11px;margin-top:2px}.chat-list time{align-self:flex-start;color:var(--muted);font-size:10px;white-space:nowrap}
.chat-room{display:flex;flex-direction:column;min-height:62vh}.chat-room-head{display:flex;align-items:center;gap:11px;padding:15px 18px;border-bottom:1px solid var(--line)}.chat-back{display:none}.chat-messages{display:flex;flex:1;flex-direction:column;gap:10px;min-height:300px;max-height:56vh;overflow:auto;padding:16px;background:var(--bg)}.chat-history{align-self:center}.chat-message{max-width:min(78%,620px);padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--surface,#fff);overflow-wrap:anywhere}.chat-message.mine{align-self:flex-end;background:#fff1f2;border-color:#fecdd3}.chat-message.theirs{align-self:flex-start}.chat-message p{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;font-size:13px}.chat-message-meta{display:flex;gap:9px;justify-content:flex-end;color:var(--muted);font-size:10px;margin-top:5px}.chat-attachment{display:flex;align-items:center;gap:10px;color:var(--ink);text-decoration:none;font-size:12px;font-weight:600}.chat-attachment:hover{text-decoration:underline}.chat-attachment-icon{display:grid;place-items:center;width:34px;height:34px;border-radius:8px;background:var(--sand,#f8fafc);font-size:17px}.chat-voice{display:block;width:min(280px,65vw);height:40px}.chat-compose{padding:12px 15px;border-top:1px solid var(--line);background:var(--surface,#fff)}.chat-text-form{display:flex;align-items:flex-end;gap:9px}.chat-text-form textarea{min-height:46px;max-height:150px;resize:vertical;flex:1;border:1px solid var(--line);border-radius:8px;padding:11px 12px;font:inherit}.chat-send-tools{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:9px}.chat-file-forms{display:flex;gap:8px;flex-wrap:wrap}.chat-file-form{display:flex;align-items:center;gap:7px}.chat-file-form input[type=file]{max-width:190px;font-size:11px}.chat-recorder-status{font-size:11px;color:var(--muted)}.chat-empty{display:grid;place-items:center;flex:1;min-height:300px;padding:30px;text-align:center}.chat-empty h2{margin:0 0 6px;font-size:18px}.chat-empty p{max-width:340px;margin:0;color:var(--muted);font-size:13px}
@media(max-width:850px){.chat-layout{grid-template-columns:260px minmax(0,1fr)}}@media(max-width:700px){.chat-layout{grid-template-columns:1fr;min-height:0}.chat-room{min-height:70vh}.chat-layout.has-conversation .chat-directory{display:none}.chat-layout:not(.has-conversation) .chat-room-panel{display:none}.chat-back{display:inline-flex}.chat-messages{max-height:none;min-height:50vh}.chat-file-form{flex-wrap:wrap}.chat-file-form input[type=file]{max-width:150px}.chat-text-form{align-items:stretch;flex-direction:column}.chat-text-form .button{align-self:flex-end}}
.chat-ticket-open{display:inline-flex;min-height:32px;margin-top:8px;padding:6px 10px;border:1px solid var(--line);border-radius:7px;background:transparent;color:var(--ink);font:inherit;font-size:11px;font-weight:600;cursor:pointer}.chat-ticket-open:hover{border-color:var(--accent);color:var(--accent)}.chat-ticket-open:disabled{opacity:.55;cursor:not-allowed}.chat-ticket-preview{max-height:110px;overflow:auto;margin:0;padding:10px 12px;border-inline-start:3px solid var(--accent);border-radius:6px;background:var(--bg);color:var(--muted);white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px}
</style>
<div class="section-head" style="margin-top:0"><div><h2>Employee chats</h2><p class="muted">Private one-to-one messages with people in Matt Carbon.</p></div></div>
<div class="chat-layout <?=$conversation ? 'has-conversation' : ''?>">
  <aside class="card chat-panel chat-directory" aria-label="Your chats and employee search">
    <div class="chat-panel-head"><h2>Your chats</h2><p class="muted">Open a conversation or find an employee.</p>
      <form class="chat-search" action="chat.php" method="get" id="chatEmployeeSearch"><label for="employeeSearch" class="sr-only">Search employees by name</label><input id="employeeSearch" type="search" name="q" value="<?=e($search)?>" placeholder="Search employee name" autocomplete="off"><button class="button button-dark" type="submit">Search</button></form>
    </div>
    <div id="chatSearchResults" class="chat-search-results" aria-live="polite" <?=$search===''?'hidden':''?>><?php if($search!==''): ?><h3>Employees matching “<?=e($search)?>”</h3>
      <?php if(!$searchResults): ?><p class="muted" style="padding:0 5px">No employees found.</p><?php endif; ?>
      <?php foreach($searchResults as $person): ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="start"><input type="hidden" name="target_user_id" value="<?=$person['id']?>"><button class="chat-person-result" type="submit"><span><strong><?=e($person['full_name'])?></strong><small><?=e(role_label((string)$person['role']))?></small></span><span aria-hidden="true">›</span></button></form><?php endforeach; ?>
    <?php endif; ?></div>
    <div class="chat-list" aria-label="Previous conversations">
      <?php if(!$conversations): ?><div class="empty" style="margin:14px">No chats yet. Search for an employee to start one.</div><?php endif; ?>
      <?php foreach($conversations as $item): ?><a class="chat-list-item <?=$selectedId===(int)$item['id']?'active':''?>" href="chat.php?c=<?=$item['id']?>" <?=$selectedId===(int)$item['id']?'aria-current="page"':''?>><span class="chat-avatar" aria-hidden="true"><?=e(mb_strtoupper(mb_substr($item['peer_name'],0,1)))?></span><span class="chat-list-copy"><strong><?=e($item['peer_name'])?></strong><span><?=e($item['last_message']?:role_label((string)$item['peer_role']))?></span></span><?php if($item['last_message_at']): ?><time><?=e(date('M j',strtotime($item['last_message_at'])))?></time><?php endif; ?></a><?php endforeach; ?>
    </div>
  </aside>
  <section class="card chat-panel chat-room-panel" aria-label="Chat conversation">
    <?php if(!$conversation): ?><div class="chat-empty"><div><h2>Your messages, in one place</h2><p>Choose a previous chat, or search for an employee’s name to start a private conversation. Voice messages and documents stay within the chat and do not appear in the audio archive.</p></div></div>
    <?php else: ?><div class="chat-room"><header class="chat-room-head"><a class="button button-light chat-back" href="chat.php">Back</a><span class="chat-avatar" aria-hidden="true"><?=e(mb_strtoupper(mb_substr($peer['full_name'],0,1)))?></span><div><h2><?=e($peer['full_name'])?></h2><p class="muted"><?=e(role_label((string)$peer['role']))?> · Private chat</p></div></header>
      <div class="chat-messages" id="chatMessages" aria-live="polite">
        <?php if($messageCount>$offset+50): ?><a class="button button-light chat-history" href="chat.php?c=<?=$selectedId?>&amp;offset=<?=min(100000,$offset+50)?>">Load earlier messages</a><?php endif; ?>
        <?php if($offset>0): ?><a class="chat-history muted" href="chat.php?c=<?=$selectedId?>">Back to latest messages</a><?php endif; ?>
        <?php if(!$messages): ?><div class="empty">No messages yet. Say hello to start the conversation.</div><?php endif; ?>
        <?php foreach($messages as $message): $mine=(int)$message['sender_user_id']===$meId; ?><article class="chat-message <?=$mine?'mine':'theirs'?>"><div>
          <?php if($message['message_type']==='text'): ?><p><?=nl2br(e($message['body']))?></p><button type="button" class="chat-ticket-open" data-message-id="<?=$message['id']?>" data-message-preview="<?=e(mb_substr($message['body'],0,220))?>" <?=$chatProjects?'':'disabled title="No available projects"'?>>Turn into a ticket</button>
          <?php elseif($message['message_type']==='voice'): ?><audio class="chat-voice" controls preload="none" src="chat.php?file=<?=$message['id']?>" aria-label="Voice message from <?=e($message['sender_name'])?>"></audio>
          <?php else: ?><a class="chat-attachment" href="chat.php?file=<?=$message['id']?>"><span class="chat-attachment-icon" aria-hidden="true">▤</span><span><?=e($message['original_filename'])?><small style="display:block;color:var(--muted);font-weight:400"><?=number_format(((int)$message['file_size'])/1024,0)?> KB · Download</small></span></a><?php endif; ?>
          </div><div class="chat-message-meta"><span><?=$mine?'You':e($message['sender_name'])?></span><time datetime="<?=e(date(DATE_ATOM,strtotime($message['created_at'])))?>"><?=e(date('M j, H:i',strtotime($message['created_at'])))?></time></div></article><?php endforeach; ?>
      </div>
      <div class="chat-compose">
        <form method="post" class="chat-text-form"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="send_text"><input type="hidden" name="conversation_id" value="<?=$selectedId?>"><label for="chatMessage" class="sr-only">Write a message</label><textarea id="chatMessage" name="body" maxlength="10000" placeholder="Write a message…" required></textarea><button class="button button-red" type="submit">Send</button></form>
        <div class="chat-send-tools"><div class="chat-file-forms">
          <form method="post" enctype="multipart/form-data" class="chat-file-form"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="send_file"><input type="hidden" name="message_type" value="document"><input type="hidden" name="conversation_id" value="<?=$selectedId?>"><label class="sr-only" for="chatDocument">Choose a document</label><input id="chatDocument" type="file" name="attachment" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.txt,.csv" required><button class="button button-light" type="submit">Send document</button></form>
          <form method="post" enctype="multipart/form-data" class="chat-file-form" id="voiceForm"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="send_file"><input type="hidden" name="message_type" value="voice"><input type="hidden" name="conversation_id" value="<?=$selectedId?>"><label class="sr-only" for="chatVoiceFile">Choose or record a voice message</label><input id="chatVoiceFile" type="file" name="attachment" accept="audio/wav,audio/webm,audio/ogg,audio/mpeg,audio/mp4,.wav,.webm,.ogg,.mp3,.m4a" required><button class="button button-light" type="button" id="recordVoice">Record voice</button><button class="button button-light" type="submit">Send voice</button></form>
        </div><span id="voiceStatus" class="chat-recorder-status" role="status" aria-live="polite">Documents up to 20 MB · voice up to 15 MB</span></div>
      </div>
    </div><?php endif; ?>
  </section>
</div>
<?php if($conversation): ?><dialog id="chatTicketDialog" class="manager-ticket-dialog" aria-labelledby="chatTicketTitle"><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create_ticket_from_chat"><input type="hidden" name="conversation_id" value="<?=$selectedId?>"><input type="hidden" name="message_id" id="chatTicketMessageId"><h2 id="chatTicketTitle">Create ticket from chat</h2><p class="muted">Choose where this follow-up belongs and who should own it.</p><blockquote id="chatTicketPreview" class="chat-ticket-preview"></blockquote><div class="field"><label for="chatTicketProject">Project</label><select id="chatTicketProject" name="project_id" required><option value="">Choose a project</option><?php foreach($chatProjects as $cp): ?><option value="<?=$cp['id']?>"><?=e($cp['name'])?></option><?php endforeach; ?></select></div><div class="field"><label for="chatTicketAssignee">Assign to</label><select id="chatTicketAssignee" name="assigned_to" required><?php foreach($chatAssignees as $ca): ?><option value="<?=$ca['id']?>" <?=(int)$ca['id']===$meId?'selected':''?>><?=e($ca['full_name'])?></option><?php endforeach; ?></select></div><div class="form-actions"><button type="button" class="button button-light" data-chat-ticket-close>Cancel</button><button type="submit" class="button button-dark" <?=$chatProjects&&$chatAssignees?'':'disabled'?>>Create ticket</button></div></form></dialog><?php endif; ?>
<script>
(()=>{
 const messages=document.getElementById('chatMessages'); if(messages) messages.scrollTop=messages.scrollHeight;
 const ticketDialog=document.getElementById('chatTicketDialog');
 if(ticketDialog){const messageInput=document.getElementById('chatTicketMessageId'),preview=document.getElementById('chatTicketPreview');document.querySelectorAll('.chat-ticket-open').forEach(button=>button.addEventListener('click',()=>{messageInput.value=button.dataset.messageId||'';preview.textContent=button.dataset.messagePreview||'';ticketDialog.showModal()}));ticketDialog.querySelector('[data-chat-ticket-close]')?.addEventListener('click',()=>ticketDialog.close());ticketDialog.addEventListener('click',event=>{if(event.target===ticketDialog)ticketDialog.close()})}
 const search=document.getElementById('employeeSearch'), results=document.getElementById('chatSearchResults'); let timer,controller;
 const renderPeople=(query,people)=>{results.replaceChildren();results.hidden=!query;if(!query)return;const heading=document.createElement('h3');heading.textContent='Employees matching “'+query+'”';results.append(heading);if(!people.length){const empty=document.createElement('p');empty.className='muted';empty.style.padding='0 5px';empty.textContent='No employees found.';results.append(empty);return}for(const person of people){const form=document.createElement('form');form.method='post';const csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf';csrf.value=document.querySelector('meta[name="csrf-token"]')?.content||'';const action=document.createElement('input');action.type='hidden';action.name='action';action.value='start';const target=document.createElement('input');target.type='hidden';target.name='target_user_id';target.value=String(person.id);const button=document.createElement('button');button.type='submit';button.className='chat-person-result';const copy=document.createElement('span'),name=document.createElement('strong'),role=document.createElement('small'),arrow=document.createElement('span');name.textContent=person.full_name;role.textContent=person.role;arrow.textContent='›';arrow.setAttribute('aria-hidden','true');copy.append(name,role);button.append(copy,arrow);form.append(csrf,action,target,button);results.append(form)}};
 if(search&&results) search.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();const query=search.value.trim();if(!query){renderPeople('',[]);return}timer=setTimeout(async()=>{controller=new AbortController();try{const response=await fetch('chat.php?ajax=employee_search&q='+encodeURIComponent(query),{headers:{'Accept':'application/json'},signal:controller.signal});if(!response.ok)throw new Error('Search unavailable');renderPeople(query,await response.json())}catch(error){if(error.name!=='AbortError'){renderPeople(query,[]);const note=results.querySelector('p');if(note)note.textContent='Employee search is unavailable. Submit the search form to retry.'}}},250)});
 const recordButton=document.getElementById('recordVoice'), voiceInput=document.getElementById('chatVoiceFile'), status=document.getElementById('voiceStatus');
 if(!recordButton||!voiceInput||!status) return;
 let recorder=null, stream=null, chunks=[];
 recordButton.addEventListener('click',async()=>{
  if(recorder&&recorder.state==='recording'){recorder.stop();recordButton.textContent='Record voice';return}
  if(!navigator.mediaDevices?.getUserMedia||!window.MediaRecorder){status.textContent='Voice recording is not supported here. Choose an audio file instead.';return}
  try{stream=await navigator.mediaDevices.getUserMedia({audio:true});const mime=MediaRecorder.isTypeSupported('audio/webm;codecs=opus')?'audio/webm;codecs=opus':(MediaRecorder.isTypeSupported('audio/ogg;codecs=opus')?'audio/ogg;codecs=opus':'');recorder=new MediaRecorder(stream,mime?{mimeType:mime}:{});chunks=[];recorder.ondataavailable=e=>{if(e.data.size)chunks.push(e.data)};recorder.onstop=()=>{stream.getTracks().forEach(track=>track.stop());const blob=new Blob(chunks,{type:recorder.mimeType||'audio/webm'});if(blob.size>15*1024*1024){status.textContent='Voice messages must be 15 MB or smaller.';return}const recordedMime=recorder.mimeType||'';const ext=recordedMime.includes('ogg')?'ogg':(recordedMime.includes('mp4')?'m4a':(recordedMime.includes('mpeg')?'mp3':'webm'));const file=new File([blob],'voice-message.'+ext,{type:blob.type});const transfer=new DataTransfer();transfer.items.add(file);voiceInput.files=transfer.files;status.textContent='Voice message ready to send ('+Math.ceil(blob.size/1024)+' KB).';recordButton.textContent='Record again'};recorder.start();recordButton.textContent='Stop recording';status.textContent='Recording…'}catch(error){status.textContent='Microphone unavailable. Allow microphone access or choose an audio file.'}
 });
 voiceInput.addEventListener('change',()=>{if(voiceInput.files.length)status.textContent=voiceInput.files[0].name+' selected.'});
 document.getElementById('voiceForm')?.addEventListener('submit',event=>{if(!voiceInput.files.length){event.preventDefault();status.textContent='Choose or record a voice message first.'}});
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
