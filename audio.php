<?php
$pageTitle = 'Audio capture';
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/listing.php';
require_auth();
$u = current_user();
$uploadDir = __DIR__.'/uploads';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
$scopeIds = team_user_ids($pdo, $u, true);
$canSeeAll = is_manager();

function audio_project_allowed(PDO $pdo, array $u, int $projectId, array $scopeIds, bool $canSeeAll): bool {
    if ($projectId < 1) return true;
    if ($canSeeAll) {
        $s = $pdo->prepare('SELECT 1 FROM projects WHERE id=? AND company_id=?');
        $s->execute([$projectId, (int)$u['company_id']]);
        return (bool)$s->fetchColumn();
    }
    $in = team_placeholders($scopeIds);
    $s = $pdo->prepare("SELECT 1 FROM projects p WHERE p.id=? AND p.company_id=? AND (EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id IN ($in)) OR EXISTS(SELECT 1 FROM tickets t WHERE t.project_id=p.id AND t.assigned_to IN ($in)) OR p.department_id=?)");
    $s->execute(array_merge([$projectId, (int)$u['company_id']], $scopeIds, $scopeIds, [(int)($u['department_id'] ?? 0)]));
    return (bool)$s->fetchColumn();
}

function audio_signature_valid(string $path, string $extension): bool {
    $file = @fopen($path, 'rb');
    if (!$file) return false;
    $head = (string)fread($file, 16);
    fclose($file);
    if ($extension === 'wav') return strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WAVE';
    if ($extension === 'ogg') return substr($head, 0, 4) === 'OggS';
    if ($extension === 'webm') return substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
    if ($extension === 'mp3') return substr($head, 0, 3) === 'ID3' || (strlen($head) >= 2 && ord($head[0]) === 255 && (ord($head[1]) & 224) === 224);
    if ($extension === 'm4a') return strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp';
    return false;
}

