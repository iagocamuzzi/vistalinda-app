<?php
// =====================================================================
//  APP VISTA LINDA (PWA)
//  Abas: Meu pedido · Garantia · Cuidados · Lojas · Novidades
//  Só lê o banco de dados; não altera nada.
// =====================================================================

ini_set('display_errors', '0');
error_reporting(E_ALL);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$cfg = require __DIR__ . '/config.php';

// ---------------------------------------------------------------- etapas do pedido
// Códigos da tabela tblStatus -> posição na linha do tempo
$MAPA_STATUS = [1 => 0, 2 => 1, 4 => 1, 3 => 2, 5 => 3, 6 => 4];
$ETAPAS = [
    ['Pedido realizado',     'Recebemos o seu pedido.'],
    ['Lentes em produção',   'Suas lentes estão sendo fabricadas no laboratório.'],
    ['Montagem',             'Estamos montando as lentes na sua armação.'],
    ['Pronto para retirada', 'Seu óculos está pronto! Já pode retirar na loja.'],
    ['Entregue',             'Pedido entregue. Obrigado pela preferência!'],
];

require __DIR__ . '/nucleo.php';

// lista de lojas (guardada por 1 hora para não consultar o banco a cada visita)
function lojas($cfg) {
    $cache = rtrim(sys_get_temp_dir(), '/\\') . '/vlapp_lojas_' . md5(json_encode($cfg['banco']) . ($cfg['dsn_teste'] ?? '')) . '.json';
    if (is_file($cache) && filemtime($cache) > time() - 3600) {
        $l = json_decode((string)@file_get_contents($cache), true);
        if (is_array($l)) return $l;
    }
    try {
        $st = conectar($cfg)->query('SELECT idloja, nloja, endlog, endnum, endbai, endcid, telefone, whatsapp FROM tblLojas ORDER BY nloja');
        $l = $st->fetchAll();
        @file_put_contents($cache, json_encode($l), LOCK_EX);
        return $l;
    } catch (Throwable $e) {
        error_log('[app-vl lojas] ' . $e->getMessage());
        return [];
    }
}

