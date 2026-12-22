<div class="divfield col-sm-12 mb-2">
    <div class="form-floating" id='group_<?= $name ?>'>
        <textarea name="<?= $name ?>" id="<?= $name ?>" class="form-control"
            data-valueant="<?= esc($value) ?>" placeholder="<?= esc($label, 'attr') ?>"><?= esc($value) ?></textarea>
        <label for="<?= $name ?>"><?= esc($label) ?></label>

    </div>
</div>

<script>
    onReady(() => {
        const textarea = document.querySelector("textarea[name='<?= $name ?>']");
        new RagnosRichTextEditor(textarea);
        // El editor reescribe el HTML al abrir: se recuerda para saber si se tocó.
        textarea.dataset.valueshown ??= textarea.value;
    });
</script>
