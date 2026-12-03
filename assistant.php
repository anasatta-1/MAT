<?php
declare(strict_types=1);
$pageTitle = 'Madar · AI Assistant';
require_once __DIR__ . '/includes/auth.php';
require_auth();
$me = current_user();

if (isset($_GET['api'])) {
    require_once __DIR__ . '/includes/madar_assistant_api.php';
    madar_handle_assistant_api($pdo, $me);
    exit;
}
require_once __DIR__ . '/includes/madar_knowledge.php';
$ragReady = madar_rag_ready() && madar_rag_schema_ready($pdo);
require_once __DIR__ . '/includes/header.php';
?>
<section class="assistant-wrap" id="assistantApp" data-csrf="<?=e(csrf_token())?>" data-user-id="<?=(int)$me['id']?>" data-user-name="<?=e((string)$me['full_name'])?>">
  <header class="madar-header">
    <div class="madar-identity"><span class="madar-mark"><?=ui_icon('spark')?></span><div><h2>Madar <span lang="ar">مدار</span></h2><p data-t="assistantLabel">Workspace assistant</p></div></div>
    <div class="assistant-control-actions"><button type="button" class="button button-light" id="showHistory" aria-controls="assistantHistoryPanel" aria-expanded="false"><?=ui_icon('history')?><span data-t="history">History</span></button><button type="button" class="button button-dark" id="clearChat"><?=ui_icon('plus')?><span data-t="clear">New chat</span></button></div>
  </header>
  <section class="assistant-history-panel" id="assistantHistoryPanel" hidden aria-label="Saved conversations"><div class="assistant-history-head"><strong data-t="history">History</strong><button type="button" class="assistant-history-close" id="closeHistory" aria-label="Close history">×</button></div><div class="assistant-history-list" id="assistantHistoryList"></div></section>
  <div class="madar-layout">
    <div class="madar-chat">
      <div class="madar-stage">
        <div class="madar-empty" id="madarWelcome">
          <div class="madar-welcome-symbol"><?=ui_icon('spark')?></div>
          <h3 data-t="hello">What can I help you with?</h3><p data-t="sub">Ask about projects, tasks, or people. Madar asks you to review proposed actions before applying them.</p>
          <div class="madar-prompt-list" id="madarPromptList" aria-label="Quick prompts"><button type="button" data-prompt-code="overdue"><?=ui_icon('metrics')?><span data-t="promptOverdue">Overdue work by owner</span></button><button type="button" data-prompt-code="update"><?=ui_icon('projects')?><span data-t="promptUpdate">Prepare a project update</span></button><button type="button" data-prompt-code="unassigned"><?=ui_icon('team')?><span data-t="promptUnassigned">Find unassigned tasks</span></button><button type="button" data-prompt-code="reminder"><?=ui_icon('note')?><span data-t="promptReminder">Draft a team reminder</span></button></div>
        </div>
        <div class="assistant-messages" id="assistantMessages" role="log" aria-live="polite" aria-relevant="additions text" hidden></div>
      </div>
      <div class="madar-composer-area">
        <div class="assistant-state" id="assistantState" role="status"></div>
        <form class="assistant-compose" id="assistantForm"><textarea id="assistantInput" rows="2" maxlength="20000" placeholder="Message Madar…" aria-label="Your message"></textarea><button class="button button-dark assistant-submit" id="assistantSend"><?=ui_icon('send')?><span data-t="send">Send</span></button></form>
        <?php if ($ragReady): ?><label class="assistant-kb-toggle"><input type="checkbox" id="useKnowledge" checked><span data-t="knowledge">Search company knowledge</span></label><?php endif; ?>
      </div>
    </div>
    <aside class="madar-sidebar" id="madarTools" aria-label="Madar tools">
      <div class="madar-sidebar-heading"><h3 data-t="toolsLabel">Tools</h3><div class="assistant-language" role="group" aria-label="Language"><button type="button" class="active" data-lang="en" aria-pressed="true" aria-label="English">EN</button><button type="button" data-lang="ar" aria-pressed="false" aria-label="العربية">عربي</button></div></div>
      <button class="assistant-voice-start" type="button" id="assistantVoiceStart" aria-pressed="false"><span class="voice-start-icon"><?=ui_icon('mic')?></span><span class="voice-start-label" data-t="voice">Start a voice chat</span></button>
      <div class="madar-tool-buttons"><button type="button" class="button button-light" id="meetingToggle" aria-controls="meetingPanel" aria-expanded="false"><?=ui_icon('note')?><span data-t="meetingTool">Meeting summary</span></button><button type="button" class="button button-light" id="briefingToggle" aria-controls="briefingPanel" aria-expanded="false"><?=ui_icon('projects')?><span data-t="briefingTool">Project briefing</span></button><?php if(is_manager()): ?><button type="button" class="button button-light" id="weeklyReportToggle" aria-pressed="false" data-t="weeklyEnable">Enable weekly report</button><?php endif; ?></div>
      <section class="madar-tool-panel" id="meetingPanel" hidden><div class="madar-tool-panel-head"><strong data-t="meetingTitle">Meeting summary and follow-ups</strong><button type="button" class="assistant-history-close" data-close-panel="meetingPanel" aria-label="Close">×</button></div><p data-t="meetingHelp">Paste meeting notes or a transcript. Madar will summarize decisions and suggest follow-up tasks for your review.</p><textarea id="meetingTranscript" rows="5" maxlength="16000" placeholder="Paste transcript or notes…" aria-label="Meeting notes"></textarea><button type="button" class="button button-dark" id="meetingSubmit" data-t="meetingSubmit">Summarize meeting</button></section>
      <section class="madar-tool-panel" id="briefingPanel" hidden><div class="madar-tool-panel-head"><strong data-t="briefingTitle">Project briefing</strong><button type="button" class="assistant-history-close" data-close-panel="briefingPanel" aria-label="Close">×</button></div><div class="madar-briefing-controls"><select id="briefingProject" aria-label="Choose a project"><option value="" data-t="chooseProject">Choose a project</option></select><button type="button" class="button button-dark" id="briefingLoad" data-t="showBriefing">Show briefing</button></div><div id="briefingResult" aria-live="polite"></div></section>
    </aside>
  </div>
</section>
<script src="assets/js/madar.js?v=4"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
