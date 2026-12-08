<?php
// =====================================================================
//  ATIVAR AVISOS DE UM PEDIDO NESTE CELULAR
//  Chamado pelo botão "Me avise..." no app. Confere de novo o pedido
//  e os 4 dígitos do celular antes de guardar a inscrição.
// =====================================================================

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/nucleo.php';

function responder($dados, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(['ok' => false, 'erro' => 'Método não permitido.'], 405);
if (empty($cfg['avisos'])) responder(['ok' => false, 'erro' => 'Os avisos estão desligados.']);

$req = json_decode((string)file_get_contents('php://input'), true);
$insc = $req['inscricao'] ?? [];
$endpoint = (string)($insc['endpoint'] ?? '');
$p256dh = (string)($insc['keys']['p256dh'] ?? '');
$auth = (string)($insc['keys']['auth'] ?? '');

if (!endpointPermitido($endpoint) || strlen(b64uDec($p256dh)) !== 65 || strlen(b64uDec($auth)) !== 16) {
    responder(['ok' => false, 'erro' => 'Não foi possível ativar os avisos neste navegador.']);
}

list($pedido, $erro) = consultarPedido($cfg, $req['pedido'] ?? '', $req['fim'] ?? '');
if (!$pedido) responder(['ok' => false, 'erro' => $erro]);

$co = (int)$pedido['co'];
try {
    $novo = alterarInscricoes($cfg, function (&$lista) use ($endpoint, $p256dh, $auth, $co, $pedido) {
        $antes = count($lista);
        $lista = array_values(array_filter($lista, function ($i) use ($endpoint, $co) {
            return !($i['endpoint'] === $endpoint && (int)$i['pedido'] === $co);   // substitui se já existir
        }));
        $novo = count($lista) === $antes;
        $lista[] = [
            'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth,
            'pedido' => $co, 'status' => (int)$pedido['status'], 'criado' => time(),
        ];
        return $novo;
    });
} catch (Throwable $e) {
    error_log('[app-vl inscrever] ' . $e->getMessage());
    responder(['ok' => false, 'erro' => 'Não foi possível ativar os avisos agora. Tente novamente mais tarde.']);
}

// aviso de confirmação (só na primeira vez deste pedido neste celular)
$teste = 0;
if ($novo) try {
    $teste = enviarPush($cfg, ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth], [
        'title' => $cfg['nome_otica'],
        'body'  => 'Avisos ativados! Vamos te avisar aqui sobre o pedido nº ' . $co . '.',
        'url'   => './?pedido=' . $co . '&abrir=1',
        'tag'   => 'pedido-' . $co,
    ]);
} catch (Throwable $e) {
    error_log('[app-vl inscrever push] ' . $e->getMessage());
}

responder(['ok' => true, 'teste' => $teste, 'soPronto' => array_keys($cfg['avisos']) === [5]]);
