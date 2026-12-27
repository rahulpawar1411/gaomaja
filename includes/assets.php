<?php
/**
 * Shared CSS head assets (WordPress-like Location Master).
 */
$assetBase = $assetBase ?? ($base ?? '');
?>
<link rel="stylesheet" href="<?= e($assetBase) ?>assets/style.css?v=191">
<script src="<?= e($assetBase) ?>assets/lazy.js?v=1"></script>
<meta name="theme-color" content="#0f172a">
