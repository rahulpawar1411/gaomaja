<?php
$id = (int) ($_GET['id'] ?? 0);
$qs = $_SERVER['QUERY_STRING'] ?? '';
header('Location: projects.php' . ($qs !== '' ? ('?' . $qs) : ''));
exit;
