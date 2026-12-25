<?php if (\Ragnos\Chat\ChatAccess::available()): ?>
            <!-- Chat con IA (RagnosConfig::$chatEnabled) -->
            <li class="nav-item">
                <button class="nav-link btn btn-link border-0 p-2 text-body" type="button" data-bs-toggle="offcanvas" data-bs-target="#ragnos-chat" aria-controls="ragnos-chat" title="<?= esc(lang('Chat.open'), 'attr') ?>" aria-label="<?= esc(lang('Chat.open'), 'attr') ?>">
                    <i class="bi bi-chat-dots fs-5" aria-hidden="true"></i>
                </button>
            </li>
<?php endif; ?>
