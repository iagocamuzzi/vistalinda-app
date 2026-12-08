// Servidor do Painel da Ótica
// Consulta o banco a cada X segundos e entrega os dados para a tela do monitor.
// Uso: node server.js

const http = require('http');
const fs = require('fs');
const path = require('path');
const config = require('./config');
const { criarConexao } = require('./db');
const { linhasDemo } = require('./demo');

const PASTA_PUBLICA = path.join(__dirname, 'public');
const ETAPAS_VALIDAS = new Set([...config.etapas.map((e) => e.id), 'ENTREGUE', 'IGNORAR']);

// Normaliza o mapa de status (ignora maiúsculas e espaços nas pontas)
const mapaStatus = {};
for (const [k, v] of Object.entries(config.mapaStatus)) {
  mapaStatus[String(k).trim().toLowerCase()] = v;
  if (!ETAPAS_VALIDAS.has(v)) console.warn(`[config] Status "${k}" aponta para etapa inexistente "${v}"`);
}

const conexao = config.modoDemo ? null : criarConexao(config.banco);

// ---------------- utilidades de data ----------------
function paraData(v) {
  if (v === null || v === undefined || v === '') return null;
  if (v instanceof Date) return isNaN(v) ? null : v;
  const s = String(v).trim();
  // 'AAAA-MM-DD' sozinho seria lido como UTC (e cairia no dia anterior no Brasil)
  const d = /^\d{4}-\d{2}-\d{2}$/.test(s) ? new Date(s + 'T00:00:00') : new Date(s);
  return isNaN(d) ? null : d;
}
function inicioDoDia(d) {
  const x = new Date(d);
  x.setHours(0, 0, 0, 0);
  return x;
}
function diasEntre(antes, depois) {
  return Math.round((inicioDoDia(depois) - inicioDoDia(antes)) / 86400000);
}
function formatarNome(nome) {
  const limpo = String(nome || '').trim().replace(/\s+/g, ' ');
  if (config.formatoNome !== 'primeiro_e_inicial') return limpo;
  const partes = limpo.split(' ');
  return partes.length > 1 ? `${partes[0]} ${partes[partes.length - 1][0]}.` : limpo;
}

// ---------------- processamento ----------------
function processar(linhas) {
  const hoje = new Date();
  const pedidos = [];
  const naoMapeados = new Set();
  let entreguesHoje = 0;

  for (const l of linhas) {
    const statusOriginal = String(l.status ?? '').trim();
    const etapa = mapaStatus[statusOriginal.toLowerCase()];
    if (!etapa) {
      naoMapeados.add(statusOriginal || '(vazio)');
      continue;
    }
    if (etapa === 'IGNORAR') continue;
    const dataVenda = paraData(l.data_venda);
    const dataStatus = paraData(l.data_status) || dataVenda;

    if (etapa === 'ENTREGUE') {
      if (dataStatus && diasEntre(dataStatus, hoje) === 0) entreguesHoje++;
      continue;
    }

    const dataPrevista = paraData(l.data_prevista);
    pedidos.push({
      pedido: String(l.pedido ?? ''),
      cliente: formatarNome(l.cliente),
      etapa,
      observacao: l.observacao ? String(l.observacao).trim() : '',
      loja: l.loja ? String(l.loja).trim() : '',
      dataVenda: dataVenda ? dataVenda.toISOString() : null,
      dataPrevista: dataPrevista ? dataPrevista.toISOString() : null,
      diasNaEtapa: dataStatus ? Math.max(0, diasEntre(dataStatus, hoje)) : null,
      diasTotal: dataVenda ? Math.max(0, diasEntre(dataVenda, hoje)) : null,
      atrasado: !!(dataPrevista && etapa !== 'PRONTO' && diasEntre(dataPrevista, hoje) > 0),
    });
  }
  return { pedidos, entreguesHoje, naoMapeados: [...naoMapeados] };
}

// ---------------- ciclo de consulta (com cache) ----------------
let estado = {
  pedidos: [],
  entreguesHoje: 0,
  naoMapeados: [],
  atualizadoEm: null, // última consulta com sucesso
  erro: null,
};

const FALHAS_PARA_AVISAR = 3; // só mostra a faixa vermelha depois de 3 falhas seguidas (~1 min)
let falhasSeguidas = 0;

async function atualizar() {
  const hora = new Date().toLocaleTimeString('pt-BR');
  try {
    const linhas = config.modoDemo ? linhasDemo() : await conexao.consultar(config.consulta);
    estado = { ...processar(linhas), atualizadoEm: new Date().toISOString(), erro: null };
    verSeMudouStatus(linhas);
    if (falhasSeguidas > 0) console.log(`[${hora}] Conexão com o banco restabelecida.`);
    falhasSeguidas = 0;
    if (estado.naoMapeados.length) {
      console.warn('[aviso] Status sem tradução no config.js:', estado.naoMapeados.join(', '));
    }
  } catch (e) {
    // mantém os últimos dados bons na tela
    falhasSeguidas++;
    if (falhasSeguidas >= FALHAS_PARA_AVISAR) estado.erro = e.message;
    console.error(`[${hora}] Falha ao consultar o banco (${falhasSeguidas}ª seguida): ${e.code || e.message}`);
  }
}

