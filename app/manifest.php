<?php
// Manifesto do app (nome, ícones, cores). Os nomes vêm do config.php.
$cfg = require __DIR__ . '/config.php';
header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode([
    'name'             => $cfg['nome_otica'],
    'short_name'       => $cfg['nome_curto'],
    'description'      => 'Acompanhe seu pedido, garantia e lojas da ' . $cfg['nome_otica'],
    'lang'             => 'pt-BR',
    'start_url'        => './',
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#f4f6fb',
    'theme_color'      => '#4f46e5',
    'icons' => [
        ['src' => 'icones/icone-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'icones/icone-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'icones/icone-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
