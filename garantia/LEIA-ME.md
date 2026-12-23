# Página interna de Certificados de Garantia (/garantia)

Página para a equipe emitir e imprimir o Certificado de Garantia na loja, consultando **só pelo número do pedido**.

- Endereço: https://oticavistalinda.com.br/garantia/
- **Configuração num lugar só:** banco, nome da ótica, CNPJ e regras de garantia são lidos do `app/config.php`. Esta página só lê esse arquivo e não altera nada no `/app`. O código, a logomarca e o gerador de PDF ficam nesta pasta.
- Protegida por **senha da loja**. Depois de 5 senhas erradas, o computador espera 15 minutos. O computador fica conectado por 10 horas.
- Não aparece no Google (noindex).

## Arquivos
| Arquivo | Para que serve |
|---|---|
| `config.php` | **Senha da página.** O resto vem do `app/config.php` |
| `index.php` | A página |
| `nucleo.php` | Consulta ao banco e regras de garantia |
| `js/` | Gerador do PDF (pdf-lib) |
| `icones/` | Logomarca do certificado |

## Instalação
1. No `config.php` desta pasta, troque `'TROQUE-ESTA-SENHA'` pela senha da loja (não é a senha do banco).
2. Envie a pasta `garantia` inteira para `public_html`, ao lado da pasta `app` (fica `public_html/garantia/index.php`).
3. O banco, as regras de garantia, o nome e o CNPJ vêm do `app/config.php`. Para o CNPJ aparecer, coloque `'cnpj' => '...'` no `app/config.php`.

## Uso
1. Entre com a senha.
2. Digite o número do pedido e clique em **Consultar**.
3. Confira o resumo e a prévia, e clique em **Imprimir certificado** ou **Baixar PDF**.
4. Ao terminar, ou em computador compartilhado, clique em **Sair**.

Para mudar prazos ou regras de garantia, mude só no `app/config.php`: o app e esta página passam a usar a regra nova juntos.