// ---------------- servidor HTTP ----------------
const TIPOS = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css',
  '.png': 'image/png', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml', '.ico': 'image/x-icon' };

const servidor = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://x');

  if (url.pathname === '/api/painel') {
    res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' });
    res.end(JSON.stringify({
      nomeOtica: config.nomeOtica,
      intervaloTelaSegundos: config.intervaloTelaSegundos,
      etapas: config.etapas,
      modoDemo: !!config.modoDemo,
      ...estado,
    }));
    return;
  }

  const arquivo = path.normalize(path.join(PASTA_PUBLICA, url.pathname === '/' ? 'index.html' : url.pathname));
  if (!arquivo.startsWith(PASTA_PUBLICA)) { res.writeHead(403); res.end(); return; }
  fs.readFile(arquivo, (err, dados) => {
    if (err) { res.writeHead(404); res.end('Não encontrado'); return; }
    res.writeHead(200, { 'Content-Type': TIPOS[path.extname(arquivo)] || 'application/octet-stream' });
    res.end(dados);
  });
});

// ---------------- avisos do app do cliente
// O painel chama a verificação dos avisos (verificar.php) do app:
//  - na hora em que percebe que algum pedido mudou de status (a cada consulta ao banco, ~20 s);
//  - e também a cada X minutos, como garantia.
let verificando = false, verificarDeNovo = false;
function pedirVerificacao(cfg) {
  const url = cfg.url;
  if (typeof fetch === 'function') {
    const ctrl = new AbortController();
    const t = setTimeout(() => ctrl.abort(), 60000);
    return fetch(url, { signal: ctrl.signal })
      .then((r) => r.text().then((txt) => ({ cod: r.status, txt })))
      .finally(() => clearTimeout(t));
  }
  return new Promise((ok, falha) => {
    const mod = url.startsWith('https') ? require('https') : require('http');
    mod.get(url, { timeout: 60000 }, (r) => {
      let txt = ''; r.on('data', (c) => (txt += c)); r.on('end', () => ok({ cod: r.statusCode, txt }));
    }).on('error', falha);
  });
}
function chamarVerificacaoAvisos() {
  const cfg = config.avisosApp;
  if (!cfg || !cfg.url) return;
  if (verificando) { verificarDeNovo = true; return; }   // já está chamando: chama de novo ao terminar
  verificando = true;
  const hora = new Date().toLocaleTimeString('pt-BR');
  pedirVerificacao(cfg)
    .then(({ cod, txt }) => {
      // só escreve na janela quando enviou algum aviso ou deu problema
      if (cod !== 200 || /enviados: [1-9]|falhas: [1-9]|ERRO/.test(txt)) console.log(`[${hora}] Avisos do app (${cod}): ${txt.trim()}`);
    })
    .catch((e) => console.error(`[${hora}] Avisos do app: não consegui chamar a verificação (${e.message})`))
    .finally(() => {
      verificando = false;
      if (verificarDeNovo) { verificarDeNovo = false; chamarVerificacaoAvisos(); }
    });
}
// compara o status de cada pedido com a consulta anterior
let statusAnterior = null;
function verSeMudouStatus(linhas) {
  if (!config.avisosApp || !config.avisosApp.url) return;
  const atual = new Map(linhas.map((l) => [String(l.pedido), String(l.status ?? '').trim()]));
  if (statusAnterior) {
    for (const [pedido, st] of atual) {
      if (statusAnterior.has(pedido) && statusAnterior.get(pedido) !== st) { chamarVerificacaoAvisos(); break; }
    }
  }
  statusAnterior = atual;
}
if (config.avisosApp && config.avisosApp.url) {
  setTimeout(chamarVerificacaoAvisos, 15000);
  setInterval(chamarVerificacaoAvisos, Math.max(1, config.avisosApp.intervaloMinutos || 10) * 60000);
}

atualizar().then(() => {
  setInterval(atualizar, Math.max(5, config.intervaloConsultaSegundos) * 1000);
  servidor.listen(config.porta, '0.0.0.0', () => {
    console.log('==============================================');
    console.log(` Painel da Ótica rodando ${config.modoDemo ? '(MODO DEMONSTRAÇÃO)' : ''}`);
    console.log(` Neste computador:  http://localhost:${config.porta}`);
    console.log(` Em outro (monitor): http://IP-DESTE-PC:${config.porta}`);
    if (config.avisosApp && config.avisosApp.url) console.log(' Avisos do app: na hora da mudança de status (+ garantia a cada ' + (config.avisosApp.intervaloMinutos || 10) + ' min)');
    console.log('==============================================');
  });
});
