<div class="divfield col-sm-3 mb-2">
    <div class="form-check form-switch pt-2" id='group_<?= $name ?>'>
        <?php
        $onValue  = $onValue ?? '1';
        $offValue = $offValue ?? '0';
        $checked  = (isset($value) && ($value == $onValue || $value === true || $value === 'on')) ? 'checked' : '';
        // Un valor vacío (NULL) se ve apagado: apagado es también su valor
        // anterior, para que guardar sin tocarlo no cuente como cambio.
        $previous = ($value ?? '') === '' ? $offValue : $value;
        ?>
        <input type="hidden" name="<?= $name ?>" value="<?= $offValue ?>" data-valueant="<?= esc($previous) ?>">
        <input class="form-check-input" type="checkbox" role="switch" id="<?= $name ?>" name="<?= $name ?>"
            value="<?= $onValue ?>" <?= $checked ?> data-valueant="<?= esc($previous) ?>" <?= $extra_attributes ?>>
        <label class="form-check-label" for="<?= $name ?>"><?= $label ?></label>
    </div>
</div>