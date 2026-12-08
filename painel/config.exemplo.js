// =====================================================================
//  CONFIGURAÇÃO DO PAINEL DA ÓTICA
//  Este é o ÚNICO arquivo que você precisa editar para ligar o painel
//  no seu banco de dados.
// =====================================================================

module.exports = {
  // Nome que aparece no topo do painel
  nomeOtica: 'Ótica Visão',

  // Porta do servidor. No monitor, abra: http://IP-DO-SERVIDOR:3000
  porta: 3000,

  // true  = mostra pedidos fictícios (para testar a tela sem banco)
  // false = lê os pedidos do seu banco SQL
  modoDemo: true,

  // De quantos em quantos segundos o servidor consulta o banco
  intervaloConsultaSegundos: 20,

  // De quantos em quantos segundos a tela busca dados novos no servidor
  intervaloTelaSegundos: 15,

  // Como mostrar o nome do cliente no monitor:
  //  'completo'            -> Maria Aparecida Souza
  //  'primeiro_e_inicial'  -> Maria S.   (mais discreto / LGPD)
  formatoNome: 'completo',

  // ------------------------------------------------------------------
  //  CONEXÃO COM O BANCO
  //  tipo: 'mssql' (SQL Server) | 'mysql' (MySQL/MariaDB) | 'postgres'
  // ------------------------------------------------------------------
  banco: {
    tipo: 'mysql',
    servidor: 'ENDERECO-DO-BANCO.mysql.dbaas.com.br',
    instancia: '',                // ex.: 'SQLEXPRESS' (só SQL Server, se usar instância nomeada)
    porta: 3306,                  // 1433 SQL Server | 3306 MySQL | 5432 Postgres
    nomeBanco: 'NOME-DO-BANCO',
    usuario: 'painel_leitura',    // recomendado: usuário SOMENTE LEITURA
    senha: 'troque-esta-senha',
    fusoHorario: '-03:00',        // horário de Brasília
  },

  // ------------------------------------------------------------------
  //  CONSULTA SQL
  //  Adapte os nomes de tabelas/colunas ao seu sistema, mas MANTENHA os
  //  apelidos (AS ...) da esquerda, porque o painel depende deles:
  //
  //   pedido         número do pedido / OS              (obrigatório)
  //   cliente        nome do cliente                     (obrigatório)
  //   status         status atual, como está no sistema  (obrigatório)
  //   data_venda     data da venda                       (obrigatório)
  //   data_status    data em que entrou no status atual  (opcional, recomendado)
  //   data_prevista  data prometida ao cliente           (opcional)
  //   observacao     ex.: tipo de lente / armação        (opcional)
  //
  //  Dica: filtre para trazer só o que está em andamento + o que foi
  //  entregue hoje (para o contador "Entregues hoje").
  // ------------------------------------------------------------------
  consulta: `
    SELECT
      p.co          AS pedido,
      p.cliente     AS cliente,
      p.status      AS status,        -- código (1 a 6), traduzido em mapaStatus
      p.dataco      AS data_venda,
      p.dtstatus    AS data_status,
      p.dtprev      AS data_prevista,
      l.nloja       AS loja,
      CONCAT_WS(' · ',
        COALESCE(NULLIF(p.tipoutro, ''), t.ntipo),
        COALESCE(NULLIF(p.matoutro, ''), m.nmat),
        NULLIF(p.lab, '')
      )             AS observacao
    FROM tblPedidos p
    LEFT JOIN tblLojas     l ON l.idloja   = p.loja
    LEFT JOIN tblTipos     t ON t.idt      = p.tipo
    LEFT JOIN tblMateriais m ON m.idm      = p.material
    WHERE p.dataco >= CURDATE() - INTERVAL 180 DAY      -- ignora pedidos muito antigos
      AND (p.status <> 6                                -- em andamento
           OR p.dtstatus >= CURDATE())                  -- ou entregue hoje (contador)
      -- AND p.loja = 1                                 -- descomente para mostrar só uma loja
  `,

  // ------------------------------------------------------------------
  //  TRADUÇÃO DOS STATUS
  //  À esquerda: o texto (ou código) exatamente como está no seu sistema.
  //  À direita: a etapa do painel. Maiúsculas/minúsculas e espaços
  //  nas pontas são ignorados. Pode colocar vários status na mesma etapa.
  // ------------------------------------------------------------------
  mapaStatus: {
    '1': 'AGUARDANDO_LAB',    // Realizado
    '2': 'AGUARDANDO_LENTE',  // Laboratório
    '3': 'MONTAGEM',          // Montagem
    '4': 'AGUARDANDO_LENTE',  // Trânsito (lente vindo do laboratório; não usado hoje)
    '5': 'PRONTO',            // Em Loja
    '6': 'ENTREGUE',          // Entregue
  },


  // ------------------------------------------------------------------
  //  COLUNAS DO PAINEL (na ordem em que aparecem)
  //  atencao / critico = nº de dias NA ETAPA para o cartão ficar
  //  amarelo / vermelho. Ajuste aos prazos reais da sua ótica.
  //  "ENTREGUE" não vira coluna: aparece só como contador no rodapé.
  // ------------------------------------------------------------------
  etapas: [
    { id: 'AGUARDANDO_LAB',   titulo: 'Fazer pedido no laboratório', cor: '#8b5cf6', atencao: 1, critico: 2 },
    { id: 'AGUARDANDO_LENTE', titulo: 'Aguardando lente',            cor: '#3b82f6', atencao: 5, critico: 8 },
    { id: 'MONTAGEM',         titulo: 'Em montagem',                 cor: '#f59e0b', atencao: 1, critico: 2 },
    { id: 'PRONTO',           titulo: 'Pronto · na loja',            cor: '#22c55e', atencao: 7, critico: 15 },
  ],


  // ------------------------------------------------------------------
  //  AVISOS DO APP DO CLIENTE
  //  O painel chama esta página a cada X minutos para enviar as notificações.
  //  Para desligar, apague este bloco ou deixe url: ''.
  // ------------------------------------------------------------------
  avisosApp: {
    url: '',   // ex.: 'https://oticavistalinda.com.br/app/verificar.php?chave=SUA_CHAVE'
    intervaloMinutos: 10,
  },
};
