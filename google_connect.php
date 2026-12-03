<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';require_auth();require_once __DIR__.'/includes/google.php';$me=current_user();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('POST required.');}
verify_csrf();$action=(string)($_POST['action']??'connect');
try{
 if($action==='connect'){
   if(!google_configured())throw new RuntimeException('Google Calendar is not configured yet. Set GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET and GOOGLE_REDIRECT_URI on the server.');
   $_SESSION['google_oauth_state']=bin2hex(random_bytes(32));$params=['client_id'=>google_client_id(),'redirect_uri'=>google_redirect_uri(),'response_type'=>'code','scope'=>'openid email https://www.googleapis.com/auth/calendar.events','access_type'=>'offline','prompt'=>'consent','include_granted_scopes'=>'true','state'=>$_SESSION['google_oauth_state'],'login_hint'=>(string)($me['email']??'')];
   header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params));exit;
 }
 if($action==='disconnect'){
   $q=$pdo->prepare('SELECT refresh_token_encrypted FROM google_connections WHERE user_id=? AND company_id=?');$q->execute([(int)$me['id'],(int)$me['company_id']]);$encrypted=$q->fetchColumn();
   if($encrypted){$q=$pdo->prepare('SELECT ticket_id FROM google_ticket_events WHERE user_id=?');$q->execute([(int)$me['id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $ticketId)google_calendar_delete_ticket($pdo,(int)$ticketId,(int)$me['id']);$refresh=google_decrypt_token((string)$encrypted);try{$ch=curl_init('https://oauth2.googleapis.com/revoke');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['token'=>$refresh]),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);$ca=__DIR__.'/certs/cacert.pem';if(is_file($ca))curl_setopt($ch,CURLOPT_CAINFO,$ca);curl_exec($ch);curl_close($ch);}catch(Throwable $ignored){}}
   $q=$pdo->prepare('DELETE FROM google_ticket_events WHERE user_id=?');$q->execute([(int)$me['id']]);$q=$pdo->prepare('DELETE FROM google_connections WHERE user_id=? AND company_id=?');$q->execute([(int)$me['id'],(int)$me['company_id']]);flash('success','Google account disconnected.');header('Location: settings.php');exit;
 }
 throw new RuntimeException('That Google account action is unavailable.');
}catch(Throwable $e){flash('error',$e->getMessage());header('Location: settings.php');exit;}
