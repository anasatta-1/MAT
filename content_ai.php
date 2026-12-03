<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/notifications.php';
require_once __DIR__.'/includes/document_text.php';
require_once __DIR__.'/includes/groq.php';
require_auth();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed.');}
verify_csrf();
$u=current_user();$companyId=(int)$u['company_id'];$scopeIds=team_user_ids($pdo,$u,true);$action=(string)($_POST['action']??'');$sourceType=(string)($_POST['source_type']??'');$sourceId=(int)($_POST['source_id']??0);
$back='archive.php?apply=1&type=all';
try{
    if($action==='analyze'){
        if(!in_array($sourceType,['document','note'],true)||$sourceId<1)throw new RuntimeException('Select a valid document or note.');
        if($sourceType==='document'){
            $stmt=$pdo->prepare('SELECT * FROM archive_documents WHERE id=? AND company_id=?'.(is_manager()?'':' AND user_id IN ('.team_placeholders($scopeIds).')').' LIMIT 1');
            $stmt->execute(is_manager()?[$sourceId,$companyId]:array_merge([$sourceId,$companyId],$scopeIds));$source=$stmt->fetch();
            if(!$source)throw new RuntimeException('Document not found or access denied.');
            $path=realpath(__DIR__.'/uploads/documents/'.basename((string)$source['file_key']));$root=realpath(__DIR__.'/uploads/documents');
            if(!$path||!$root||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path))throw new RuntimeException('The document file is unavailable.');
            $input=document_extract_text($path,(string)pathinfo((string)$source['original_filename'],PATHINFO_EXTENSION));
        }else{
            $stmt=$pdo->prepare('SELECT q.* FROM quick_notes q WHERE q.id=? AND q.company_id=?'.(is_manager()?'':' AND q.user_id IN ('.team_placeholders($scopeIds).')').' LIMIT 1');
            $stmt->execute(is_manager()?[$sourceId,$companyId]:array_merge([$sourceId,$companyId],$scopeIds));$source=$stmt->fetch();
            if(!$source)throw new RuntimeException('Note not found or access denied.');
            if((int)($source['project_id']??0)<1)throw new RuntimeException('Assign the note to a project before analyzing it.');
            $input=trim((string)$source['body']);
        }
        if($input==='')throw new RuntimeException('There is no readable content to analyze.');
        $tasks=groq_tasks($input);
        $pdo->beginTransaction();
        $stmt=$pdo->prepare('UPDATE ai_content_task_suggestions SET status="dismissed" WHERE company_id=? AND source_type=? AND source_id=? AND status="pending"');
        $stmt->execute([$companyId,$sourceType,$sourceId]);
        $save=$pdo->prepare('INSERT INTO ai_content_task_suggestions(company_id,source_type,source_id,title,description,priority,expected_submit_date) VALUES(?,?,?,?,?,?,?)');
        $created=0;
        foreach(array_slice($tasks,0,10) as $task){
            $title=trim((string)($task['title']??''));if($title==='')continue;
            $description=trim((string)($task['description']??''));
            $priority=in_array(($task['priority']??''),['urgent','important','normal'],true)?$task['priority']:'normal';
            $date=preg_match('/^\d{4}-\d{2}-\d{2}$/',(string)($task['due_date']??''))?(string)$task['due_date']:null;
            $save->execute([$companyId,$sourceType,$sourceId,mb_substr($title,0,200),$description,$priority,$date]);$created++;
        }
        $pdo->commit();
        flash('success',$created>0?$created.' task suggestion(s) added for manager review.':'AI found no actionable tasks in this item.');
    }elseif(in_array($action,['accept','reject'],true)){
        require_manager();$suggestionId=(int)($_POST['suggestion_id']??0);
        $stmt=$pdo->prepare('SELECT * FROM ai_content_task_suggestions WHERE id=? AND company_id=? AND status="pending" LIMIT 1');$stmt->execute([$suggestionId,$companyId]);$suggestion=$stmt->fetch();
        if(!$suggestion)throw new RuntimeException('That suggestion is no longer available.');
        $type=(string)$suggestion['source_type'];$id=(int)$suggestion['source_id'];
        if($type==='document'){$stmt=$pdo->prepare('SELECT project_id FROM archive_documents WHERE id=? AND company_id=?');$stmt->execute([$id,$companyId]);}
        else{$stmt=$pdo->prepare('SELECT project_id FROM quick_notes WHERE id=? AND company_id=?');$stmt->execute([$id,$companyId]);}
        $projectId=(int)$stmt->fetchColumn();if($projectId<1)throw new RuntimeException('This item has no project for the ticket.');
        if($action==='reject'){$stmt=$pdo->prepare('UPDATE ai_content_task_suggestions SET status="dismissed" WHERE id=? AND company_id=? AND status="pending"');$stmt->execute([$suggestionId,$companyId]);if($stmt->rowCount()!==1)throw new RuntimeException('That suggestion is no longer available.');flash('success','Suggestion dismissed.');}
        else{
            $assignee=(int)($_POST['assigned_to']??0);$check=$pdo->prepare('SELECT id FROM users WHERE id=? AND company_id=? AND role<>"admin"');$check->execute([$assignee,$companyId]);if(!$check->fetchColumn())throw new RuntimeException('Choose a valid employee for this follow-up.');
            $pdo->beginTransaction();
            $stmt=$pdo->prepare('INSERT INTO tickets(project_id,title,description,expected_submit_date,priority,assigned_to,created_by) SELECT ?,?,?,?,?,?,? FROM projects p WHERE p.id=? AND p.company_id=?');
            $stmt->execute([$projectId,$suggestion['title'],$suggestion['description'],$suggestion['expected_submit_date'],$suggestion['priority'],$assignee,$u['id'],$projectId,$companyId]);
            if($stmt->rowCount()!==1)throw new RuntimeException('The linked project is unavailable.');
            $ticketId=(int)$pdo->lastInsertId();ticket_activity($pdo,$ticketId,(int)$u['id'],'created','Created from a reviewed Archive suggestion');notify_user($pdo,$companyId,$assignee,(int)$u['id'],'ticket_assigned','ticket',$ticketId,'You were assigned an Archive follow-up ticket.');
            $stmt=$pdo->prepare('UPDATE ai_content_task_suggestions SET status="accepted",assigned_to=? WHERE id=? AND company_id=? AND status="pending"');$stmt->execute([$assignee,$suggestionId,$companyId]);
            if($stmt->rowCount()!==1)throw new RuntimeException('That suggestion is no longer available.');
            $pdo->commit();flash('success','Suggestion added as a project ticket.');
        }
    }else throw new RuntimeException('That AI action is not available.');
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Matt Carbon content AI action failed: '.$e->getMessage());flash('error',$e instanceof RuntimeException?$e->getMessage():'AI could not process this item. Check the AI service settings and try again.');}
header('Location: '.$back);exit;
