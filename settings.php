<?php
$pageTitle='Settings';
require_once __DIR__.'/includes/auth.php';require_auth();
$settingsUser=current_user();require_once __DIR__.'/includes/google.php';
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='save_google_preferences'){
  verify_csrf();
  try{$calendar=!empty($_POST['calendar_opt_in'])?1:0;$deadlines=!empty($_POST['gmail_deadline_opt_in'])?1:0;$chats=!empty($_POST['gmail_chat_opt_in'])?1:0;$q=$pdo->prepare('SELECT user_id FROM google_connections WHERE user_id=? AND company_id=?');$q->execute([(int)$settingsUser['id'],(int)$settingsUser['company_id']]);if(!$q->fetchColumn())throw new RuntimeException('Connect your Google account before enabling Calendar or Gmail notifications.');$q=$pdo->prepare('UPDATE google_connections SET calendar_opt_in=?,gmail_deadline_opt_in=?,gmail_chat_opt_in=? WHERE user_id=? AND company_id=?');$q->execute([$calendar,$deadlines,$chats,(int)$settingsUser['id'],(int)$settingsUser['company_id']]);if($calendar)google_calendar_sync_user($pdo,(int)$settingsUser['id']);else{$q=$pdo->prepare('SELECT ticket_id FROM google_ticket_events WHERE user_id=?');$q->execute([(int)$settingsUser['id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $ticketId)google_calendar_delete_ticket($pdo,(int)$ticketId,(int)$settingsUser['id']);}flash('success','Google Calendar and Gmail preferences saved.');}
  catch(Throwable $e){flash('error',$e->getMessage());}
  header('Location: settings.php');exit;
}
$googleConnection=null;$q=$pdo->prepare('SELECT google_email,calendar_opt_in,gmail_deadline_opt_in,gmail_chat_opt_in,connected_at FROM google_connections WHERE user_id=? AND company_id=?');$q->execute([(int)$settingsUser['id'],(int)$settingsUser['company_id']]);$googleConnection=$q->fetch(PDO::FETCH_ASSOC)?:null;
require_once __DIR__.'/includes/header.php';
?>
<div class="settings-intro">
  <p class="eyebrow">Personal preferences</p>
  <h2>Make Matt Carbon feel right for you</h2>
  <p class="muted">Appearance preferences stay on this device. Google Calendar and Gmail preferences are saved to your account.</p>
</div>
<style>.google-connected{display:flex;align-items:center;gap:10px;margin:18px 0;padding:13px;border:1px solid var(--line);border-radius:9px}.google-connected>div{flex:1}.google-connected strong,.google-connected small{display:block}.google-connected strong{font-size:12px}.google-connected small{font-size:11px;color:var(--muted);margin-top:3px}.google-connected-dot{width:9px;height:9px;border-radius:50%;background:#16a34a;box-shadow:0 0 0 4px #16a34a20}.google-preferences{display:grid;gap:4px;margin-top:15px}.google-preference{display:flex;align-items:flex-start;gap:11px;padding:12px 4px;border-bottom:1px solid var(--line);cursor:pointer}.google-preference input{margin-top:3px;accent-color:var(--red)}.google-preference strong,.google-preference small{display:block}.google-preference strong{font-size:12px}.google-preference small{font-size:11px;line-height:1.5;color:var(--muted);margin-top:3px}.google-preferences>.button{justify-self:start;margin-top:10px}.google-settings-card{margin:18px 0}.google-settings-card>p{max-width:780px}</style>
<div class="settings-grid">
  <section class="card settings-card">
    <div class="settings-card-heading"><div><p class="stat-label">Appearance</p><h2>Theme</h2></div><span class="settings-symbol">◐</span></div>
    <p class="muted">Choose Latte for a warm light workspace or Espresso for a low-glare dark workspace.</p>
    <div class="settings-options" role="group" aria-label="Theme">
      <button type="button" class="settings-option" data-theme-choice="light"><span class="theme-preview theme-preview-light"></span><span><strong>Latte</strong><small>Cream, cocoa and terracotta accent</small></span></button>
      <button type="button" class="settings-option" data-theme-choice="dark"><span class="theme-preview theme-preview-dark"></span><span><strong>Espresso</strong><small>Deep coffee tones with a caramel accent</small></span></button>
    </div>
  </section>
  <section class="card settings-card">
    <div class="settings-card-heading"><div><p class="stat-label">Readability</p><h2>Font size</h2></div><span class="settings-symbol">Aa</span></div>
    <p class="muted">Adjust the interface text without changing the layout or functionality.</p>
    <div class="settings-options settings-font-options" role="group" aria-label="Font size">
      <button type="button" class="settings-option" data-font-size="small"><span class="font-sample font-sample-small">A</span><span><strong>Small</strong><small>Compact text</small></span></button>
      <button type="button" class="settings-option" data-font-size="normal"><span class="font-sample font-sample-normal">A</span><span><strong>Normal</strong><small>Default size</small></span></button>
      <button type="button" class="settings-option" data-font-size="large"><span class="font-sample font-sample-large">A</span><span><strong>Large</strong><small>More readable</small></span></button>
    </div>
  </section>
  <section class="card settings-card settings-language-card">
    <div class="settings-card-heading"><div><p class="stat-label">Language</p><h2>Interface language</h2></div><span class="settings-symbol">文</span></div>
    <p class="muted">Choose the interface language. Arabic enables a complete right-to-left layout.</p>
    <div class="settings-options" role="group" aria-label="Language">
      <button type="button" class="settings-option" data-language-choice="en"><span class="font-sample">EN</span><span><strong>English</strong><small>Left-to-right interface</small></span></button>
      <button type="button" class="settings-option" data-language-choice="ar"><span class="font-sample" dir="rtl">ع</span><span><strong>العربية</strong><small>واجهة عربية من اليمين إلى اليسار</small></span></button>
    </div>
  </section>
</div>
<section class="card settings-card google-settings-card"><div class="settings-card-heading"><div><p class="stat-label">Connected services</p><h2>Google Calendar &amp; Gmail</h2></div><span class="settings-symbol">G</span></div><p class="muted">Connect your Google account to put assigned task deadlines on your primary calendar and receive selected Matt Carbon notifications at your Gmail address.</p>
<?php if($googleConnection): ?><div class="google-connected"><span class="google-connected-dot" aria-hidden="true"></span><div><strong>Connected</strong><small><?=e((string)$googleConnection['google_email'])?></small></div><form method="post" action="google_connect.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="disconnect"><button class="button button-light" type="submit">Disconnect</button></form></div>
<form method="post" class="google-preferences"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_google_preferences"><label class="google-preference"><input type="checkbox" name="calendar_opt_in" value="1" <?=$googleConnection['calendar_opt_in']?'checked':''?>><span><strong>Add assigned deadlines to Google Calendar</strong><small>New and updated open ticket deadlines are added to your primary calendar. Turning this off removes Matt Carbon deadline events.</small></span></label><label class="google-preference"><input type="checkbox" name="gmail_deadline_opt_in" value="1" <?=$googleConnection['gmail_deadline_opt_in']?'checked':''?>><span><strong>Email me task deadlines</strong><small>Receive an email when a task is assigned or its deadline changes.</small></span></label><label class="google-preference"><input type="checkbox" name="gmail_chat_opt_in" value="1" <?=$googleConnection['gmail_chat_opt_in']?'checked':''?>><span><strong>Email me Matt Carbon chat messages</strong><small>Receive the message text in your Gmail inbox when a colleague sends you a direct chat.</small></span></label><button class="button button-dark" type="submit">Save Google preferences</button></form>
<?php else: ?><form method="post" action="google_connect.php"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="connect"><button class="button button-red" type="submit">Connect Google account</button><p class="muted" style="margin:10px 0 0">You choose Calendar and Gmail notification preferences after connecting. Matt Carbon requests Calendar event access and your Google email address.</p></form><?php endif; ?></section>
<section class="card settings-card"><div class="settings-card-heading"><div><p class="stat-label">Privacy</p><h2>Workspace activity logging</h2></div><span class="settings-symbol">◷</span></div><p class="muted">Matt Carbon records page visits and interactions with buttons and fields, along with your account, time, approximate network prefix, and basic browser/device details. The text you enter into fields is not recorded. The General Manager can review these activity logs.</p></section>
<p class="settings-note">Appearance, font size, and language preferences are stored locally in your browser. Google service preferences are saved to your account.</p>
<?php require_once __DIR__.'/includes/footer.php'; ?>
