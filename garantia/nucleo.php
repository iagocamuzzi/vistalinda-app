<?php
// =====================================================================
//  FUNÇÕES COMPARTILHADAS DO APP VISTA LINDA
//  Consulta de pedido, proteção contra tentativas e notificações push.
//  Não precisa editar este arquivo.
// =====================================================================

date_default_timezone_set('America/Sao_Paulo');   // horário da ótica

// ---------------------------------------------------------------- texto e datas
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function soDigitos($s) { return preg_replace('/\D+/', '', (string)$s); }

function dataValida($v) { return $v && strpos((string)$v, '0000-00-00') !== 0 && strtotime($v); }
function dataBR($v) { return dataValida($v) ? date('d/m/Y', strtotime($v)) : ''; }

// soma meses sem "pular" de mês (31/01 + 1 mês = 28/02 ou 29/02)
function somarMeses($data, $meses) {
    $t = strtotime($data);
    $a = (int)date('Y', $t); $m = (int)date('n', $t) + (int)$meses; $d = (int)date('j', $t);
    $a += intdiv($m - 1, 12); $m = ($m - 1) % 12 + 1;
    $d = min($d, (int)date('t', mktime(0, 0, 0, $m, 1, $a)));
    return sprintf('%04d-%02d-%02d', $a, $m, $d);
}

function primeiroNome($nome) {
    $partes = preg_split('/\s+/', trim((string)$nome));
    $p = $partes[0] ?? '';
    if (function_exists('mb_convert_case')) return mb_convert_case($p, MB_CASE_TITLE, 'UTF-8');
    return ucfirst(strtolower($p));
}
function linkWhats($numero, $texto = '') {
    $d = soDigitos($numero);
    if ($d === '') return '';
    if (strlen($d) <= 11) $d = '55' . $d;
    return 'https://wa.me/' . $d . ($texto !== '' ? '?text=' . rawurlencode($texto) : '');
}
function enderecoLoja($l) {
    return trim(implode(', ', array_filter([
        trim(($l['endlog'] ?? '') . ' ' . ($l['endnum'] ?? '')), $l['endbai'] ?? '', $l['endcid'] ?? '',
    ])));
}

// ---------------------------------------------------------------- garantia da armação
// minúsculas e sem acento, para comparar palavras
function textoSimples($t) {
    $t = function_exists('mb_strtolower') ? mb_strtolower((string)$t, 'UTF-8') : strtolower((string)$t);
    return strtr($t, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','ê'=>'e','è'=>'e','ë'=>'e','í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
                      'ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o','ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n']);
}
// Regra de garantia da armação pelo que está escrito no campo "Armação" do pedido.
// A primeira regra (config 'garantia_armacao_regras') que tiver alguma das palavras vale;
// nenhuma combinou = prazo padrão 'garantia_armacao_meses'. Sem 'exato', basta conter a palavra inteira.
// Com 'exato' => true, o campo inteiro precisa ser igual à palavra (ex.: só "SOLAR").
function garantiaArmacao($cfg, $arm) {
    $campo = trim(preg_replace('/[^a-z0-9]+/', ' ', textoSimples($arm)));
    $txt = ' ' . $campo . ' ';
    foreach (($cfg['garantia_armacao_regras'] ?? []) as $regra) {
        foreach (($regra['palavras'] ?? []) as $palavra) {
            $p = trim(preg_replace('/[^a-z0-9]+/', ' ', textoSimples($palavra)));
            $combina = !empty($regra['exato']) ? ($campo === $p) : (strpos($txt, ' ' . $p . ' ') !== false);
            if ($p !== '' && $combina) {
                return ['meses' => (int)($regra['meses'] ?? 0), 'nome' => $regra['nome'] ?? '', 'aviso' => $regra['aviso'] ?? ''];
            }
        }
    }
    return ['meses' => (int)($cfg['garantia_armacao_meses'] ?? 0), 'nome' => '', 'aviso' => ''];
}
function textoMeses($n) { return $n == 1 ? '1 mês' : $n . ' meses'; }

