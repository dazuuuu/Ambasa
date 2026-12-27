<?php
use App\Core\Application;
$type = $_SESSION['admin_account_type'] ?? '';
if (!Application::config('ai.enabled') || empty($_SESSION['admin_id']) ||
    !in_array($type, \App\AI\Context::STAFF_TYPES, true) ||
    !empty($_SESSION['admin_otp_pending']) || !empty($_SESSION['admin_must_change_password'])) return;
$prompts = match($type) {
    'frontdesk' => ["How do I book a passenger?", "Show today's sales", "Show my pending payments", "Show my daily handover"],
    'conductor' => ["Show today's trips", "How do I review a manifest?", "Show parcel statuses", "What requires my attention?"],
    default => ($_SESSION['admin_role'] ?? '')==='superadmin' || in_array('reports',$_SESSION['admin_permissions'] ?? [],true)
        ? ["Show today's trips", "Show today's performance", "Show pending approvals", "What requires my attention?"]
        : ["Show today's trips", "How do I book a passenger?", "Track a parcel", "What requires my attention?"],
};
?>
<link rel="stylesheet" href="/assets/css/ai-assistant.css?v=<?= asset_version('css/ai-assistant.css') ?>">
<div class="ambasa-ai no-print" id="ambasa-ai" data-token="<?= e(csrf_token()) ?>" data-endpoint="/admin/ai/chat" data-breakdown="<?= in_array($type, ['manager', 'admin', 'superadmin'], true) ? 'open' : 'collapsed' ?>">
  <button class="ambasa-ai-launch" type="button" aria-expanded="false" aria-controls="ambasa-ai-panel">
    <span class="ambasa-ai-mark" aria-hidden="true">✦</span><span>Ambasa AI</span><span class="ambasa-ai-status" aria-hidden="true"></span>
  </button>
  <section class="ambasa-ai-panel" id="ambasa-ai-panel" aria-label="Ambasa AI assistant" hidden>
    <header class="ambasa-ai-head">
      <span class="ambasa-ai-mark" aria-hidden="true">✦</span>
      <div><strong>Ambasa AI</strong><small id="ambasa-ai-mode">Operational assistant</small></div>
      <button type="button" id="ambasa-ai-clear" title="New conversation" aria-label="New conversation">＋</button>
      <button type="button" id="ambasa-ai-close" title="Close assistant" aria-label="Close assistant">×</button>
    </header>
    <div class="ambasa-ai-thread" id="ambasa-ai-thread" role="log" aria-live="polite" aria-label="Conversation"></div>
    <div class="ambasa-ai-prompts" id="ambasa-ai-prompts">
      <?php foreach ([...$prompts, 'Available operations'] as $prompt): ?><button type="button"><?= e($prompt) ?></button><?php endforeach; ?>
    </div>
    <div id="ambasa-ai-progress" class="ambasa-ai-progress" role="status" hidden><span></span> Reviewing your request…</div>
    <form class="ambasa-ai-form" id="ambasa-ai-form">
      <textarea id="ambasa-ai-input" rows="2" maxlength="2000" placeholder="Ask about your operations…" aria-label="Message"></textarea>
      <button type="submit" aria-label="Send message">↑</button>
    </form>
    <div class="ambasa-ai-note">Use private forms for passenger and parcel contact details.</div>
  </section>
</div>
<script defer src="/assets/js/ai-assistant.js?v=<?= asset_version('js/ai-assistant.js') ?>"></script>
