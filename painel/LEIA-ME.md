# Painel de Acompanhamento de Serviços – Ótica

Painel em tela cheia para o monitor da montagem. Mostra cada pedido na coluna da sua etapa, com nome do cliente, nº do pedido, **dias parado na etapa**, dias desde a venda e data prometida. O painel só lê o banco: você continua mudando os status no seu sistema e a tela acompanha sozinha (a cada ~20 s).

## Como funciona

```
 Seu sistema  ──grava status──▶  Banco SQL
                                    │  (consulta somente leitura a cada 20 s)
                                    ▼
                         server.js (Node.js) ──▶ http://IP:3000
                                    │
                                    ▼
                   Monitor da montagem (navegador em tela cheia)
```

**Colunas** (configuráveis em `config.js`):

| Coluna do painel | Status no sistema (tblStatus) |
|---|---|
| Fazer pedido no laboratório | 1 · Realizado |
| Aguardando lente | 2 · Laboratório (e 4 · Trânsito, se um dia for usado) |
| Em montagem | 3 · Montagem |
| Pronto · na loja | 5 · Em Loja |
| *(Entregue)* | 6 · Entregue: não vira coluna, aparece como contador "Entregues hoje" |

**Cores dos cartões:** verde = no prazo; amarelo = atenção; vermelho = parado há muito tempo na etapa **ou** passou da data prometida (etiqueta ATRASADO). Os limites de dias de cada etapa ficam em `config.js` (`atencao` / `critico`). Pedidos que acabaram de mudar de etapa piscam em azul com a etiqueta NOVO. Se uma coluna tiver mais pedidos do que cabe na tela, ela rola sozinha. Os mais antigos ficam no topo.

---

## Passo a passo de instalação

### 1. Instalar o Node.js
No computador que vai rodar o servidor (pode ser o próprio servidor do sistema ou qualquer PC sempre ligado na rede), baixe e instale a versão **LTS** em https://nodejs.org.

### 2. Copiar a pasta e testar em modo demonstração
Copie a pasta `painel-otica` para, por exemplo, `C:\painel-otica`. Dê dois cliques em `iniciar-servidor.bat` e abra `http://localhost:3000` no navegador. Vão aparecer pedidos fictícios (`modoDemo: true`).

### 3. Instalar o driver do seu banco
Abra o Prompt de Comando na pasta do painel e rode **apenas um**:

```
npm install mssql      (SQL Server)
npm install mysql2     (MySQL / MariaDB)
npm install pg         (PostgreSQL)
```

### 4. Criar um usuário somente leitura (recomendado)
Assim o painel nunca consegue alterar nada no sistema. Exemplo para **SQL Server**:

```sql
CREATE LOGIN painel_leitura WITH PASSWORD = 'UmaSenhaForte!2026';
USE SISTEMA_OTICA;
CREATE USER painel_leitura FOR LOGIN painel_leitura;
ALTER ROLE db_datareader ADD MEMBER painel_leitura;
```

*(No SQL Server, o login por usuário e senha precisa estar ativo: “SQL Server and Windows Authentication mode”, e o TCP/IP habilitado no SQL Server Configuration Manager.)*

### 5. Ajustar o `config.js`
Abra o `config.js` no Bloco de Notas e preencha:

1. **`banco`**: servidor, nome do banco, usuário e senha.
2. **`consulta`**: troque os nomes de tabelas e colunas pelos do seu sistema, **mantendo os apelidos** (`AS pedido`, `AS cliente`, `AS status`, `AS data_venda`, `AS data_status`, `AS data_prevista`, `AS observacao`).
3. **`mapaStatus`**: escreva os status exatamente como aparecem no seu sistema (ou os códigos numéricos) e diga para qual coluna cada um vai.
4. **`modoDemo: false`**.

