<?php
/**
 * SuperGest Master Layout (Gabarit)
 * Encapsule le Header, le contenu et le Footer pour une architecture propre.
 */
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/auth.php';
}

// Variables attendues par header.php : $pageTitle, $pageIcon
include __DIR__ . '/header.php';

// Le contenu de la page doit être stocké dans $content avant d'inclure ce fichier
echo $content;

include __DIR__ . '/footer_module.php';
?>
