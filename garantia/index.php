<?php
// =====================================================================
//  EMISSÃO DE CERTIFICADOS DE GARANTIA (uso interno da loja)
//  Entra com a senha da loja, consulta pelo número do pedido,
//  mostra a prévia do certificado e permite imprimir ou baixar o PDF.
// =====================================================================

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$cfg  = require __DIR__ . '/config.php';   // tudo desta pasta: não depende do /app
$gcfg = $cfg;
require __DIR__ . '/nucleo.php';

// ---------------------------------------------------------------- sessão (login)
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$caminho = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/garantia/index.php'), '/') . '/';
session_name('vlgarantia');
session_set_cookie_params(['lifetime' => 0, 'path' => $caminho, 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

function arquivoTentativas() {
    return rtrim(sys_get_temp_dir(), '/\\') . '/vlgar_' . md5(($_SERVER['REMOTE_ADDR'] ?? '') . 'gar') . '.json';
}
function tentativasRecentes($janela) {
    $l = is_file(arquivoTentativas()) ? json_decode((string)@file_get_contents(arquivoTentativas()), true) : [];
    $agora = time();
    return array_values(array_filter(is_array($l) ? $l : [], function ($t) use ($agora, $janela) { return $t > $agora - $janela; }));
}

$senhaPadrao = ($gcfg['senha'] === '' || strpos($gcfg['senha'], 'TROQUE') === 0);
$janela = (int)$gcfg['janela_minutos'] * 60;
$erroLogin = '';

if (isset($_GET['sair'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . $caminho);
    exit;
}
if (($_POST['acao'] ?? '') === 'entrar') {
    if ($senhaPadrao) {
        $erroLogin = 'Defina uma senha no arquivo config.php desta pasta antes de usar.';
    } elseif (count(tentativasRecentes($janela)) >= (int)$gcfg['max_tentativas_senha']) {
        $erroLogin = 'Muitas tentativas. Aguarde ' . (int)$gcfg['janela_minutos'] . ' minutos e tente de novo.';
    } elseif (hash_equals((string)$gcfg['senha'], (string)($_POST['senha'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['entrou'] = time();
        header('Location: ' . $caminho);
        exit;
    } else {
        $l = tentativasRecentes($janela); $l[] = time();
        @file_put_contents(arquivoTentativas(), json_encode($l), LOCK_EX);
        sleep(1);
        $erroLogin = 'Senha incorreta.';
    }
}
$logado = !empty($_SESSION['entrou']) && (time() - $_SESSION['entrou']) < (float)$gcfg['horas_conectado'] * 3600;
if (!$logado) unset($_SESSION['entrou']);

// ---------------------------------------------------------------- consulta pelo número
$STATUS = [1 => 'Pedido realizado', 2 => 'No laboratório', 3 => 'Em montagem', 4 => 'Em trânsito', 5 => 'Pronto na loja', 6 => 'Entregue'];
$numero = soDigitos($_GET['pedido'] ?? '');
$pedido = null; $cert = null; $erro = '';
if ($logado && $numero !== '') {
    if (strlen($numero) > 10) {
        $erro = 'Número de pedido inválido.';
    } else {
        try {
            $pedido = buscarPedido($cfg, $numero);
            if (!$pedido) $erro = 'Pedido nº ' . $numero . ' não encontrado.';
            elseif (!dataValida($pedido['dataco'])) $erro = 'O pedido nº ' . $numero . ' está sem data de compra no sistema.';
            else $cert = dadosCertificado($cfg, $pedido);
        } catch (Throwable $e) {
            error_log('[garantia] ' . $e->getMessage());
            $erro = 'Não foi possível consultar o banco agora. Tente novamente em instantes.';
            // página interna (com senha): mostra o motivo técnico para ajudar a corrigir
            $detalhe = $e->getMessage();
            if (strpos($detalhe, 'ENDERECO-DO-BANCO') !== false || ($cfg['banco']['servidor'] ?? '') === 'ENDERECO-DO-BANCO.mysql.dbaas.com.br') {
                $detalhe = 'Os dados do banco ainda não foram preenchidos no config.php desta pasta.';
            }
            $erro .= "\n\nDetalhe técnico: " . $detalhe;
        }
    }
}
$verJs = (int)@filemtime(__DIR__ . '/js/certificado.js');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Certificados de Garantia · <?= h($cfg['nome_otica']) ?></title>
<link rel="icon" href="icones/icone-192.png">
<style>
  :root { --cor: #ad1818; --cor-clara: #fdeeee; --fundo: #f4f6fb; --texto: #1e293b; --suave: #64748b; --linha: #e2e8f0; --ok: #15803d; }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  [hidden] { display: none !important; }
  body { font-family: "Segoe UI", Roboto, Arial, sans-serif; background: var(--fundo); color: var(--texto); font-size: 15px; }
  header { background: var(--cor); color: #fff; display: flex; align-items: center; gap: 16px; padding: 10px 24px; }
  header img { height: 44px; border-radius: 6px; }
  header b { font-size: 18px; flex: 1; }
  header a { color: #fff; font-size: 14px; }
  main { max-width: 1100px; margin: 0 auto; padding: 24px; }
  .cartao { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(15,23,42,0.08); margin-bottom: 18px; }
  .entrar { max-width: 360px; margin: 60px auto; text-align: center; }
  h1 { font-size: 20px; margin-bottom: 6px; }
  .explica { color: var(--suave); margin-bottom: 14px; }
  form.busca { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
  input { font-size: 18px; padding: 10px 12px; border: 1.5px solid var(--linha); border-radius: 8px; width: 220px; }
  .entrar input { width: 100%; margin-bottom: 10px; }
  input:focus { outline: none; border-color: var(--cor); box-shadow: 0 0 0 3px var(--cor-clara); }
  button, .botao { background: var(--cor); color: #fff; border: 0; border-radius: 8px; padding: 11px 18px; font-size: 15px; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-block; }
  button:disabled { opacity: 0.5; cursor: default; }
  .claro { background: var(--cor-clara); color: var(--cor); }
  .entrar button { width: 100%; }
  .erro { background: #fee2e2; color: #b91c1c; border-radius: 8px; padding: 10px 12px; margin: 12px 0 0; }
  .aviso { background: #fef3c7; color: #92400e; border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; }
  .grade { display: grid; grid-template-columns: 340px 1fr; gap: 18px; align-items: start; }
  .resumo div { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--linha); }
  .resumo div:last-child { border-bottom: 0; }
  .resumo span { color: var(--suave); }
  .resumo b { text-align: right; }
  .acoes { display: flex; flex-direction: column; gap: 10px; margin-top: 16px; }
  .acoes button { width: 100%; }
  #previa { width: 100%; height: 78vh; border: 1px solid var(--linha); border-radius: 8px; background: #fff; }
  .carregando { display: flex; align-items: center; justify-content: center; height: 78vh; color: var(--suave); }
  .ok { color: var(--ok); font-weight: 700; }
  @media (max-width: 800px) { .grade { grid-template-columns: 1fr; } #previa, .carregando { height: 60vh; } }
</style>
</head>
<body>
  <header>
    <img src="icones/logo-certificado.png" alt="">
    <b>Certificados de Garantia</b>
    <?php if ($logado): ?><a href="?sair=1">Sair</a><?php endif; ?>
  </header>
  <main>
<?php if (!$logado): ?>
    <div class="cartao entrar">
      <h1>Acesso da loja</h1>
      <p class="explica">Digite a senha para emitir certificados.</p>
      <?php if ($senhaPadrao): ?><div class="aviso">Antes de usar, defina a senha no arquivo <b>config.php</b> desta pasta.</div><?php endif; ?>
      <form method="post" action="<?= h($caminho) ?>">
        <input type="hidden" name="acao" value="entrar">
        <input type="password" name="senha" placeholder="Senha" autocomplete="current-password" autofocus required>
        <button type="submit">Entrar</button>
      </form>
      <?php if ($erroLogin): ?><div class="erro"><?= h($erroLogin) ?></div><?php endif; ?>
    </div>
<?php else: ?>
    <div class="cartao">
      <form class="busca" method="get" action="<?= h($caminho) ?>">
        <label for="pedido"><b>Número do pedido</b></label>
        <input id="pedido" name="pedido" inputmode="numeric" pattern="[0-9]*" maxlength="10" value="<?= h($numero) ?>" autofocus autocomplete="off" required>
        <button type="submit">Consultar</button>
      </form>
      <?php if ($erro): ?><div class="erro"><?= nl2br(h($erro)) ?></div><?php endif; ?>
    </div>

  <?php if ($cert): ?>
    <div class="grade">
      <div class="cartao">
        <h1>Pedido nº <?= h($cert['numero']) ?></h1>
        <div class="resumo">
          <div><span>Cliente</span><b><?= h($cert['cliente']['nome']) ?></b></div>
          <div><span>Telefone</span><b><?= h($cert['cliente']['telefone'] ?: '-') ?></b></div>
          <div><span>Loja</span><b><?= h($cert['otica']['loja'] ?: '-') ?></b></div>
          <div><span>Situação</span><b><?= h($STATUS[(int)$pedido['status']] ?? '-') ?></b></div>
          <div><span>Compra</span><b><?= h($cert['datas']['compra']) ?></b></div>
          <?php if ($cert['datas']['entrega']): ?><div><span>Entrega</span><b><?= h($cert['datas']['entrega']) ?></b></div><?php endif; ?>
          <div><span>Valor total</span><b><?= h($cert['valor']) ?></b></div>
          <?php foreach ($cert['garantias'] as $g): ?>
            <div><span><?= h($g['item']) ?></span><b class="<?= $g['situacao'] === 'Na garantia' ? 'ok' : '' ?>"><?= h($g['situacao'] === 'Sem garantia' ? 'Sem garantia' : $g['prazo'] . ' · até ' . $g['ate']) ?></b></div>
          <?php endforeach; ?>
        </div>
        <div class="acoes">
          <button type="button" id="imprimir" disabled>🖨️ Imprimir certificado</button>
          <button type="button" id="baixar" class="claro" disabled>⬇️ Baixar PDF</button>
        </div>
        <p class="explica" id="msg" style="margin-top:10px"></p>
      </div>
      <div class="cartao" style="padding:10px">
        <div class="carregando" id="carregando">Gerando o certificado…</div>
        <iframe id="previa" title="Prévia do certificado" hidden></iframe>
      </div>
    </div>
    <script type="application/json" id="dados-certificado"><?= json_encode($cert, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script src="js/pdf-lib.min.js"></script>
    <script src="js/certificado.js?v=<?= $verJs ?>"></script>
    <script>
    (function () {
      var d = JSON.parse(document.getElementById('dados-certificado').textContent);
      var nome = 'certificado-garantia-' + d.numero + '.pdf';
      var imprimir = document.getElementById('imprimir'), baixar = document.getElementById('baixar');
      var previa = document.getElementById('previa'), msg = document.getElementById('msg');
      window.montarCertificado(d, 'icones/logo-certificado.png').then(function (bytes) {
        var url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        previa.src = url; previa.hidden = false;
        document.getElementById('carregando').hidden = true;
        imprimir.disabled = false; baixar.disabled = false;
        imprimir.onclick = function () {
          try { previa.contentWindow.focus(); previa.contentWindow.print(); }
          catch (e) { window.open(url, '_blank'); msg.textContent = 'O certificado abriu em outra aba: use Imprimir (Ctrl+P) por lá.'; }
        };
        baixar.onclick = function () {
          var a = document.createElement('a'); a.href = url; a.download = nome; document.body.appendChild(a); a.click(); a.remove();
        };
      }).catch(function () {
        document.getElementById('carregando').textContent = 'Não foi possível gerar o certificado. Recarregue a página (F5).';
      });
    })();
    </script>
  <?php endif; ?>
<?php endif; ?>
  </main>
</body>
</html>