Reinicie o servidor (feche a janela e abra o `iniciar-servidor.bat` de novo). Se algum status do banco não estiver no `mapaStatus`, ele aparece no rodapé da tela como “⚠ Status sem tradução” e também na janela do servidor. Basta acrescentá-lo.

#### Sobre a coluna `data_status` (dias na etapa)
O ideal é saber **quando** o pedido entrou no status atual. Se o seu sistema:
- **tem um campo de data da última alteração** no próprio pedido: use-o direto;
- **tem uma tabela de histórico de status**: pegue a data mais recente, assim:

```sql
SELECT p.NumeroPedido AS pedido, c.Nome AS cliente, p.Status AS status,
       p.DataVenda AS data_venda,
       (SELECT MAX(h.DataHora) FROM HistoricoStatus h WHERE h.PedidoId = p.Id) AS data_status,
       p.DataPrevistaEntrega AS data_prevista
FROM Pedidos p JOIN Clientes c ON c.Id = p.ClienteId
WHERE p.Status <> 'Entregue' OR p.DataVenda >= DATEADD(day, -60, GETDATE())
```

- **não guarda essa data**: deixe sem `data_status`. O painel usa a data da venda e o número passa a significar “dias desde a venda”.

*Diferenças de SQL:* no MySQL use `CURDATE()` no lugar de `CAST(GETDATE() AS date)`; no PostgreSQL use `CURRENT_DATE`.

### 6. Monitor da montagem
O monitor precisa de algo que abra um navegador: um mini PC, um notebook velho, ou uma Smart TV / TV box com navegador.
- **PC com Windows:** edite `abrir-monitor.bat` e troque `localhost` pelo IP do computador do servidor (ex.: `http://192.168.0.10:3000`). Ele abre o Chrome ou o Edge em tela cheia.
- **Smart TV / TV box:** abra o endereço `http://IP-DO-SERVIDOR:3000` no navegador da TV.

Para descobrir o IP do servidor, rode `ipconfig` no Prompt de Comando e procure “Endereço IPv4”. Se o monitor não conseguir abrir o painel, libere a porta 3000 no Firewall do Windows do servidor.

### 7. Ligar sozinho quando o computador liga
Aperte `Win + R`, digite `shell:startup` e coloque ali **atalhos** para:
- `iniciar-servidor.bat` (no PC servidor);
- `abrir-monitor.bat` (no PC do monitor).

Desative a suspensão de tela e o descanso de tela no PC do monitor.

---

## Arquivos

| Arquivo | Para que serve |
|---|---|
| `config.js` | **Tudo que você ajusta:** conexão, consulta SQL, status, colunas, prazos |
| `server.js` | Servidor: consulta o banco e entrega os dados para a tela |
| `db.js` | Conexão com SQL Server, MySQL ou PostgreSQL |
| `demo.js` | Pedidos fictícios para o modo demonstração |
| `public/index.html` | A tela do painel |
| `iniciar-servidor.bat` | Inicia o servidor (e reinicia sozinho se cair) |
| `abrir-monitor.bat` | Abre o painel em tela cheia no monitor |

## Se der problema

| Sintoma | O que verificar |
|---|---|
| Faixa vermelha “Sem conexão com o banco” | Usuário/senha, nome do servidor, TCP/IP do SQL Server, firewall da porta 1433. O erro exato aparece na janela do servidor. A tela continua mostrando os últimos dados que conseguiu ler. |
| “Driver não instalado” | Rode o `npm install` do passo 3 dentro da pasta do painel |
| Painel vazio | Rode a consulta do `config.js` direto no SQL Server Management Studio e veja se retorna linhas; confira o `mapaStatus` |
| Dias errados em 1 | Verifique se as datas do banco estão no horário local |

## Ideias para depois
- Contar só dias úteis (pular domingos e feriados).
- Destacar mais a coluna “Em montagem”, que é a do setor onde fica o monitor.
- Separar por loja, se houver mais de uma.
- Som discreto quando um pedido chega em “Lente chegou”.
