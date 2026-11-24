<?php

$installer = dirname(__DIR__, 2).'/install/index.php';

if (! is_file($installer)) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Installer removed</title></head>'
        .'<body style="font:15px/1.6 system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 24px">'
        .'<h1>Mira is installed</h1><p>The installer has been removed. Open the site or the admin panel instead.</p>'
        .'</body></html>';
    exit;
}

require $installer;
