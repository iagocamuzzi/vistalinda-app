// Conexão com o banco. Só o driver do tipo escolhido precisa estar instalado:
//   SQL Server -> npm install mssql
//   MySQL      -> npm install mysql2
//   Postgres   -> npm install pg

function carregarDriver(nome) {
  try {
    return require(nome);
  } catch (e) {
    throw new Error(
      `Driver "${nome}" não instalado. Na pasta do painel, rode: npm install ${nome.split('/')[0]}`
    );
  }
}

// Falhas passageiras de rede: vale tentar de novo
const ERROS_DE_REDE = new Set([
  'ECONNRESET', 'ETIMEDOUT', 'ECONNREFUSED', 'EPIPE', 'EAI_AGAIN', 'ENOTFOUND',
  'PROTOCOL_CONNECTION_LOST', 'PROTOCOL_SEQUENCE_TIMEOUT', 'ER_CON_COUNT_ERROR',
]);

function criarConexao(cfg) {
  switch (cfg.tipo) {
    case 'mssql': {
      const sql = carregarDriver('mssql');
      let pool = null;
      return {
        async consultar(texto) {
          if (!pool) {
            pool = await new sql.ConnectionPool({
              server: cfg.servidor,
              port: cfg.instancia ? undefined : cfg.porta,
              database: cfg.nomeBanco,
              user: cfg.usuario,
              password: cfg.senha,
              options: {
                instanceName: cfg.instancia || undefined,
                encrypt: false,
                trustServerCertificate: true,
                useUTC: false, // datas no horário local da ótica
              },
              pool: { max: 2 },
              connectionTimeout: 10000,
              requestTimeout: 15000,
            }).connect();
          }
          try {
            const r = await pool.request().query(texto);
            return r.recordset;
          } catch (e) {
            try { await pool.close(); } catch (_) {}
            pool = null; // reconecta na próxima tentativa
            throw e;
          }
        },
      };
    }

    case 'mysql': {
      const mysql = carregarDriver('mysql2/promise');
      const opcoes = {
        host: cfg.servidor,
        port: cfg.porta,
        database: cfg.nomeBanco,
        user: cfg.usuario,
        password: cfg.senha,
        connectTimeout: 15000,
        dateStrings: false,
      };

      // Abre uma conexão nova a cada consulta e fecha logo depois.
      // (Conexões paradas costumam ser derrubadas pelo servidor/rede -> ECONNRESET)
      async function umaVez(texto) {
        const conn = await mysql.createConnection(opcoes);
        try {
          await conn.query('SET time_zone = ?', [cfg.fusoHorario || '-03:00']); // horário da ótica
          const [linhas] = await conn.query({ sql: texto, timeout: 20000 });
          return linhas;
        } finally {
          conn.end().catch(() => conn.destroy());
        }
      }

      return {
        async consultar(texto) {
          try {
            return await umaVez(texto);
          } catch (e) {
            if (!ERROS_DE_REDE.has(e.code)) throw e;
            await new Promise((r) => setTimeout(r, 3000)); // espera 3 s e tenta de novo
            return umaVez(texto);
          }
        },
      };
    }

    case 'postgres': {
      const { Pool } = carregarDriver('pg');
      const pool = new Pool({
        host: cfg.servidor,
        port: cfg.porta,
        database: cfg.nomeBanco,
        user: cfg.usuario,
        password: cfg.senha,
        max: 2,
      });
      return {
        async consultar(texto) {
          const r = await pool.query(texto);
          return r.rows;
        },
      };
    }

    default:
      throw new Error(`Tipo de banco desconhecido: "${cfg.tipo}". Use mssql, mysql ou postgres.`);
  }
}

module.exports = { criarConexao };
