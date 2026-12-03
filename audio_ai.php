<?php
require_once __DIR__.'/includes/auth.php'; require_once __DIR__.'/includes/notifications.php'; require_auth(); verify_csrf(); require_once __DIR__.'/includes/groq.php';
$u=current_user(); $id=(int)($_POST['audio_id']??0); $s=$pdo->prepare('SELECT * FROM audio_logs WHERE id=? AND company_id=?');$s->execute([$id,(int)$u['company_id']]);$audio=$s->fetch();
if(!$audio){http_response_code(404);exit('Recording not found.');}
$allowedIds=team_user_ids($pdo,$u,true);if(!is_manager()&&!in_array((int)$audio['user_id'],$allowedIds,true)){http_response_code(403);exit('You are not authorized to access this recording.');}
try{
    $action=$_POST['action']??'';
    if($action==='transcribe'){$language=trim((string)($_POST['language']??''));if($language!==''&&!in_array($language,['en','ar','tr'],true))$language='';$text=groq_transcribe(__DIR__.'/uploads/'.$audio['filename'],$language?:null);$s=$pdo->prepare('UPDATE audio_logs SET transcript=?,language_code=? WHERE id=? AND company_id=?');$s->execute([$text,$language?:null,$id,(int)$u['company_id']]);flash('success','Recording transcribed successfully.');}
    elseif($action==='suggest'){
        $transcript=trim((string)$audio['transcript']);
        if($transcript==='')throw new RuntimeException('Transcribe the recording first.');
        $isArabic=(bool)preg_match('/[\x{0600}-\x{06FF}]/u',$transcript);
        $taskInput=$isArabic?groq_translate($transcript,'en'):$transcript;
        if(trim($taskInput)==='')throw new RuntimeException('The transcript could not be translated for task extraction.');
        $tasks=groq_tasks($taskInput,'en');
        $s=$pdo->prepare('INSERT INTO ai_task_suggestions(audio_id,company_id,title,description,priority,expected_submit_date) VALUES(?,?,?,?,?,?)');
        foreach($tasks as $task){
            $title=trim((string)($task['title']??''));
            if($title==='')continue;
            $description=trim((string)($task['description']??''));
            if($isArabic){
                $title=groq_translate($title,'ar');
                $description=$description!==''?groq_translate($description,'ar'):'';
            }
            $priority=in_array($task['priority']??'normal',['urgent','important','normal'],true)?$task['priority']:'normal';
            $date=preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)($task['due_date']??''))?$task['due_date']:null;
            $s->execute([$id,(int)$u['company_id'],mb_substr($title,0,200),$description,$priority,$date]);
        }
        flash('success',count($tasks).' task suggestion(s) created for review.');
    }
    elseif($action==='accept'){
        require_manager(); $sid=(int)($_POST['suggestion_id']??0);
        $s=$pdo->prepare('SELECT s.*,a.project_id FROM ai_task_suggestions s JOIN audio_logs a ON a.id=s.audio_id WHERE s.id=? AND s.audio_id=? AND s.company_id=? AND s.status="pending"');
        $s->execute([$sid,$id,(int)($u['company_id']??0)]); $task=$s->fetch();
        if(!$task||!(int)$task['project_id'])throw new RuntimeException('Assign the recording to a project before accepting this task.');
        $assignee=(int)($_POST['assigned_to']??0);$check=$pdo->prepare('SELECT id FROM users WHERE id=? AND company_id=? AND role<>"admin"');$check->execute([$assignee,(int)$u['company_id']]);if(!$check->fetchColumn())throw new RuntimeException('Choose a valid employee for this follow-up.');
        $pdo->beginTransaction();
        $s=$pdo->prepare('INSERT INTO tickets(project_id,title,description,expected_submit_date,priority,assigned_to,created_by) SELECT ?,?,?,?,?,?,? FROM projects p WHERE p.id=? AND p.company_id=?');
        $s->execute([(int)$task['project_id'],$task['title'],$task['description'],$task['expected_submit_date'],$task['priority'],$assignee,(int)$u['id'],(int)$task['project_id'],(int)$u['company_id']]);
        if($s->rowCount()!==1)throw new RuntimeException('The project is not in your company.');
        $ticketId=(int)$pdo->lastInsertId();$s=$pdo->prepare('UPDATE ai_task_suggestions SET status="accepted",assigned_to=? WHERE id=? AND company_id=? AND status="pending"');$s->execute([$assignee,$sid,(int)$u['company_id']]);if($s->rowCount()!==1)throw new RuntimeException('That task suggestion is no longer pending.');ticket_activity($pdo,$ticketId,(int)$u['id'],'created','Created from a reviewed meeting suggestion');notify_user($pdo,(int)$u['company_id'],$assignee,(int)$u['id'],'ticket_assigned','ticket',$ticketId,'You were assigned a meeting follow-up ticket.');$pdo->commit();flash('success','Task suggestion assigned and converted into a ticket.');
    }
    elseif($action==='reject'){
        require_manager(); $sid=(int)($_POST['suggestion_id']??0);
        $s=$pdo->prepare('DELETE FROM ai_task_suggestions WHERE id=? AND audio_id=? AND company_id=? AND status="pending"');
        $s->execute([$sid,$id,(int)$u['company_id']]);
        if($s->rowCount()!==1)throw new RuntimeException('That task suggestion is no longer pending.');
        flash('success','Task suggestion rejected.');
    }
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Matt Carbon audio AI action failed: '.$e->getMessage());flash('error',$e instanceof RuntimeException?$e->getMessage():'The AI action could not be completed. Please try again.');}header('Location: archive.php?apply=1&type=audio');exit;
