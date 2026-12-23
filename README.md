# Vista Linda: painel de produção e app do cliente

Sistemas de apoio da ótica Vista Linda, ligados ao banco de pedidos (MySQL):

| Pasta | O que é | Onde roda |
|---|---|---|
| `painel/` | Painel de produção para a TV da montagem (Node.js) | Computador da loja |
| `app/` | App do cliente (PWA): pedido, garantia, cuidados, lojas, novidades | Hospedagem com PHP e HTTPS |
| `garantia/` | Página interna da loja: Certificado de Garantia pelo número do pedido (com senha); lê banco e regras do `app/config.php` | Hospedagem com PHP |
| `docs/` | Demonstração do app com dados fictícios | GitHub Pages |

## ⚠ Senhas nunca vão para o GitHub
Os arquivos com os dados do banco ficam **só nos computadores e na hospedagem**. Eles estão bloqueados no `.gitignore`:
- `app/config.php`
- `painel/config.js`
- `garantia/config.php` (senha da página interna)

No repositório só existem os modelos `config.exemplo.php` e `config.exemplo.js`, sem senha e sem endereço do banco.

## Demonstração (GitHub Pages)
A pasta `docs/` é uma cópia do app com dados fictícios. Ela funciona sem servidor: a consulta é simulada no navegador (pedido **12345**, dígitos **1234**). Serve para ver o visual, testar a instalação no celular e mostrar para a equipe.

**Para ativar:** no GitHub, abra **Settings → Pages**. Em *Build and deployment*, escolha **Deploy from a branch**, depois a branch **main** e a pasta **/docs**, e clique em **Save**. Em alguns minutos o endereço aparece no topo dessa mesma página.

O GitHub Pages **não roda PHP**. Por isso, a versão real do app (com a consulta no banco) precisa de uma hospedagem com PHP.

## App do cliente (`app/`)
1. Copie `config.exemplo.php` para `config.php` e preencha os dados do banco e os itens marcados com `>>> CONFIRME <<<`.
2. Envie a pasta para uma hospedagem com **PHP e HTTPS**.
3. Veja os detalhes no `app/LEIA-ME.md`.

## Painel de produção (`painel/`)
1. Instale o Node.js (LTS) e rode `npm install mysql2` dentro da pasta.
2. Copie `config.exemplo.js` para `config.js` e preencha os dados do banco.
3. Rode `iniciar-servidor.bat`. Os detalhes estão no `painel/LEIA-ME.md`.

## Atualizar a demonstração
A pasta `docs/` é gerada a partir do `app/`. Quando o app mudar, peça para gerar a demonstração de novo.
