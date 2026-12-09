<!DOCTYPE html>
<html lang="<?= esc(service('request')->getLocale()) ?>">

<head>
    <meta charset="utf-8">
    <base href="<?= base_url(); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="author" content="CGT">
    <?php

    use Ragnos\Controllers\Ragnos;

    ?>
    <title>
        <?= Ragnos::config()->Ragnos_application_title; ?>
    </title>

    <?php Ragnos::getHeaderAll(); ?>

    <style type="text/css">
        body,
        .container {
            padding: 0 !important;
        }
    </style>

</head>

<body class="">
    <div class="container">
        <noscript>
            <h1 class='error'><?= lang('Ragnos.Ragnos_noscript_required') ?></h1>

            <h1><?= lang('Ragnos.Ragnos_noscript_instructions') ?></h1>
        </noscript>
        <div>
            <div>
                <?php
                if (isset($content) && ($content != '')) {
                    echo $content . PHP_EOL;
                }
                ?>
            </div>
        </div>
    </div>
</body>

</html>