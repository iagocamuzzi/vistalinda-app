<?php
// =====================================================================
//  VERIFICAÇÃO AUTOMÁTICA DOS AVISOS (rodar pelo Crontab a cada 10 min)
//  Olha no banco se os pedidos com avisos ativados mudaram de status
//  e envia a notificação para o celular do cliente.
//
//  Pelo Crontab:  php /caminho/para/public_html/app/verificar.php
//  Ou pela web:   https://SEU-SITE/app/verificar.php?chave=CHAVE_CRON
// =====================================================================

ini_set('display_errors', '0');
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/nucleo.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    $chave = (string)($cfg['chave_cron'] ?? '');
    if ($chave === '' || strpos($chave, 'TROQUE') === 0 || !hash_equals($chave, (string)($_GET['chave'] ?? ''))) {
        http_response_code(403);
        exit("Acesso negado.\n");
    }
}

$inicio = microtime(true);
$enviados = 0; $removidos = 0; $falhas = 0;

try {
    $resumo = alterarInscricoes($cfg, function (&$lista) use ($cfg, &$enviados, &$removidos, &$falhas) {
        if (!$lista) return 'Nenhum celular com avisos ativados.';

        // status atual de todos os pedidos com inscrição, numa consulta só
        $numeros = array_values(array_unique(array_map(function ($i) { return (int)$i['pedido']; }, $lista)));
        $marcas = implode(',', array_fill(0, count($numeros), '?'));
        $st = conectar($cfg)->prepare(
            "SELECT p.co, p.status, p.cliente, l.nloja FROM tblPedidos p LEFT JOIN tblLojas l ON l.idloja = p.loja WHERE p.co IN ($marcas)"
        );
        $st->execute($numeros);
        $atual = [];
        foreach ($st->fetchAll() as $l) $atual[(int)$l['co']] = $l;

        $limite = time() - 180 * 86400;   // inscrições com mais de 180 dias são descartadas
        $novaLista = [];
        foreach ($lista as $i) {
            $p = $atual[(int)$i['pedido']] ?? null;
            if (!$p || $i['criado'] < $limite) { $removidos++; continue; }
            $status = (int)$p['status'];
            if ($status !== (int)$i['status']) {
                $texto = textoAviso($cfg, $status, $p['co'], $p['nloja'], $p['cliente']);
                if ($texto) {
                    $cod = 0;
                    try {
                        $cod = enviarPush($cfg, $i, [
                            'title' => $cfg['nome_otica'],
                            'body'  => $texto,
                            'url'   => './?pedido=' . $p['co'] . '&abrir=1',
                            'tag'   => 'pedido-' . $p['co'],
                        ]);
                    } catch (Throwable $e) { error_log('[app-vl verificar] ' . $e->getMessage()); }
                    if ($cod === 404 || $cod === 410) { $removidos++; continue; }   // celular não aceita mais avisos
                    if ($cod >= 200 && $cod < 300) $enviados++; else { $falhas++; $novaLista[] = $i; continue; } // tenta de novo na próxima
                }
                $i['status'] = $status;
            }
            if ($status === 6) { $removidos++; continue; }   // entregue: não precisa mais avisar
            $novaLista[] = $i;
        }
        $lista = $novaLista;
        return count($lista) . ' celular(es) aguardando avisos.';
    });
} catch (Throwable $e) {
    error_log('[app-vl verificar] ' . $e->getMessage());
    if (PHP_SAPI !== 'cli') http_response_code(500);
    exit(date('d/m/Y H:i:s') . " ERRO: " . $e->getMessage() . "\n");
}

printf("%s  enviados: %d · removidos: %d · falhas: %d · %s (%.1fs)\n",
    date('d/m/Y H:i:s'), $enviados, $removidos, $falhas, $resumo, microtime(true) - $inicio);