// ---------------------------------------------------------------- banco de dados
function conectar($cfg) {
    static $pdo = null;
    if ($pdo) return $pdo;
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 8];
    if (!empty($cfg['dsn_teste'])) return $pdo = new PDO($cfg['dsn_teste'], null, null, $opts);
    $b = $cfg['banco'];
    $pdo = new PDO("mysql:host={$b['servidor']};dbname={$b['nome']};charset=utf8", $b['usuario'], $b['senha'], $opts);
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}

// ---------------------------------------------------------------- limite de tentativas erradas (por IP)
function arquivoLimite() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    return rtrim(sys_get_temp_dir(), '/\\') . '/vlapp_' . md5($ip . 'vl') . '.json';
}
function errosRecentes($janelaSeg) {
    $f = arquivoLimite();
    $lista = is_file($f) ? json_decode((string)@file_get_contents($f), true) : [];
    if (!is_array($lista)) $lista = [];
    $agora = time();
    return array_values(array_filter($lista, function ($t) use ($agora, $janelaSeg) { return $t > $agora - $janelaSeg; }));
}
function registrarErro($janelaSeg) {
    $lista = errosRecentes($janelaSeg);
    $lista[] = time();
    @file_put_contents(arquivoLimite(), json_encode($lista), LOCK_EX);
}

