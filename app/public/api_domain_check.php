<?php
// /slug/verifica-dominio: conferma che un dominio proprio apre questo profilo (vedi customDomainServesProfile()).
require_once __DIR__ . '/../src/functions.php';
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
$slug = is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '';
echo customDomainCheckCode($slug);
