<?php
/**
 * Shared CSS/JS head assets (Bootstrap 5 + GaoMaja theme).
 * $assetBase = '' or '../' for admin pages.
 */
$assetBase = $assetBase ?? ($base ?? '');
?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
      integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="<?= e($assetBase) ?>assets/style.css?v=109">
<meta name="theme-color" content="#008837">
