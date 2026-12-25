<?php
/** Panel del chat con IA. No imprime nada si esta persona no puede usarlo. */
if (! \Ragnos\Chat\ChatAccess::available()) {
    return;
}
$chatConfig = new \Ragnos\Chat\ChatConfig();
$chatTexts  = [];
foreach (['thinking', 'sources', 'unsourced', 'you', 'assistant', 'stopped', 'session', 'network'] as $chatKey) {
    $chatTexts[$chatKey] = lang("Chat.{$chatKey}");
}
?>
<div class="offcanvas offcanvas-end" tabindex="-1" id="ragnos-chat" aria-labelledby="ragnos-chat-title" data-bs-scroll="true" data-bs-backdrop="false" style="--bs-offcanvas-width: 30rem"
    data-url="<?= esc(site_url('chat/preguntar'), 'attr') ?>"
    data-user="<?= esc((string) service('Admin_aut')->getUserId(), 'attr') ?>"
    data-texts="<?= esc(json_encode($chatTexts, JSON_UNESCAPED_UNICODE), 'attr') ?>">
    <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title h6" id="ragnos-chat-title"><i class="bi bi-chat-dots me-2" aria-hidden="true"></i><?= esc(lang('Chat.title')) ?></h2>
        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap ms-auto me-2" data-chat="clear" hidden><?= esc(lang('Chat.clear')) ?></button>
        <button type="button" class="btn-close ms-0" data-bs-dismiss="offcanvas" aria-label="<?= esc(lang('Chat.close'), 'attr') ?>"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-0">
        <div class="flex-grow-1 overflow-auto p-3" data-chat="messages" role="log" aria-live="polite" tabindex="0" aria-label="<?= esc(lang('Chat.title'), 'attr') ?>">
            <p class="text-body-secondary" data-chat="intro"><?= esc(lang('Chat.intro')) ?></p>
        </div>
        <form class="border-top p-3" data-chat="form">
            <label class="visually-hidden" for="ragnos-chat-question"><?= esc(lang('Chat.placeholder')) ?></label>
            <div class="d-flex gap-2 align-items-end">
                <textarea class="form-control" id="ragnos-chat-question" rows="2" maxlength="<?= \Ragnos\Chat\ChatSession::MAX_QUESTION ?>" placeholder="<?= esc(lang('Chat.placeholder'), 'attr') ?>"></textarea>
                <button type="submit" class="btn btn-primary" data-chat="send" aria-label="<?= esc(lang('Chat.send'), 'attr') ?>" title="<?= esc(lang('Chat.send'), 'attr') ?>"><i class="bi bi-send" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-outline-danger" data-chat="stop" aria-label="<?= esc(lang('Chat.stop'), 'attr') ?>" title="<?= esc(lang('Chat.stop'), 'attr') ?>" hidden><i class="bi bi-stop-fill" aria-hidden="true"></i></button>
            </div>
            <p class="small text-body-secondary mb-0 mt-2"><?= esc(lang($chatConfig->isLocal() ? 'Chat.privacy_local' : 'Chat.privacy')) ?></p>
        </form>
    </div>
</div>
<script src="<?= base_url('assets/js/ragnos-chat.js') ?>?v=<?= filemtime(FCPATH . 'assets/js/ragnos-chat.js') ?>"></script>