function audio_stream(PDO $pdo, array $u, array $scopeIds, bool $canSeeAll, string $uploadDir, int $audioId): void {
    $s = $pdo->prepare('SELECT id,user_id,company_id,filename FROM audio_logs WHERE id=? AND company_id=?');
    $s->execute([$audioId, (int)$u['company_id']]);
    $audio = $s->fetch();
    if (!$audio) { http_response_code(404); exit('Recording not found.'); }
    if (!$canSeeAll && !in_array((int)$audio['user_id'], $scopeIds, true)) { http_response_code(403); exit('Recording access denied.'); }
    $filename = basename((string)$audio['filename']);
    $path = realpath($uploadDir.'/'.$filename);
    $root = realpath($uploadDir);
    if (!$path || !$root || strpos($path, $root.DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) { http_response_code(404); exit('Recording file not found.'); }
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $types = ['wav'=>'audio/wav','webm'=>'audio/webm','ogg'=>'audio/ogg','mp3'=>'audio/mpeg','m4a'=>'audio/mp4'];
    if (!isset($types[$extension])) { http_response_code(415); exit('Unsupported recording type.'); }
    $length = filesize($path);
    $start = 0;
    $end = max(0, $length - 1);
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', (string)$_SERVER['HTTP_RANGE'], $range)) {
        $start = $range[1] === '' ? 0 : (int)$range[1];
        $end = $range[2] === '' ? $end : min($end, (int)$range[2]);
        if ($start > $end || $start >= $length) {
            http_response_code(416);
            header('Content-Range: bytes */'.$length);
            exit;
        }
        http_response_code(206);
        header('Content-Range: bytes '.$start.'-'.$end.'/'.$length);
    }
    header('Content-Type: '.$types[$extension]);
    header('Content-Length: '.($end - $start + 1));
    header('Accept-Ranges: bytes');
    header('Content-Disposition: inline; filename="recording.'.$extension.'"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    $stream = fopen($path, 'rb');
    fseek($stream, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($stream)) {
        $chunk = fread($stream, min(65536, $remaining));
        if ($chunk === false || $chunk === '') break;
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($stream);
    exit;
}

if (isset($_GET['play'])) audio_stream($pdo, $u, $scopeIds, $canSeeAll, $uploadDir, (int)$_GET['play']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'chunk') {
    header('Content-Type: application/json; charset=utf-8');
    $chunkDir = $uploadDir.'/.chunks';
    $cleanup = static function (string $token) use ($chunkDir): void {
        foreach (glob($chunkDir.'/'.$token.'.*') ?: [] as $path) if (is_file($path)) @unlink($path);
    };
    try {
        verify_csrf();
        $token = (string)($_POST['upload_id'] ?? '');
        $index = (int)($_POST['chunk_index'] ?? -1);
        $total = (int)($_POST['chunk_total'] ?? 0);
        $projectId = (int)($_POST['project_id'] ?? 0);
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || $index < 0 || $total < 1 || $total > 400 || $index >= $total) throw new RuntimeException('Invalid upload chunk.');
        if (($_POST['quick_capture'] ?? '') === '1' && $projectId < 1) throw new RuntimeException('Choose a project before recording.');
        if (!audio_project_allowed($pdo, $u, $projectId, $scopeIds, $canSeeAll)) throw new RuntimeException('You cannot upload audio to that project.');
        $raw = base64_decode((string)($_POST['chunk_data'] ?? ''), true);
        if ($raw === false || $raw === '' || strlen($raw) > 120 * 1024) throw new RuntimeException('Audio chunk is empty or too large.');
        if (!is_dir($chunkDir)) mkdir($chunkDir, 0755, true);
        $metaFile = $chunkDir.'/'.$token.'.json';
        if ($index === 0 && !is_file($metaFile)) {
            $original = basename((string)($_POST['original_name'] ?? 'recording.webm'));
            $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            if (!in_array($extension, ['wav','webm','ogg','mp3','m4a'], true)) throw new RuntimeException('Audio must be WAV, WebM, OGG, MP3, or M4A.');
            $meta = [
                'user_id'=>(int)$u['id'], 'company_id'=>(int)$u['company_id'], 'total'=>$total,
                'extension'=>$extension, 'label'=>mb_substr(trim((string)($_POST['label'] ?? '')),0,200),
                'project_id'=>$projectId, 'duration'=>min(86400,max(0,(int)($_POST['duration'] ?? 0))),
                'next_index'=>0, 'size'=>0
            ];
            if (file_put_contents($metaFile, json_encode($meta, JSON_THROW_ON_ERROR), LOCK_EX) === false) throw new RuntimeException('Could not start the upload.');
        }
        if (!is_file($metaFile)) throw new RuntimeException('Upload session expired. Please start again.');
        $meta = json_decode((string)file_get_contents($metaFile), true, flags: JSON_THROW_ON_ERROR);
        if ((int)$meta['user_id'] !== (int)$u['id'] || (int)$meta['company_id'] !== (int)$u['company_id'] || (int)$meta['total'] !== $total || (int)$meta['project_id'] !== $projectId) throw new RuntimeException('Invalid upload session.');
        $partPath = $chunkDir.'/'.$token.'.'.$index;
        if ($index < (int)$meta['next_index']) {
            if (is_file($partPath) && hash_equals(hash_file('sha256',$partPath), hash('sha256',$raw))) {
                echo json_encode(['ok'=>true,'complete'=>false,'index'=>$index,'retry'=>true]); exit;
            }
            throw new RuntimeException('That chunk conflicts with data already received.');
        }
        if ($index !== (int)$meta['next_index']) throw new RuntimeException('Chunks must arrive in order. Please retry the upload.');
        if (file_put_contents($partPath, $raw, LOCK_EX) === false) throw new RuntimeException('Could not store the audio chunk.');
        $meta['next_index'] = $index + 1;
        $meta['size'] += strlen($raw);
        if ($meta['size'] > 25 * 1024 * 1024) { $cleanup($token); throw new RuntimeException('Audio must be under 25 MB.'); }
        file_put_contents($metaFile, json_encode($meta, JSON_THROW_ON_ERROR), LOCK_EX);
        if ($index < $total - 1) { echo json_encode(['ok'=>true,'complete'=>false,'index'=>$index]); exit; }

        $filename = bin2hex(random_bytes(16)).'.'.$meta['extension'];
        $target = $uploadDir.'/'.$filename;
        $out = fopen($target, 'xb');
        if (!$out) throw new RuntimeException('Could not create the audio file.');
        for ($i=0; $i<$total; $i++) {
            $part = $chunkDir.'/'.$token.'.'.$i;
            if (!is_file($part)) { fclose($out); @unlink($target); throw new RuntimeException('A chunk is missing. Please retry.'); }
            $in = fopen($part, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
        }
        fclose($out);
        if (!audio_signature_valid($target, $meta['extension'])) { @unlink($target); $cleanup($token); throw new RuntimeException('The uploaded file does not match a supported audio format.'); }
        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare('INSERT INTO audio_logs(company_id,project_id,user_id,filename,label,duration_sec) VALUES(?,?,?,?,?,?)');
            $insert->execute([(int)$meta['company_id'], $projectId ?: null, (int)$u['id'], $filename, $meta['label'], (int)$meta['duration']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            @unlink($target);
            throw $e;
        }
        $cleanup($token);
        echo json_encode(['ok'=>true,'complete'=>true]); exit;
    } catch (Throwable $e) {
        http_response_code(400);
        error_log('Matt Carbon audio chunk upload failed: '.$e->getMessage());
        echo json_encode(['ok'=>false,'error'=>$e instanceof RuntimeException ? $e->getMessage() : 'The upload could not be completed. Please try again.']);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $projectId = (int)($_POST['project_id'] ?? 0);
    if (!audio_project_allowed($pdo, $u, $projectId, $scopeIds, $canSeeAll)) { flash('error','You cannot upload audio to that project.'); header('Location: audio.php'); exit; }
    $file = $_FILES['audio'] ?? null;
    if (!$file || empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        flash('error','Please record or choose a valid audio file.');
    } else {
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if ((int)$file['size'] > 25 * 1024 * 1024 || !in_array($extension,['wav','webm','ogg','mp3','m4a'],true) || !audio_signature_valid((string)$file['tmp_name'],$extension)) {
            flash('error','Audio must be a valid WAV, WebM, OGG, MP3, or M4A file under 25 MB.');
        } else {
            $filename = bin2hex(random_bytes(16)).'.'.$extension;
            $target = $uploadDir.'/'.$filename;
            if (!move_uploaded_file((string)$file['tmp_name'], $target)) {
                flash('error','The audio file could not be saved.');
            } else {
                try {
                    $s = $pdo->prepare('INSERT INTO audio_logs(company_id,project_id,user_id,filename,label,duration_sec) VALUES(?,?,?,?,?,?)');
                    $s->execute([(int)$u['company_id'],$projectId ?: null,(int)$u['id'],$filename,mb_substr(trim((string)($_POST['label'] ?? '')),0,200),min(86400,max(0,(int)($_POST['duration'] ?? 0)))]);
                    flash('success','Audio saved to the archive.');
                } catch (Throwable $e) {
                    @unlink($target);
                    error_log('Matt Carbon audio record insert failed: '.$e->getMessage());
                    flash('error','The audio file could not be saved to the archive.');
                }
            }
        }
    }
    header('Location: audio.php'); exit;
}

if ($canSeeAll) {
    $s = $pdo->prepare('SELECT id,name FROM projects WHERE company_id=? ORDER BY name');
    $s->execute([(int)$u['company_id']]);
} else {
    $in = team_placeholders($scopeIds);
    $s = $pdo->prepare("SELECT DISTINCT p.id,p.name FROM projects p LEFT JOIN project_members pm ON pm.project_id=p.id LEFT JOIN tickets t ON t.project_id=p.id WHERE p.company_id=? AND (pm.user_id IN ($in) OR t.assigned_to IN ($in) OR p.department_id=?) ORDER BY p.name");
    $s->execute(array_merge([(int)$u['company_id']],$scopeIds,$scopeIds,[(int)($u['department_id'] ?? 0)]));
}
$projects = $s->fetchAll();

$range = listing_parse_date_range('date_from','date_to');
$range['recent'] = false;
$search = trim((string)($_GET['q'] ?? ''));
$where = 'a.company_id=?';
$args = [(int)$u['company_id']];
if (!$canSeeAll) {
    $in = team_placeholders($scopeIds);
    $where .= " AND a.user_id IN ($in)";
    $args = array_merge($args,$scopeIds);
}
if ($search !== '') { $where .= ' AND (CONVERT(a.label USING utf8mb4) LIKE ? OR CONVERT(a.transcript USING utf8mb4) LIKE ?)'; $args[]='%'.$search.'%'; $args[]='%'.$search.'%'; }
$where .= listing_date_sql('a.created_at',$range,$args);
$count = $pdo->prepare("SELECT COUNT(*) FROM audio_logs a WHERE $where");
$count->execute($args);
$total = (int)$count->fetchColumn();
$page = listing_page_state($total,$_GET['page'] ?? 1,10);
$list = $pdo->prepare("SELECT a.id,a.company_id,a.project_id,a.user_id,a.filename,a.label,a.duration_sec,a.language_code,a.transcript,a.created_at,u.full_name,p.name project_name FROM audio_logs a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN projects p ON p.id=a.project_id WHERE $where ORDER BY a.created_at DESC,a.id DESC LIMIT {$page['page_size']} OFFSET {$page['offset']}");
$list->execute($args);
$logs = $list->fetchAll();
$suggestions = [];
if ($logs) {
    $audioIds = array_map(static fn($row)=>(int)$row['id'],$logs);
    $in = team_placeholders($audioIds);
    $stmt = $pdo->prepare("SELECT * FROM ai_task_suggestions WHERE company_id=? AND audio_id IN ($in) ORDER BY created_at DESC");
    $stmt->execute(array_merge([(int)$u['company_id']],$audioIds));
    foreach ($stmt->fetchAll() as $suggestion) $suggestions[(int)$suggestion['audio_id']][] = $suggestion;
}
require 'includes/header.php';
?>
<style>
.priority{display:inline-block;padding:4px 8px;border-radius:4px;font-size:10px;font-weight:800;text-transform:uppercase}.priority.urgent{background:#fee2e2;color:#b91c1c}.priority.important{background:#fef3c7;color:#92400e}.priority.normal{background:#dcfce7;color:#166534}
.ai-box{margin-top:12px;padding:10px;background:#f8fafc;border:1px solid var(--line);font-size:12px}.ai-box form{display:inline-flex;gap:6px;align-items:center;margin:5px 5px 0 0}
.audio-player{width:min(100%,360px)}.audio-filter{margin-bottom:16px}.audio-source-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:18px}.audio-source-choice{min-height:98px;border:1px solid var(--line);border-radius:12px;background:var(--surface,#fff);color:var(--ink);padding:16px;text-align:left;display:flex;align-items:center;gap:14px;cursor:pointer;font:inherit}.audio-source-choice:hover,.audio-source-choice:focus-visible{border-color:var(--red);outline:3px solid #fecaca}.audio-source-choice strong,.audio-source-choice small{display:block}.audio-source-choice small{color:var(--muted);margin-top:4px}.audio-source-icon{width:46px;height:46px;display:grid;place-items:center;border-radius:50%;background:#fff1f2;color:var(--red);font-size:23px;flex:none}#recorder.recording #recordButton .audio-source-icon{animation:pulse 1.2s infinite}#recordButton{width:100%;height:auto;border:1px solid var(--line);border-radius:12px;margin:0;background:#fff;color:var(--ink);cursor:pointer}.audio-recorder .visualizer{margin:14px auto}@media(max-width:600px){.audio-source-grid{grid-template-columns:1fr}}
</style>
<div class="section-head"><div><h2>Record or upload audio</h2><p class="muted">Capture a meeting or find a saved recording.</p></div></div>
<form method="get" class="card listing-filters audio-filter" data-listing-form="recordings">
<div class="field"><label for="audioSearch">Search recordings and transcripts</label><input id="audioSearch" name="q" value="<?=e($search)?>" placeholder="Label or transcript"></div>
<div class="field"><label for="audioFrom">Recorded from</label><input id="audioFrom" type="date" name="date_from" value="<?=e($range['from'])?>"></div>
<div class="field"><label for="audioTo">Recorded through</label><input id="audioTo" type="date" name="date_to" value="<?=e($range['to'])?>"></div>
<div class="listing-filter-actions"><button class="button button-dark" type="submit">Filter recordings</button><a data-listing-reset class="button button-light" href="audio.php">Clear</a></div>
<?php if($range['error']): ?><span class="filter-error" role="alert"><?=e($range['error'])?></span><?php endif; ?></form>

<div class="grid grid-2">
<section class="card audio-recorder" id="recorder">
<form method="post" enctype="multipart/form-data" id="audioForm">
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="duration" id="duration">
<div class="audio-source-grid" aria-label="Choose how to add a recording"><button type="button" class="audio-source-choice" id="recordButton"><span class="audio-source-icon" aria-hidden="true">●</span><span><strong>Record a meeting</strong><small>Use this device’s microphone</small></span></button><button type="button" class="audio-source-choice" id="chooseAudio"><span class="audio-source-icon" aria-hidden="true">↑</span><span><strong>Upload audio file</strong><small>Choose an existing recording</small></span></button></div>
<div class="timer" id="timer">00:00</div><div class="visualizer"><?php for($i=0;$i<18;$i++): ?><i></i><?php endfor; ?></div>
<p class="muted" id="recordHint">Choose live recording or upload an audio file to continue.</p>
<div class="field" style="text-align:left;margin-top:20px"><label for="audioLabel">Recording label</label><input id="audioLabel" name="label" maxlength="200" placeholder="e.g. Weekly product sync"></div>
<div class="field" style="text-align:left;margin-top:12px"><label for="audioProject">Assign to project</label><select id="audioProject" name="project_id"><option value="">No project</option><?php foreach($projects as $project): ?><option value="<?=$project['id']?>" <?=((int)($_GET['project']??0)===(int)$project['id'])?'selected':''?>><?=e($project['name'])?></option><?php endforeach; ?></select></div>
<input type="file" name="audio" id="audioFile" accept=".wav,.webm,.ogg,.mp3,audio/*" hidden>
<div class="form-actions"><button class="button button-red" id="saveButton" disabled>Save recording</button></div>
</form></section>
<section data-listing-region="recordings"><div class="section-head" style="margin-top:0"><h2>Saved recordings</h2><?=listing_summary_html($page,$total)?></div><div class="card" style="padding:8px 18px">
<?php foreach($logs as $log): ?><article class="audio-archive-item" style="padding:15px 0;border-bottom:1px solid var(--line)">
<div style="display:flex;justify-content:space-between;gap:10px;font-size:12px;margin-bottom:7px"><strong><?=e($log['label']?:'Untitled recording')?></strong><span class="muted"><?=e(date('M j, Y · H:i',strtotime($log['created_at'])))?></span></div>
<div class="muted" style="margin-bottom:8px"><?=e($log['project_name']?:'Unassigned project')?> · <?=e($log['full_name']?:'Unknown employee')?></div>
<audio class="audio-player" controls preload="none" src="audio.php?play=<?=$log['id']?>"></audio>
<div class="ai-box">
<form method="post" action="audio_ai.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="audio_id" value="<?=$log['id']?>"><input type="hidden" name="action" value="transcribe">
<select name="language" aria-label="Transcription language"><option value="">Auto language</option><option value="en" <?=$log['language_code']==='en'?'selected':''?>>English</option><option value="ar" <?=$log['language_code']==='ar'?'selected':''?>>Arabic</option><option value="tr" <?=$log['language_code']==='tr'?'selected':''?>>Turkish</option></select><button class="button button-light">Transcribe</button></form>
<?php if(trim((string)$log['transcript'])!==''): ?><form method="post" action="audio_ai.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="audio_id" value="<?=$log['id']?>"><input type="hidden" name="action" value="suggest"><button class="button button-light">Task suggestions</button></form><section class="audio-transcript" aria-label="Transcript"><h3>Transcript</h3><p class="audio-transcript-text" style="white-space:pre-wrap;color:var(--muted);line-height:1.55;direction:auto"><?=e($log['transcript'])?></p></section><?php endif; ?>
<?php foreach($suggestions[(int)$log['id']] ?? [] as $suggestion): ?><div style="margin-top:10px;padding:10px;border-top:1px solid var(--line)"><span class="priority <?=e($suggestion['priority'])?>"><?=ucfirst(e($suggestion['priority']))?></span> <strong><?=e($suggestion['title'])?></strong><div class="muted"><?=e($suggestion['description'])?></div>
<?php if($suggestion['status']==='pending'&&is_manager()): ?><form method="post" action="audio_ai.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="audio_id" value="<?=$log['id']?>"><input type="hidden" name="suggestion_id" value="<?=$suggestion['id']?>"><input type="hidden" name="action" value="accept"><button class="button button-red">Accept as ticket</button></form><form method="post" action="audio_ai.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="audio_id" value="<?=$log['id']?>"><input type="hidden" name="suggestion_id" value="<?=$suggestion['id']?>"><input type="hidden" name="action" value="reject"><button class="button button-light">Reject</button></form><?php else: ?><span class="muted">Status: <?=e($suggestion['status'])?></span><?php endif; ?></div><?php endforeach; ?>
</div></article><?php endforeach; ?>
<?php if(!$logs): ?><div class="empty">No recordings match these filters.</div><?php endif; ?></div>
<div class="listing-controls"><?=listing_pagination_html($page,['q'=>$search,'date_from'=>$range['from'],'date_to'=>$range['to']])?></div></section></div>
<script>
const btn=document.getElementById('recordButton'),hint=document.getElementById('recordHint'),timer=document.getElementById('timer'),file=document.getElementById('audioFile'),save=document.getElementById('saveButton'),duration=document.getElementById('duration'),form=document.getElementById('audioForm');
document.getElementById('chooseAudio').addEventListener('click',()=>file.click());
let rec,chunks=[],started,interval;
btn.onclick=async()=>{if(rec?.state==='recording'){rec.stop();return}try{const stream=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true,channelCount:1}});const options=MediaRecorder.isTypeSupported('audio/webm;codecs=opus')?{mimeType:'audio/webm;codecs=opus',audioBitsPerSecond:128000}:{};rec=new MediaRecorder(stream,options);chunks=[];rec.ondataavailable=e=>{if(e.data.size)chunks.push(e.data)};rec.onstop=()=>{stream.getTracks().forEach(t=>t.stop());const dt=new DataTransfer();dt.items.add(new File([new Blob(chunks,{type:rec.mimeType||'audio/webm'})],'recording.webm',{type:rec.mimeType||'audio/webm'}));file.files=dt.files;save.disabled=false;hint.textContent='Recording ready. Add context and save it.';document.getElementById('recorder').classList.remove('recording');clearInterval(interval)};rec.start();started=Date.now();document.getElementById('recorder').classList.add('recording');hint.textContent='Recording in progress — press the button to stop.';interval=setInterval(()=>{const s=Math.floor((Date.now()-started)/1000);duration.value=s;timer.textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0')},1000)}catch(e){hint.textContent='Microphone unavailable. Choose an audio file instead.'}};
file.onchange=()=>{if(file.files.length){save.disabled=false;hint.textContent=file.files[0].name+' ready to upload.'}};
form.addEventListener('submit',async e=>{e.preventDefault();const audio=file.files[0];if(!audio){hint.textContent='Choose or record an audio file first.';return}if(audio.size>25*1024*1024){hint.textContent='Audio must be under 25 MB.';return}save.disabled=true;const size=72*1024,total=Math.ceil(audio.size/size),uploadId=crypto.randomUUID().replaceAll('-','');try{for(let i=0;i<total;i++){const bytes=new Uint8Array(await audio.slice(i*size,Math.min(audio.size,(i+1)*size)).arrayBuffer());let binary='';for(let j=0;j<bytes.length;j+=8192)binary+=String.fromCharCode(...bytes.subarray(j,j+8192));const body=new URLSearchParams({action:'chunk',csrf:form.elements.csrf.value,upload_id:uploadId,chunk_index:String(i),chunk_total:String(total),chunk_data:btoa(binary),original_name:audio.name,label:form.elements.label.value,project_id:form.elements.project_id.value,duration:duration.value||'0'});hint.textContent='Uploading audio — '+(i+1)+'/'+total;const response=await fetch('audio.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body});const result=await response.json();if(!response.ok||!result.ok)throw new Error(result.error||'Upload failed.')}window.location='audio.php'}catch(err){save.disabled=false;hint.textContent='Upload failed: '+err.message}});
</script>
<?php require 'includes/footer.php'; ?>