// Lê um pedido pelo número (sem conferir o celular). Devolve a linha ou null. Erro de banco = exceção.
function buscarPedido($cfg, $numero) {
    $st = conectar($cfg)->prepare(
            'SELECT p.co, p.cliente, p.status, p.dataco, p.dtstatus, p.dtprev, p.cel, p.tel, p.arm,
                    p.vlr, p.obsolhos,
                    COALESCE(NULLIF(TRIM(p.tipoutro), \'\'), t.ntipo)        AS tipo_desc,
                    COALESCE(NULLIF(TRIM(p.matoutro), \'\'), m.nmat)         AS material_desc,
                    COALESCE(NULLIF(TRIM(p.tratoutro), \'\'), tr.ntrat)      AS tratamento_desc,
                    l.nloja, l.endlog, l.endnum, l.endbai, l.endcid, l.enduf, l.endcep,
                    l.telefone, l.whatsapp, l.email AS loja_email
               FROM tblPedidos p
               LEFT JOIN tblLojas l        ON l.idloja = p.loja
               LEFT JOIN tblTipos t        ON t.idt    = p.tipo
               LEFT JOIN tblMateriais m    ON m.idm    = p.material
               LEFT JOIN tblTratamentos tr ON tr.idt   = p.tratamento
              WHERE p.co = ?'
        );
    $st->execute([(int)soDigitos($numero)]);
    $linha = $st->fetch();
    return $linha ?: null;
}

// Consulta um pedido conferindo os 4 últimos dígitos do celular (ou do telefone).
// Devolve [pedido ou null, mensagem de erro].
function consultarPedido($cfg, $numero, $fim) {
    $numero = soDigitos($numero); $fim = soDigitos($fim);
    $janelaSeg = (int)$cfg['janela_minutos'] * 60;
    if (count(errosRecentes($janelaSeg)) >= (int)$cfg['max_tentativas_erradas']) {
        return [null, 'Muitas tentativas. Aguarde alguns minutos e tente novamente.'];
    }
    if ($numero === '' || strlen($numero) > 10 || strlen($fim) !== 4) {
        return [null, 'Digite o número do pedido e os 4 últimos dígitos do celular.'];
    }
    try {
        $linha = buscarPedido($cfg, $numero);
        if ($linha) {
            foreach ([$linha['cel'], $linha['tel']] as $fone) {
                $d = soDigitos($fone);
                if (strlen($d) >= 4 && substr($d, -4) === $fim) return [$linha, ''];
            }
        }
        // mesma mensagem para "não existe" e "celular não confere" (protege os outros clientes)
        registrarErro($janelaSeg);
        sleep(1);
        return [null, 'Não encontramos um pedido com esses dados. Confira o número do pedido e os 4 últimos dígitos do celular cadastrado.'];
    } catch (Throwable $e) {
        error_log('[app-vl] ' . $e->getMessage());
        return [null, 'Não foi possível consultar agora. Tente novamente em alguns minutos.'];
    }
}

// ---------------------------------------------------------------- pasta de dados (inscrições e chaves)
// Os arquivos começam com uma linha PHP que encerra a execução: mesmo se alguém achar o endereço, não consegue ler.
function pastaDados($cfg) {
    $p = rtrim($cfg['pasta_dados'] ?? (__DIR__ . '/dados'), '/\\');
    if (!is_dir($p)) @mkdir($p, 0700, true);
    if (!is_file("$p/.htaccess")) @file_put_contents("$p/.htaccess", "Require all denied\n");
    if (!is_file("$p/index.html")) @file_put_contents("$p/index.html", '');
    return $p;
}
function lerProtegido($arquivo, $padrao) {
    if (!is_file($arquivo)) return $padrao;
    $txt = (string)@file_get_contents($arquivo);
    $txt = preg_replace('/^<\?php exit; \?>\s*/', '', $txt);
    $v = json_decode($txt, true);
    return is_array($v) ? $v : $padrao;
}
function gravarProtegido($arquivo, $dados) {
    $tmp = $arquivo . '.tmp';
    if (@file_put_contents($tmp, "<?php exit; ?>\n" . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        throw new RuntimeException('Não foi possível gravar em ' . $arquivo);
    }
    @chmod($tmp, 0600);
    rename($tmp, $arquivo);
}
// Lê, altera e grava a lista de inscrições com trava (evita duas gravações ao mesmo tempo).
function alterarInscricoes($cfg, callable $fn) {
    $pasta = pastaDados($cfg);
    $trava = fopen("$pasta/inscricoes.lock", 'c');
    flock($trava, LOCK_EX);
    try {
        $lista = lerProtegido("$pasta/inscricoes.php", []);
        $resultado = $fn($lista);
        gravarProtegido("$pasta/inscricoes.php", array_values($lista));
        return $resultado;
    } finally {
        flock($trava, LOCK_UN);
        fclose($trava);
    }
}

// ---------------------------------------------------------------- notificações push (Web Push + VAPID)
function b64u($bin) { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function b64uDec($txt) { return base64_decode(strtr($txt, '-_', '+/') . str_repeat('=', (4 - strlen($txt) % 4) % 4)); }

function novaChaveEC() {
    $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$k) throw new RuntimeException('openssl não conseguiu gerar a chave');
    $d = openssl_pkey_get_details($k);
    $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    return [$k, $pub];
}

// Chaves do app para as notificações. Geradas sozinhas na primeira vez e guardadas na pasta de dados.
function chavesVapid($cfg) {
    $arq = pastaDados($cfg) . '/chaves.php';
    $c = lerProtegido($arq, null);
    if ($c && !empty($c['privada']) && !empty($c['publica'])) return $c;
    list($k, $pub) = novaChaveEC();
    openssl_pkey_export($k, $pem);
    $c = ['privada' => $pem, 'publica' => b64u($pub), 'criada' => date('c')];
    gravarProtegido($arq, $c);
    return $c;
}

function pemDePonto($raw65) {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

// assinatura DER (openssl) -> formato r||s de 64 bytes (JWT ES256)
function derParaRS($der) {
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $pos++; $lr = ord($der[$pos]); $pos++; $r = substr($der, $pos, $lr); $pos += $lr;
    $pos++; $ls = ord($der[$pos]); $pos++; $s = substr($der, $pos, $ls);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    return $r . $s;
}

function jwtVapid($endpoint, $chaves, $sub) {
    $u = parse_url($endpoint);
    $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $cab = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $corpo = b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
    $dados = "$cab.$corpo";
    openssl_sign($dados, $assin, openssl_pkey_get_private($chaves['privada']), OPENSSL_ALGO_SHA256);
    return $dados . '.' . b64u(derParaRS($assin));
}

// Criptografia da mensagem (RFC 8291, aes128gcm)
function criptografarPush($texto, $p256dhB64, $authB64) {
    $uaPub = b64uDec($p256dhB64);
    $auth = b64uDec($authB64);
    if (strlen($uaPub) !== 65 || strlen($auth) !== 16) throw new RuntimeException('inscrição inválida');
    list($eph, $asPub) = novaChaveEC();
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(pemDePonto($uaPub)), $eph, 32);
    if ($ecdh === false) throw new RuntimeException('falha no ECDH');
    $prkKey = hash_hmac('sha256', $ecdh, $auth, true);
    $ikm = hash_hmac('sha256', "WebPush: info\0" . $uaPub . $asPub . "\x01", $prkKey, true);
    $salt = random_bytes(16);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
    $tag = '';
    $cifrado = openssl_encrypt($texto . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $cifrado . $tag;
}

// Só aceitamos endereços dos serviços de notificação conhecidos (Google, Apple, Mozilla, Microsoft)
function endpointPermitido($url) {
    $u = parse_url((string)$url);
    if (!$u || ($u['scheme'] ?? '') !== 'https' || empty($u['host'])) return false;
    $host = strtolower($u['host']);
    foreach (['fcm.googleapis.com', 'android.googleapis.com', 'web.push.apple.com', 'push.services.mozilla.com', 'notify.windows.com'] as $ok) {
        if ($host === $ok || substr($host, -strlen('.' . $ok)) === '.' . $ok) return true;
    }
    return false;
}

// Envia uma notificação. Devolve o código HTTP (201 = entregue ao serviço; 404/410 = celular não existe mais).
function enviarPush($cfg, $insc, $msg) {
    $chaves = chavesVapid($cfg);
    $corpo = criptografarPush(json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $insc['p256dh'], $insc['auth']);
    $cab = [
        'Content-Type: application/octet-stream',
        'Content-Encoding: aes128gcm',
        'TTL: 86400',
        'Urgency: normal',
        'Authorization: vapid t=' . jwtVapid($insc['endpoint'], $chaves, $cfg['contato_push']) . ', k=' . $chaves['publica'],
    ];
    if (function_exists('curl_init')) {
        $ch = curl_init($insc['endpoint']);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_HTTPHEADER => $cab,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8]);
        curl_exec($ch);
        $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $cod;
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $cab) . "\r\nContent-Length: " . strlen($corpo),
        'content' => $corpo, 'timeout' => 15, 'ignore_errors' => true]]);
    @file_get_contents($insc['endpoint'], false, $ctx);
    $linha = $http_response_header[0] ?? '';
    return preg_match('/\s(\d{3})\s/', $linha, $m) ? (int)$m[1] : 0;
}

// Monta o aviso de um status (config 'avisos'): devolve [título, texto], ou null = não avisar neste status.
// Cada item pode ser ['título', 'texto'] ou só 'texto' (aí o título é o nome da ótica).
function textoAviso($cfg, $status, $pedido, $loja, $cliente) {
    $modelo = $cfg['avisos'][(int)$status] ?? null;
    if (!$modelo) return null;
    list($titulo, $texto) = is_array($modelo) ? [$modelo[0] ?? $cfg['nome_otica'], $modelo[1] ?? ''] : [$cfg['nome_otica'], $modelo];
    $trocas = ['{pedido}' => $pedido, '{loja}' => trim((string)$loja), '{nome}' => primeiroNome($cliente)];
    $ajusta = function ($t) use ($loja, $trocas) {
        if (trim((string)$loja) === '') $t = str_replace(' na loja {loja}', '', $t);
        return strtr($t, $trocas);
    };
    return [$ajusta($titulo), $ajusta($texto)];
}

// ---------------------------------------------------------------- certificado de garantia
function foneBR($f) {
    $d = soDigitos($f);
    if (strlen($d) === 11) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
    if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
    return trim((string)$f);
}

// Junta tudo o que vai no Certificado de Garantia de um pedido (lido por consultarPedido ou buscarPedido)
function dadosCertificado($cfg, $pedido) {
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
    return [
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