// ---------------------------------------------------------------- consulta do pedido
$erro = '';
$pedido = null;
$numDigitado = soDigitos($_POST['pedido'] ?? ($_GET['pedido'] ?? ''));
$fimDigitado = soDigitos($_POST['celular'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    list($pedido, $erro) = consultarPedido($cfg, $numDigitado, $fimDigitado);
}

// notificações: chave pública do app (gerada sozinha na primeira vez)
$chavePush = '';
if (!empty($cfg['avisos'])) {
    try { $chavePush = chavesVapid($cfg)['publica']; } catch (Throwable $e) { error_log('[app-vl push] ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- dados do certificado de garantia
function foneBR($f) {
    $d = soDigitos($f);
    if (strlen($d) === 11) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
    if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
    return trim((string)$f);
}
$certificado = null;
if ($pedido && dataValida($pedido['dataco'])) {
    $hojeC = date('Y-m-d');
    $gaC = garantiaArmacao($cfg, $pedido['arm'] ?? '');
    $garantiasC = [];
    foreach ([['Armação', $gaC['meses'], $gaC['nome'], $gaC['aviso']], ['Lentes', (int)$cfg['garantia_lentes_meses'], '', '']] as $g) {
        if ($g[1] > 0) {
            $ate = somarMeses($pedido['dataco'], $g[1]);
            $garantiasC[] = ['item' => $g[0], 'detalhe' => $g[2], 'prazo' => textoMeses($g[1]), 'ate' => dataBR($ate), 'situacao' => $ate >= $hojeC ? 'Na garantia' : 'Vencida'];
        } elseif ($g[3] !== '') {
            $garantiasC[] = ['item' => $g[0], 'detalhe' => $g[2], 'prazo' => 'Sem garantia', 'ate' => '-', 'situacao' => 'Sem garantia'];
        }
    }
    $regrasC = $cfg['garantia_regras'] ?? [];
    if ($gaC['meses'] <= 0 && $gaC['aviso'] !== '') $regrasC[] = $gaC['aviso'];
    $fones = array_values(array_unique(array_filter([foneBR($pedido['cel'] ?? ''), foneBR($pedido['tel'] ?? '')])));
    $entregue = (int)$pedido['status'] === 6;
    $certificado = [
        'numero'  => (string)$pedido['co'],
        'emitido' => date('d/m/Y \à\s H:i'),
        'otica'   => [
            'nome'     => $cfg['nome_otica'],
            'loja'     => trim((string)($pedido['nloja'] ?? '')),
            'endereco' => enderecoLoja(array_merge($pedido, ['endcid' => ''])),
            'cidade'   => trim(implode(' · ', array_filter([
                trim(($pedido['endcid'] ?? '') . (!empty($pedido['enduf']) ? '/' . $pedido['enduf'] : '')),
                !empty($pedido['endcep']) ? 'CEP ' . $pedido['endcep'] : '',
            ]))),
            'telefone' => foneBR($pedido['telefone'] ?? ''),
            'whatsapp' => foneBR($pedido['whatsapp'] ?? ''),
            'email'    => trim((string)($pedido['loja_email'] ?? '')),
            'cnpj'     => trim((string)($cfg['cnpj'] ?? '')),
        ],
        'cliente' => ['nome' => trim((string)$pedido['cliente']), 'telefone' => implode(' / ', $fones)],
        'datas'   => [
            'compra'   => dataBR($pedido['dataco']),
            'entrega'  => $entregue ? dataBR($pedido['dtstatus']) : '',
            'previsao' => $entregue ? '' : dataBR($pedido['dtprev']),
        ],
        'lentes'  => [
            'tipo'       => trim((string)($pedido['tipo_desc'] ?? '')),
            'material'   => trim((string)($pedido['material_desc'] ?? '')),
            'tratamento' => trim((string)($pedido['tratamento_desc'] ?? '')),
            'obs'        => trim((string)($pedido['obsolhos'] ?? '')),
        ],
        'armacao'   => trim((string)($pedido['arm'] ?? '')),
        'valor'     => 'R$ ' . number_format((float)($pedido['vlr'] ?? 0), 2, ',', '.'),
        'garantias' => $garantiasC,
        'regras'    => array_values($regrasC),
    ];
}

$listaLojas = lojas($cfg);
$nome = $cfg['nome_otica'];
// "versão" dos ícones = data do arquivo: quando a imagem muda, o endereço muda e o celular baixa a nova
$verIcone = (int)@filemtime(__DIR__ . '/icones/apple-touch-icon.png');
$abaInicial = 'pedido';

// ícones das abas (desenhos simples)
$ICONES = [
    'pedido'    => '<path d="M4 7l8-4 8 4v10l-8 4-8-4z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
    'garantia'  => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
    'cuidados'  => '<circle cx="7" cy="14" r="3.5"/><circle cx="17" cy="14" r="3.5"/><path d="M10.5 14h3M3.5 14L5 7M20.5 14L19 7"/>',
    'lojas'     => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
    'novidades' => '<path d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>',
];
function icone($svg) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg>'; }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#ad1818">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="<?= h($cfg['nome_curto']) ?>">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="manifest" href="manifest.php?v=<?= $verIcone ?>">
<link rel="icon" href="icones/icone-192.png?v=<?= $verIcone ?>">
<link rel="apple-touch-icon" href="icones/apple-touch-icon.png?v=<?= $verIcone ?>">
<title><?= h($nome) ?></title>
<style>
  :root {
    --fundo: #f4f6fb; --cartao: #fff; --texto: #1e293b; --suave: #64748b; --linha: #e2e8f0;
    --cor: #ad1818; --cor-escura: #8a1212; --cor-clara: #fdeeee; --ok: #16a34a; --ok-clara: #dcfce7;
    --erro: #b91c1c; --erro-clara: #fee2e2;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
  html { background: var(--fundo); }
  body {
    font-family: -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    color: var(--texto); font-size: 16px; line-height: 1.45; background: var(--fundo);
    padding-bottom: calc(76px + env(safe-area-inset-bottom));
  }
  /* topo */
  .topo {
    position: sticky; top: 0; z-index: 5; background: var(--cor); color: #fff;
    padding: calc(14px + env(safe-area-inset-top)) 18px 14px; display: flex; align-items: center; justify-content: space-between;
  }
  .topo b { font-size: 20px; letter-spacing: 0.01em; }
  #instalar {
    display: none; background: #fff; color: var(--cor); border: 0; border-radius: 999px;
    padding: 7px 14px; font-weight: 700; font-size: 14px; cursor: pointer;
  }
  main { max-width: 520px; margin: 0 auto; padding: 18px 16px 8px; }
  .aba { display: none; }
  .aba.ativa { display: block; }
  h1 { font-size: 22px; margin-bottom: 4px; }
  h2 { font-size: 18px; margin: 4px 0 8px; }
  .explica { color: var(--suave); font-size: 15px; margin-bottom: 14px; }
  .cartao {
    background: var(--cartao); border-radius: 16px; padding: 20px 18px; margin-bottom: 14px;
    box-shadow: 0 1px 2px rgba(15,23,42,0.06), 0 6px 20px rgba(15,23,42,0.05);
  }

  /* formulário */
  label { display: block; font-weight: 600; font-size: 15px; margin: 12px 0 6px; }
  label small { font-weight: 400; color: var(--suave); }
  input[type=text], input:not([type]) , input[inputmode] {
    width: 100%; font-size: 20px; padding: 12px 14px; border: 1.5px solid var(--linha); border-radius: 10px;
    letter-spacing: 0.04em; background: #fff; color: var(--texto);
  }
  input:focus { outline: none; border-color: var(--cor); box-shadow: 0 0 0 3px var(--cor-clara); }
  .lembrar { display: flex; gap: 8px; align-items: center; font-weight: 400; color: var(--suave); margin-top: 14px; }
  .lembrar input { width: 18px; height: 18px; accent-color: var(--cor); }
  .botao {
    display: block; width: 100%; margin-top: 16px; padding: 14px; border: 0; border-radius: 10px;
    background: var(--cor); color: #fff; font-size: 17px; font-weight: 700; text-align: center; text-decoration: none; cursor: pointer;
  }
  .botao.verde { background: var(--ok); }
  .botao.claro { background: var(--cor-clara); color: var(--cor); }
  .erro { background: var(--erro-clara); color: var(--erro); border-radius: 10px; padding: 12px 14px; font-size: 15px; margin-bottom: 4px; }
  .salvo { display: none; align-items: center; justify-content: space-between; gap: 10px; }
  .salvo .esquecer { background: none; border: 0; color: var(--suave); font-size: 14px; text-decoration: underline; cursor: pointer; }
  .dica-ios { display: none; background: var(--cor-clara); color: var(--cor-escura); border-radius: 12px; padding: 12px 14px; font-size: 14px; margin-bottom: 14px; }

  /* resultado */
  .ola { font-size: 22px; font-weight: 800; }
  .num { color: var(--suave); }
  .destaque { margin: 16px 0 4px; padding: 14px 16px; border-radius: 12px; background: var(--cor-clara); color: var(--cor-escura); }
  .destaque.pronto { background: var(--ok-clara); color: #14532d; }
  .destaque b { display: block; font-size: 18px; margin-bottom: 2px; }
  .linha-tempo { list-style: none; margin: 18px 0 4px; }
  .linha-tempo li { position: relative; padding: 0 0 18px 40px; }
  .linha-tempo li:last-child { padding-bottom: 0; }
  .linha-tempo li::before { content: ""; position: absolute; left: 13px; top: 28px; bottom: -2px; width: 2px; background: var(--linha); }
  .linha-tempo li:last-child::before { display: none; }
  .linha-tempo li.feito::before { background: var(--ok); }
  .bolinha {
    position: absolute; left: 0; top: 0; width: 28px; height: 28px; border-radius: 50%; border: 2px solid var(--linha);
    background: #fff; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; color: #fff;
  }
  .feito .bolinha { background: var(--ok); border-color: var(--ok); }
  .atual .bolinha { background: var(--cor); border-color: var(--cor); box-shadow: 0 0 0 5px var(--cor-clara); }
  .etapa-nome { font-weight: 700; padding-top: 3px; }
  .pendente .etapa-nome { color: var(--suave); font-weight: 600; }
  .etapa-desc { color: var(--suave); font-size: 14px; }
  .infos { border-top: 1px solid var(--linha); margin-top: 18px; padding-top: 12px; font-size: 15px; }
  .infos div { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; }
  .infos span { color: var(--suave); }
  .infos b { text-align: right; }
  .nota { margin-top: 12px; font-size: 15px; color: var(--suave); }
  .nota b { color: var(--texto); }

  .avisos { margin-top: 6px; }
  .avisos .nota:empty { display: none; }
  .avisos .ok { color: #14532d; background: var(--ok-clara); border-radius: 10px; padding: 12px 14px; }

  /* garantia */
  .prazo { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; border-bottom: 1px solid var(--linha); }
  .prazo:last-of-type { border-bottom: 0; }
  .prazo span { color: var(--suave); font-size: 14px; display: block; }
  .selo { font-size: 13px; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: var(--ok-clara); color: #14532d; white-space: nowrap; }
  .selo.vencida { background: #f1f5f9; color: var(--suave); }
  ul.regras { padding-left: 20px; }
  ul.regras li { margin-bottom: 6px; }

  /* cuidados */
  details { border-bottom: 1px solid var(--linha); padding: 12px 0; }
  details:last-child { border-bottom: 0; padding-bottom: 0; }
  details:first-of-type { padding-top: 0; }
  summary { font-weight: 700; cursor: pointer; list-style: none; display: flex; justify-content: space-between; align-items: center; }
  summary::-webkit-details-marker { display: none; }
  summary::after { content: "+"; color: var(--cor); font-size: 22px; font-weight: 400; line-height: 1; }
  details[open] summary::after { content: "–"; }
  details ul { margin: 8px 0 0 20px; color: #334155; }
  details li { margin-bottom: 6px; }

  /* lojas */
  .loja h2 { margin-bottom: 4px; }
  .loja p { color: var(--suave); font-size: 15px; }
  .loja .acoes { display: flex; gap: 8px; margin-top: 12px; }
  .loja .acoes a { flex: 1; margin-top: 0; padding: 11px; font-size: 15px; }

  /* convite para instalar o app */
  .convite-fundo { position: fixed; inset: 0; z-index: 50; background: rgba(15,23,42,0.55); display: flex; align-items: flex-end; justify-content: center; }
  .convite-fundo[hidden], .convite [hidden] { display: none; }
  .convite {
    background: #fff; width: 100%; max-width: 520px; border-radius: 22px 22px 0 0; text-align: center;
    padding: 24px 22px calc(18px + env(safe-area-inset-bottom)); animation: subir 0.25s ease-out;
  }
  @keyframes subir { from { transform: translateY(40px); opacity: 0; } }
  .convite-icone { width: 76px; height: 76px; border-radius: 18px; box-shadow: 0 4px 14px rgba(15,23,42,0.18); }
  .convite h2 { font-size: 20px; margin: 14px 0 6px; }
  .convite .explica { margin-bottom: 6px; }
  .passos { text-align: left; margin: 14px 0 6px 22px; font-size: 15.5px; }
  .passos li { margin-bottom: 10px; }
  .passos svg { width: 22px; height: 22px; vertical-align: -5px; color: #2563eb; margin: 0 2px; }
  .convite .botao { margin-top: 12px; }

  /* barra de abas */
  nav.abas {
    position: fixed; left: 0; right: 0; bottom: 0; z-index: 10; background: #fff; border-top: 1px solid var(--linha);
    display: flex; justify-content: space-around; padding: 6px 4px calc(6px + env(safe-area-inset-bottom));
  }
  nav.abas a {
    flex: 1; display: flex; flex-direction: column; align-items: center; gap: 2px; text-decoration: none;
    color: var(--suave); font-size: 11.5px; font-weight: 600; padding: 4px 0;
  }
  nav.abas svg { width: 25px; height: 25px; }
  nav.abas a.ativa { color: var(--cor); }
  .rodape { color: var(--suave); font-size: 13px; text-align: center; margin: 8px 0 12px; }
</style>
</head>
<body>
  <header class="topo">
    <b><?= h($nome) ?></b>
    <button id="instalar" type="button">Instalar app</button>
  </header>

  <main>
    <!-- ============================== MEU PEDIDO -->
    <section class="aba" id="aba-pedido">
<?php if ($pedido):
    $pos = $MAPA_STATUS[(int)$pedido['status']] ?? 0;
    $pronto = ($pos === 3);
    $previsao = dataBR($pedido['dtprev']);
    $whats = linkWhats($pedido['whatsapp'] ?? '', 'Olá! Gostaria de falar sobre o meu pedido nº ' . $pedido['co'] . '.');
    $endereco = enderecoLoja($pedido);
?>
      <div class="cartao">
        <div class="ola">Olá, <?= h(primeiroNome($pedido['cliente'])) ?>!</div>
        <div class="num">Pedido nº <?= h($pedido['co']) ?></div>
        <div class="destaque <?= $pronto ? 'pronto' : '' ?>">
          <b><?= h($ETAPAS[$pos][0]) ?></b><?= h($ETAPAS[$pos][1]) ?>
        </div>
        <ol class="linha-tempo">
          <?php foreach ($ETAPAS as $i => $e):
              $classe = $i < $pos ? 'feito' : ($i === $pos ? 'atual' : 'pendente');
              if ($i === $pos && $i === count($ETAPAS) - 1) $classe = 'feito'; ?>
            <li class="<?= $classe ?>">
              <div class="bolinha"><?= $classe === 'feito' ? '✓' : '' ?></div>
              <div class="etapa-nome"><?= h($e[0]) ?></div>
              <?php if ($i === $pos && dataBR($pedido['dtstatus'])): ?><div class="etapa-desc">desde <?= h(dataBR($pedido['dtstatus'])) ?></div><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
        <div class="infos">
          <div><span>Data da compra</span><b><?= h(dataBR($pedido['dataco'])) ?></b></div>
          <?php if ($previsao && $pos < 3): ?><div><span>Previsão de entrega</span><b><?= h($previsao) ?></b></div><?php endif; ?>
          <?php if (!empty($pedido['nloja'])): ?><div><span>Loja</span><b><?= h($pedido['nloja']) ?></b></div><?php endif; ?>
        </div>
        <?php if ($pronto && $endereco): ?>
          <p class="nota">Retire na loja <b><?= h($pedido['nloja']) ?></b>: <?= h($endereco) ?>.
          <?php if (!empty($pedido['telefone'])): ?><br>Telefone: <b><?= h($pedido['telefone']) ?></b><?php endif; ?></p>
        <?php endif; ?>
        <?php
          // avisos ligados enquanto ainda houver alguma etapa com aviso pela frente
          $temAvisoAFrente = false;
          foreach (array_keys($cfg['avisos']) as $st) { if (($MAPA_STATUS[$st] ?? -1) > $pos) $temAvisoAFrente = true; }
          if ($chavePush && $temAvisoAFrente): ?>
          <div class="avisos" id="avisos" data-pedido="<?= h($pedido['co']) ?>" data-fim="<?= h($fimDigitado) ?>" data-chave="<?= h($chavePush) ?>">
            <button class="botao" type="button" id="btn-avisar" style="display:none">🔔 Ativar avisos deste pedido</button>
            <p class="nota" id="avisos-msg"></p>
          </div>
        <?php endif; ?>
        <?php if ($whats): ?><a class="botao verde" href="<?= h($whats) ?>" target="_blank" rel="noopener">Falar com a loja no WhatsApp</a><?php endif; ?>
        <a class="botao claro" href="./#garantia">Ver a garantia deste pedido</a>
        <a class="botao claro" href="./">Consultar outro pedido</a>
      </div>
<?php else: ?>
      <div class="dica-ios" id="dica-ios">
        <b>Instale o app no seu iPhone:</b> toque em <b>Compartilhar</b> (o quadrado com a seta) e depois em <b>Adicionar à Tela de Início</b>.
      </div>
      <div class="cartao salvo" id="salvo">
        <div><b>Pedido nº <span id="salvo-num"></span></b><br><span class="num">salvo neste celular</span></div>
        <div style="text-align:right">
          <button class="botao" type="button" id="salvo-consultar" style="margin:0;padding:10px 16px;font-size:15px">Consultar</button>
          <button class="esquecer" type="button" id="salvo-esquecer">esquecer</button>
        </div>
      </div>
      <div class="cartao">
        <h1>Como está o meu óculos?</h1>
        <p class="explica">Digite o número do pedido (está no seu comprovante) e os 4 últimos dígitos do celular cadastrado na compra.</p>
        <?php if ($erro): ?><div class="erro"><?= h($erro) ?></div><?php endif; ?>
        <form method="post" action="./" autocomplete="off" id="form-pedido" data-push="<?= $chavePush ? '1' : '0' ?>">
          <label for="pedido">Número do pedido</label>
          <input id="pedido" name="pedido" inputmode="numeric" pattern="[0-9]*" maxlength="10" required value="<?= h($numDigitado) ?>" placeholder="Ex.: 91418">
          <label for="celular">4 últimos dígitos do celular <small>(cadastrado na compra)</small></label>
          <input id="celular" name="celular" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required placeholder="Ex.: 1234">
          <label class="lembrar"><input type="checkbox" id="lembrar" checked> Lembrar este pedido neste celular</label>
          <button class="botao" type="submit">Consultar</button>
        </form>
      </div>
<?php endif; ?>
    </section>

    <!-- ============================== GARANTIA -->
    <section class="aba" id="aba-garantia">
      <h1>Garantia</h1>
<?php if ($pedido && dataValida($pedido['dataco'])):
    $hoje = date('Y-m-d');
    $ga = garantiaArmacao($cfg, $pedido['arm'] ?? '');
    $descArm = trim((string)($pedido['arm'] ?? ''));
    $prazos = [
        ['Armação', $ga['meses'], $ga['nome'], $descArm, $ga['aviso']],
        ['Lentes',  (int)$cfg['garantia_lentes_meses'], '', '', ''],
    ]; ?>
      <p class="explica">Pedido nº <?= h($pedido['co']) ?>, comprado em <?= h(dataBR($pedido['dataco'])) ?>.</p>
      <div class="cartao">
        <?php foreach ($prazos as $p):
            list($rotulo, $meses, $tipo, $desc, $aviso) = $p;
            if ($meses <= 0 && $aviso === ''): continue; endif;
            if ($meses <= 0): ?>
          <div class="prazo">
            <div><b><?= h($rotulo) ?></b><?php if ($desc): ?><span><?= h($desc) ?></span><?php endif; ?><span><?= h($aviso) ?></span></div>
            <span class="selo vencida">Sem garantia</span>
          </div>
        <?php else:
            $ate = somarMeses($pedido['dataco'], $meses);
            $vale = $ate >= $hoje; ?>
          <div class="prazo">
            <div><b><?= h($rotulo) ?></b><?php if ($desc): ?><span><?= h($desc) ?></span><?php endif; ?><span><?= $tipo ? h($tipo) . ' · ' : '' ?><?= h(textoMeses($meses)) ?> · até <?= h(dataBR($ate)) ?></span></div>
            <span class="selo <?= $vale ? '' : 'vencida' ?>"><?= $vale ? 'Na garantia' : 'Vencida' ?></span>
          </div>
        <?php endif; endforeach; ?>
      </div>
      <?php if ($certificado): ?>
      <div class="cartao">
        <h2>Certificado de Garantia</h2>
        <p class="explica">Baixe o certificado em PDF com os dados do pedido e da garantia, para guardar ou imprimir.</p>
        <button class="botao" type="button" id="btn-certificado">📄 Baixar Certificado de Garantia</button>
        <p class="nota" id="cert-msg"></p>
        <script type="application/json" id="dados-certificado"><?= json_encode($certificado, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
      </div>
      <?php endif; ?>
<?php else: ?>
      <p class="explica">Consulte o seu pedido na aba <a href="./#pedido">Meu pedido</a> para ver até quando vai a sua garantia.</p>
      <div class="cartao">
        <?php if ((int)$cfg['garantia_armacao_meses'] > 0): ?><div class="prazo"><div><b>Armação</b><span>a partir da data da compra</span></div><span class="selo"><?= h(textoMeses((int)$cfg['garantia_armacao_meses'])) ?></span></div><?php endif; ?>
        <?php foreach (($cfg['garantia_armacao_regras'] ?? []) as $r): if (empty($r['nome'])) continue; ?>
          <div class="prazo"><div><b><?= h($r['nome']) ?></b><span><?= (int)($r['meses'] ?? 0) > 0 ? 'a partir da data da compra' : h($r['aviso'] ?? '') ?></span></div>
            <span class="selo <?= (int)($r['meses'] ?? 0) > 0 ? '' : 'vencida' ?>"><?= (int)($r['meses'] ?? 0) > 0 ? h(textoMeses((int)$r['meses'])) : 'Sem garantia' ?></span></div>
        <?php endforeach; ?>
        <?php if ((int)$cfg['garantia_lentes_meses'] > 0): ?><div class="prazo"><div><b>Lentes</b><span>a partir da data da compra</span></div><span class="selo"><?= h(textoMeses((int)$cfg['garantia_lentes_meses'])) ?></span></div><?php endif; ?>
      </div>
<?php endif; ?>
      <div class="cartao">
        <h2>Como funciona</h2>
        <ul class="regras"><?php foreach ($cfg['garantia_regras'] as $r): ?><li><?= h($r) ?></li><?php endforeach; ?></ul>
      </div>
    </section>

    <!-- ============================== CUIDADOS -->
    <section class="aba" id="aba-cuidados">
      <h1>Cuidados com os óculos</h1>
      <p class="explica">Dicas para as lentes e a armação durarem mais.</p>
      <div class="cartao">
        <details open>
          <summary>Limpeza das lentes</summary>
          <ul>
            <li>Lave as lentes com água corrente e uma gota de sabão neutro.</li>
            <li>Seque com a flanela que acompanha o óculos ou com lenço de papel macio, sem perfume.</li>
            <li>Não limpe a seco nem com a roupa: a poeira risca as lentes.</li>
            <li>Evite álcool, acetona, limpa-vidros e produtos abrasivos: eles danificam os tratamentos.</li>
          </ul>
        </details>
        <details>
          <summary>Uso e guarda</summary>
          <ul>
            <li>Tire e coloque o óculos com as duas mãos, para não entortar a armação.</li>
            <li>Guarde sempre no estojo. Fora dele, apoie com as lentes viradas para cima.</li>
            <li>Não deixe o óculos no carro ao sol nem perto de fontes de calor.</li>
            <li>Não use o óculos na cabeça como tiara: isso alarga a armação.</li>
          </ul>
        </details>
        <details>
          <summary>Adaptação a óculos novos</summary>
          <ul>
            <li>É normal levar alguns dias para se acostumar com um grau novo ou uma armação nova.</li>
            <li>Use o óculos o dia inteiro nos primeiros dias: a adaptação fica mais rápida.</li>
            <li>Se o incômodo continuar depois de alguns dias, procure a loja.</li>
          </ul>
        </details>
        <details>
          <summary>Lentes multifocais</summary>
          <ul>
            <li>Para longe, olhe pela parte de cima das lentes; para perto, pela parte de baixo.</li>
            <li>Para olhar para os lados, vire a cabeça, e não só os olhos.</li>
            <li>Ao descer escadas, abaixe um pouco a cabeça para enxergar os degraus pela parte de cima.</li>
          </ul>
        </details>
        <details>
          <summary>Ajustes</summary>
          <ul>
            <li>Se a armação ficar torta, frouxa ou machucando, passe em uma das nossas lojas para um ajuste.</li>
            <li>Evite apertar parafusos ou entortar hastes em casa.</li>
          </ul>
        </details>
      </div>
    </section>

    <!-- ============================== LOJAS -->
    <section class="aba" id="aba-lojas">
      <h1>Nossas lojas</h1>
<?php if (!$listaLojas): ?>
      <p class="explica">Não foi possível carregar a lista de lojas agora. Tente novamente mais tarde.</p>
<?php endif; ?>
<?php foreach ($listaLojas as $l):
    $end = enderecoLoja($l);
    $hor = $cfg['horarios'][(int)$l['idloja']] ?? $cfg['horario_padrao'];
    $w = linkWhats($l['whatsapp'] ?? '');
    $mapa = $end !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($nome . ' ' . $end) : ''; ?>
      <div class="cartao loja">
        <h2><?= h($l['nloja']) ?></h2>
        <?php if ($end): ?><p><?= h($end) ?></p><?php endif; ?>
        <?php if ($hor): ?><p><?= h($hor) ?></p><?php endif; ?>
        <?php if (!empty($l['telefone'])): ?><p>Telefone: <?= h($l['telefone']) ?></p><?php endif; ?>
        <div class="acoes">
          <?php if ($w): ?><a class="botao verde" href="<?= h($w) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
          <?php if ($mapa): ?><a class="botao claro" href="<?= h($mapa) ?>" target="_blank" rel="noopener">Como chegar</a><?php endif; ?>
        </div>
      </div>
<?php endforeach; ?>
    </section>

    <!-- ============================== NOVIDADES -->
    <section class="aba" id="aba-novidades">
      <h1>Novidades</h1>
      <div class="cartao">
        <h2>Conheça nossa loja virtual</h2>
        <p class="explica">Armações, óculos de sol e lançamentos da <?= h($nome) ?>.</p>
        <a class="botao" href="<?= h($cfg['url_loja_virtual']) ?>" target="_blank" rel="noopener">Ver lançamentos</a>
      </div>
    </section>

    <p class="rodape"><?= h($nome) ?></p>
  </main>

  <div class="convite-fundo" id="convite" hidden>
    <div class="convite" role="dialog" aria-modal="true" aria-labelledby="convite-titulo">
      <img class="convite-icone" src="icones/icone-192.png?v=<?= $verIcone ?>" alt="">
      <h2 id="convite-titulo">Instale o app da <?= h($nome) ?></h2>
      <p class="explica">Acompanhe seu pedido, receba um aviso quando o óculos ficar pronto e veja sua garantia, direto da tela inicial do celular.</p>
      <div id="convite-android" hidden>
        <button class="botao" type="button" id="convite-instalar">Instalar app</button>
      </div>
      <ol class="passos" id="convite-manual" hidden>
        <li>Toque nos <b>três pontinhos ⋮</b>, no canto de cima do navegador.</li>
        <li>Toque em <b>Instalar app</b> ou <b>Adicionar à tela inicial</b>.</li>
        <li>Confirme em <b>Instalar</b> ou <b>Adicionar</b>.</li>
      </ol>
      <ol class="passos" id="convite-ios" hidden>
        <li>Toque em <b>Compartilhar</b>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M8 7l4-4 4 4"/><path d="M6 11H5v10h14V11h-1"/></svg>
          na barra do navegador.</li>
        <li>Role a lista e toque em <b>Adicionar à Tela de Início</b>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/></svg>.</li>
        <li>Toque em <b>Adicionar</b>, no canto de cima.</li>
      </ol>
      <p class="explica" id="convite-externo" hidden>Para instalar, abra este link no navegador do celular: toque nos <b>três pontinhos</b> e escolha <b>Abrir no navegador</b> (ou <b>Abrir no Safari</b>, no iPhone).</p>
      <button class="botao claro" type="button" id="convite-fechar">Agora não</button>
    </div>
  </div>

  <nav class="abas" aria-label="Seções">
    <a href="./#pedido" data-aba="pedido"><?= icone($ICONES['pedido']) ?>Meu pedido</a>
    <a href="./#garantia" data-aba="garantia"><?= icone($ICONES['garantia']) ?>Garantia</a>
    <a href="./#cuidados" data-aba="cuidados"><?= icone($ICONES['cuidados']) ?>Cuidados</a>
    <a href="./#lojas" data-aba="lojas"><?= icone($ICONES['lojas']) ?>Lojas</a>
    <a href="./#novidades" data-aba="novidades"><?= icone($ICONES['novidades']) ?>Novidades</a>
  </nav>

<script>
(function () {
  var ABAS = ['pedido', 'garantia', 'cuidados', 'lojas', 'novidades'];

  // ---------- troca de abas (sem recarregar a página)
  function mostrar(aba) {
    if (ABAS.indexOf(aba) < 0) aba = 'pedido';
    ABAS.forEach(function (a) {
      document.getElementById('aba-' + a).classList.toggle('ativa', a === aba);
      document.querySelector('nav.abas a[data-aba="' + a + '"]').classList.toggle('ativa', a === aba);
    });
    window.scrollTo(0, 0);
  }
  document.querySelectorAll('a[href^="./#"]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var aba = a.getAttribute('href').slice(3);
      e.preventDefault();
      history.replaceState(null, '', '#' + aba);
      mostrar(aba);
    });
  });
  mostrar(location.hash.slice(1));

  // ---------- lembrar o pedido neste celular
  var CHAVE = 'vl-pedido';
  function ler() { try { return JSON.parse(localStorage.getItem(CHAVE) || 'null'); } catch (e) { return null; } }
  function gravar(v) { try { v ? localStorage.setItem(CHAVE, JSON.stringify(v)) : localStorage.removeItem(CHAVE); } catch (e) {} }
  var form = document.getElementById('form-pedido');
  if (form) {
    var salvo = ler();
    if (salvo && salvo.pedido && salvo.fim) {
      document.getElementById('salvo').style.display = 'flex';
      document.getElementById('salvo-num').textContent = salvo.pedido;
      document.getElementById('salvo-consultar').onclick = function () {
        form.pedido.value = salvo.pedido; form.celular.value = salvo.fim; form.submit();
      };
      document.getElementById('salvo-esquecer').onclick = function () {
        gravar(null); document.getElementById('salvo').style.display = 'none';
      };
    }
    // aberto pela notificação: consulta sozinho se o pedido estiver salvo neste celular
    var q = new URLSearchParams(location.search);
    if (q.get('abrir') === '1' && salvo && salvo.pedido === q.get('pedido') && salvo.fim) {
      form.pedido.value = salvo.pedido; form.celular.value = salvo.fim; form.submit();
    }
    form.addEventListener('submit', function () {
      if (document.getElementById('lembrar').checked) gravar({ pedido: form.pedido.value.replace(/\D/g, ''), fim: form.celular.value.replace(/\D/g, '') });
    });
  }

  // ---------- instalar o app
  var ua = navigator.userAgent;
  var instalado = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var iphone = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var android = /android/i.test(ua);
  var appInterno = /Instagram|FBAN|FBAV|FB_IAB|FBIOS|Line\/|; wv\)/i.test(ua);   // navegador dentro de outro app
  var botao = document.getElementById('instalar'), pedidoInstalar = null;
  var convite = document.getElementById('convite');
  var CHAVE_CONVITE = 'vl-convite-dispensado';

  function mostrarConvite(modo) {
    ['android', 'manual', 'ios', 'externo'].forEach(function (m) { document.getElementById('convite-' + m).hidden = (m !== modo); });
    convite.hidden = false;
  }
  function fecharConvite(lembrar) {
    convite.hidden = true;
    if (lembrar) { try { localStorage.setItem(CHAVE_CONVITE, String(Date.now())); } catch (e) {} }
  }
  function modoDoConvite() {
    if (appInterno) return 'externo';
    if (iphone) return 'ios';
    if (pedidoInstalar) return 'android';
    if (android) return 'manual';
    return null;   // computador sem opção de instalar: não mostra
  }

  window.addEventListener('beforeinstallprompt', function (e) {   // Android / Chrome
    e.preventDefault(); pedidoInstalar = e; botao.style.display = 'inline-block';
    if (!convite.hidden && !document.getElementById('convite-manual').hidden) mostrarConvite('android');
  });
  window.addEventListener('appinstalled', function () {
    fecharConvite(false); botao.style.display = 'none'; pedidoInstalar = null;
  });
  function instalarAgora() {
    if (!pedidoInstalar) { var m = modoDoConvite(); if (m) mostrarConvite(m); return; }
    pedidoInstalar.prompt();
    pedidoInstalar.userChoice.then(function (r) {
      pedidoInstalar = null; botao.style.display = 'none';
      fecharConvite(r && r.outcome !== 'accepted');
    });
  }
  botao.addEventListener('click', instalarAgora);
  document.getElementById('convite-instalar').addEventListener('click', instalarAgora);
  document.getElementById('convite-fechar').addEventListener('click', function () { fecharConvite(true); });
  convite.addEventListener('click', function (e) { if (e.target === convite) fecharConvite(true); });
  if (!instalado && (iphone || appInterno)) botao.style.display = 'inline-block';   // no iPhone o botão abre o passo a passo

  // Convite na primeira visita (e de novo só depois de 15 dias, se a pessoa tocar em "Agora não")
  var dispensado = 0; try { dispensado = Number(localStorage.getItem(CHAVE_CONVITE) || 0); } catch (e) {}
  var veioDoAviso = new URLSearchParams(location.search).get('abrir') === '1';
  if (!instalado && !veioDoAviso && Date.now() - dispensado > 15 * 864e5) {
    var tentativas = 0;
    var tentar = function () {
      // no Android, espera um pouco pelo botão de instalação do próprio Chrome
      if (android && !iphone && !appInterno && !pedidoInstalar && ++tentativas < 4) { setTimeout(tentar, 1000); return; }
      var m = modoDoConvite();
      if (m) mostrarConvite(m);
    };
    setTimeout(tentar, 1500);
  }

  var dica = document.getElementById('dica-ios');
  if (dica && iphone && !instalado) dica.style.display = 'block';

  // ---------- avisos (notificações): ativados sozinhos
  var temSuporte = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

  // Ao tocar em "Consultar", o celular pergunta se pode enviar notificações (só na 1ª vez).
  if (form && form.dataset.push === '1' && temSuporte && Notification.permission === 'default') {
    var perguntou = false;
    form.addEventListener('submit', function (ev) {
      if (perguntou) return;
      ev.preventDefault(); perguntou = true;
      var foi = false, seguir = function () { if (!foi) { foi = true; form.submit(); } };
      try { var r = Notification.requestPermission(seguir); if (r && r.then) r.then(seguir, seguir); } catch (e) { seguir(); }
      setTimeout(seguir, 20000);   // se o celular não responder, consulta mesmo assim
    });
  }

  // Na tela do pedido: se o cliente já permitiu, os avisos deste pedido são ligados sozinhos.
  var av = document.getElementById('avisos');
  if (av) {
    var btn = document.getElementById('btn-avisar'), msg = document.getElementById('avisos-msg');
    var mostrarAviso = function (t, ok) { msg.className = ok ? 'nota ok' : 'nota'; msg.innerHTML = t; };
    var erroVL = function (m) { var x = new Error(m); x.vl = true; return x; };
    var paraBytes = function (b64) {
      var s = atob((b64 + '==='.slice((b64.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
      var a = new Uint8Array(s.length); for (var i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a;
    };
    var ativar = function () {
      return navigator.serviceWorker.ready.then(function (reg) {
        return reg.pushManager.getSubscription().then(function (sub) {
          return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: paraBytes(av.dataset.chave) });
        });
      }).then(function (sub) {
        return fetch('inscrever.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ pedido: av.dataset.pedido, fim: av.dataset.fim, inscricao: sub.toJSON() }) });
      }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) throw erroVL(j.erro || 'Não foi possível ativar os avisos agora.');
        btn.style.display = 'none';
        mostrarAviso('🔔 Avisos ativados: você vai receber uma notificação neste celular ' +
          (j.soPronto ? 'quando o óculos ficar pronto.' : 'a cada etapa do pedido.'), true);
      });
    };
    var falhou = function (e) {
      btn.style.display = 'block'; btn.disabled = false;
      mostrarAviso((e && e.vl) ? e.message
        : (e && e.name === 'NotAllowedError') ? 'As notificações estão bloqueadas neste navegador. Libere nas configurações do celular e tente de novo.'
        : 'Não foi possível ativar os avisos neste celular agora. Tente de novo mais tarde.');
    };
    // situação da permissão (Notification.permission, conferida pela API de permissões quando existir)
    var permissao = function () {
      if (Notification.permission === 'granted') return Promise.resolve('granted');
      if (!navigator.permissions || !navigator.permissions.query) return Promise.resolve(Notification.permission);
      return navigator.permissions.query({ name: 'notifications' }).then(function (r) {
        return r.state === 'prompt' ? 'default' : r.state;
      }, function () { return Notification.permission; });
    };
    if (!temSuporte) {
      mostrarAviso(iphone && !instalado
        ? 'Para receber avisos do pedido no iPhone, instale o app: toque em <b>Compartilhar</b> e depois em <b>Adicionar à Tela de Início</b>. Depois abra o app pelo ícone e consulte o pedido de novo.'
        : 'Este navegador não permite notificações. Abra pelo Chrome (Android) ou instale o app.');
    } else {
      permissao().then(function (estado) {
        if (estado === 'granted') { mostrarAviso('Ativando avisos…'); return ativar(); }
        if (estado === 'denied') { mostrarAviso('As notificações deste site estão bloqueadas no celular. Para receber avisos do pedido, libere nas configurações do navegador.'); return; }
        btn.style.display = 'block';   // ainda não perguntou (ex.: aberto pelo pedido salvo)
      }).catch(falhou);
    }
    btn.addEventListener('click', function () {
      btn.disabled = true; mostrarAviso('Ativando…');
      Notification.requestPermission().then(function (p) {
        if (p !== 'granted') throw erroVL('As notificações não foram permitidas. Para ativar, libere as notificações deste site nas configurações do celular.');
        return ativar();
      }).catch(falhou);
    });
  }

  // ---------- certificado de garantia (PDF gerado no próprio celular)
  var btnCert = document.getElementById('btn-certificado');
  if (btnCert) {
    var msgCert = document.getElementById('cert-msg');
    var dadosCert = JSON.parse(document.getElementById('dados-certificado').textContent);
    var pdfPronto = null, gerando = null;
    var carregarBiblioteca = function () {
      if (window.PDFLib) return Promise.resolve();
      return new Promise(function (ok, erro) {
        var sc = document.createElement('script'); sc.src = 'js/pdf-lib.min.js'; sc.onload = ok; sc.onerror = erro;
        document.head.appendChild(sc);
      });
    };
    var preparar = function () {
      if (!gerando) gerando = carregarBiblioteca().then(function () { return montarCertificado(dadosCert); })
        .then(function (bytes) { pdfPronto = bytes; return bytes; });
      return gerando;
    };
    var entregar = function (bytes) {
      var nomeArq = 'certificado-garantia-' + dadosCert.numero + '.pdf';
      var blob = new Blob([bytes], { type: 'application/pdf' });
      var arquivo = null;
      try { arquivo = new File([blob], nomeArq, { type: 'application/pdf' }); } catch (e) {}
      // iPhone: abre a tela de compartilhar (Salvar em Arquivos, enviar, imprimir)
      if (iphone && arquivo && navigator.canShare && navigator.canShare({ files: [arquivo] })) {
        return navigator.share({ files: [arquivo], title: 'Certificado de Garantia' }).catch(function (e) {
          if (e && e.name === 'AbortError') return;
          baixar(blob, nomeArq);
        });
      }
      baixar(blob, nomeArq);
    };
    var baixar = function (blob, nomeArq) {
      var url = URL.createObjectURL(blob);
      var a = document.createElement('a'); a.href = url; a.download = nomeArq;
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
      msgCert.textContent = 'Certificado gerado. Se não aparecer, confira a pasta de downloads do celular.';
    };
    btnCert.addEventListener('click', function () {
      if (pdfPronto) { entregar(pdfPronto); return; }
      btnCert.disabled = true; msgCert.textContent = 'Gerando o certificado…';
      preparar().then(function () {
        btnCert.disabled = false; msgCert.textContent = '';
        // o iPhone exige um novo toque para salvar depois de gerar
        if (iphone) { btnCert.textContent = '📄 Salvar Certificado de Garantia'; msgCert.textContent = 'Pronto! Toque no botão para salvar.'; }
        else entregar(pdfPronto);
      }).catch(function () {
        btnCert.disabled = false; gerando = null;
        msgCert.textContent = 'Não foi possível gerar o certificado agora. Verifique a internet e tente de novo.';
      });
    });
    // já deixa o PDF pronto quando a pessoa abre a aba Garantia
    document.querySelector('nav.abas a[data-aba="garantia"]').addEventListener('click', function () { setTimeout(function () { preparar().catch(function () {}); }, 300); });
    if (location.hash === '#garantia') setTimeout(function () { preparar().catch(function () {}); }, 300);
  }

  // Monta o PDF (A4) com a logomarca, os dados da loja, do cliente, do pedido e da garantia.
  function montarCertificado(d) {
    var L = window.PDFLib, rgb = L.rgb;
    var VERM = rgb(0.678, 0.094, 0.094), ESCURO = rgb(0.12, 0.16, 0.23), SUAVE = rgb(0.39, 0.45, 0.55), LINHA = rgb(0.88, 0.9, 0.93);
    var EXTRAS = '€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ';
    var limpo = function (t) {   // só caracteres que a fonte do PDF conhece
      return String(t == null ? '' : t).replace(/[\u2010-\u2012]/g, '-').split('').map(function (c) {
        var n = c.charCodeAt(0);
        return (n >= 32 && n < 127) || (n >= 160 && n < 256) || EXTRAS.indexOf(c) >= 0 ? c : (n < 32 ? ' ' : '?');
      }).join('');
    };
    return Promise.all([
      L.PDFDocument.create(),
      fetch('icones/logo-certificado.png').then(function (r) { if (!r.ok) throw new Error('logo'); return r.arrayBuffer(); }),
    ]).then(function (res) {
      var pdf = res[0];
      pdf.setTitle('Certificado de Garantia - Pedido ' + d.numero);
      pdf.setAuthor(limpo(d.otica.nome)); pdf.setCreator(limpo(d.otica.nome));
      return Promise.all([pdf, pdf.embedFont(L.StandardFonts.Helvetica), pdf.embedFont(L.StandardFonts.HelveticaBold), pdf.embedPng(res[1])]);
    }).then(function (r) {
      var pdf = r[0], fonte = r[1], negrito = r[2], logo = r[3];
      var W = 595.28, H = 841.89, M = 48, LARG = W - 2 * M;
      var pagina = pdf.addPage([W, H]), y = H - M;

      var texto = function (t, x, yy, tam, f, cor) { pagina.drawText(limpo(t), { x: x, y: yy, size: tam, font: f || fonte, color: cor || ESCURO }); };
      var quebrar = function (t, f, tam, largura) {
        var palavras = limpo(t).split(/\s+/), linhas = [], atual = '';
        palavras.forEach(function (p) {
          var teste = atual ? atual + ' ' + p : p;
          if (f.widthOfTextAtSize(teste, tam) > largura && atual) { linhas.push(atual); atual = p; } else atual = teste;
        });
        if (atual) linhas.push(atual);
        return linhas.length ? linhas : [''];
      };
      var novaPaginaSePreciso = function (altura) {
        if (y - altura < M + 40) { pagina = pdf.addPage([W, H]); y = H - M; }
      };
      var secao = function (titulo) {
        novaPaginaSePreciso(40);
        y -= 22;
        texto(titulo.toUpperCase(), M, y, 10, negrito, VERM);
        y -= 7;
        pagina.drawLine({ start: { x: M, y: y }, end: { x: W - M, y: y }, thickness: 0.8, color: LINHA });
        y -= 4;
      };
      var campo = function (rotulo, valor) {
        if (!valor) return;
        var linhas = quebrar(valor, fonte, 10.5, LARG - 150);
        novaPaginaSePreciso(14 * linhas.length + 4);
        y -= 15;
        texto(rotulo, M, y, 9.5, fonte, SUAVE);
        linhas.forEach(function (l, i) { texto(l, M + 150, y - i * 13.5, 10.5, fonte, ESCURO); });
        y -= (linhas.length - 1) * 13.5;
      };

      // ----- cabeçalho: logomarca + título
      var lh = 78, lw = logo.width * lh / logo.height;
      pagina.drawImage(logo, { x: M, y: y - lh, width: lw, height: lh });
      var tit = 'CERTIFICADO DE GARANTIA';
      texto(tit, W - M - negrito.widthOfTextAtSize(tit, 17), y - 30, 17, negrito, ESCURO);
      var sub = 'Pedido nº ' + d.numero;
      texto(sub, W - M - fonte.widthOfTextAtSize(limpo(sub), 12), y - 50, 12, fonte, VERM);
      var emi = 'Emitido em ' + d.emitido;
      texto(emi, W - M - fonte.widthOfTextAtSize(limpo(emi), 9), y - 66, 9, fonte, SUAVE);
      y -= lh + 6;

      // ----- ótica
      secao('Ótica');
      campo('Empresa', d.otica.nome + (d.otica.loja ? ' - Loja ' + d.otica.loja : ''));
      campo('CNPJ', d.otica.cnpj);
      campo('Endereço', d.otica.endereco);
      campo('Cidade', d.otica.cidade);
      campo('Telefone', d.otica.telefone);
      campo('WhatsApp', d.otica.whatsapp);
      campo('E-mail', d.otica.email);

      // ----- cliente
      secao('Cliente');
      campo('Nome', d.cliente.nome);
      campo('Telefone', d.cliente.telefone);

      // ----- pedido
      secao('Pedido');
      campo('Número do pedido', d.numero);
      campo('Data da compra', d.datas.compra);
      campo('Data da entrega', d.datas.entrega);
      campo('Previsão de entrega', d.datas.previsao);
      campo('Valor total', d.valor);

      // ----- características
      secao('Características');
      campo('Tipo de lente', d.lentes.tipo);
      campo('Material', d.lentes.material);
      campo('Tratamento', d.lentes.tratamento);
      campo('Observação', d.lentes.obs);
      campo('Armação', d.armacao);

      // ----- garantia (tabela)
      secao('Garantia');
      var cols = [M, M + 120, M + 255, M + 350, M + 430];
      novaPaginaSePreciso(20 + 18 * d.garantias.length);
      y -= 15;
      ['Item', 'Tipo', 'Prazo', 'Válida até', 'Situação'].forEach(function (c, i) { texto(c, cols[i], y, 9, negrito, SUAVE); });
      d.garantias.forEach(function (g) {
        y -= 17;
        texto(g.item, cols[0], y, 10.5, negrito, ESCURO);
        texto(g.detalhe || '-', cols[1], y, 10, fonte, ESCURO);
        texto(g.prazo, cols[2], y, 10, fonte, ESCURO);
        texto(g.ate, cols[3], y, 10, fonte, ESCURO);
        texto(g.situacao, cols[4], y, 10, negrito, g.situacao === 'Na garantia' ? rgb(0.09, 0.5, 0.24) : SUAVE);
      });
      y -= 6;
      campo('Início da garantia', 'Prazos contados a partir da data da compra (' + d.datas.compra + ').');

      // ----- condições
      if (d.regras && d.regras.length) {
        secao('Condições da garantia');
        d.regras.forEach(function (rg) {
          var linhas = quebrar(rg, fonte, 10, LARG - 14);
          novaPaginaSePreciso(13 * linhas.length + 6);
          y -= 14;
          texto('•', M + 2, y, 10, negrito, VERM);
          linhas.forEach(function (l, i) { texto(l, M + 14, y - i * 13, 10, fonte, ESCURO); });
          y -= (linhas.length - 1) * 13;
        });
      }

      // ----- rodapé em todas as páginas
      var paginas = pdf.getPages();
      paginas.forEach(function (pg, i) {
        pg.drawLine({ start: { x: M, y: M + 14 }, end: { x: W - M, y: M + 14 }, thickness: 0.6, color: LINHA });
        var rod = 'Guarde este certificado e apresente-o junto com o óculos para usar a garantia.';
        pg.drawText(limpo(rod), { x: M, y: M, size: 8.5, font: fonte, color: SUAVE });
        var pg2 = 'Página ' + (i + 1) + ' de ' + paginas.length;
        pg.drawText(limpo(pg2), { x: W - M - fonte.widthOfTextAtSize(limpo(pg2), 8.5), y: M, size: 8.5, font: fonte, color: SUAVE });
      });
      return pdf.save();
    });
  }

  // ---------- funcionamento como app (service worker)
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(function () {});
})();
</script>
</body>
</html>
