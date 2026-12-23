# Página interna de Certificados de Garantia (/garantia)

Página para a equipe emitir e imprimir o Certificado de Garantia na loja, consultando **só pelo número do pedido**.

- Endereço: https://oticavistalinda.com.br/garantia/
- **Independente do app:** tudo o que ela usa está nesta pasta (banco, regras, logomarca, gerador de PDF). Ela não lê nem altera nada da pasta `/app`.
- Protegida por **senha da loja**. Depois de 5 senhas erradas, o computador espera 15 minutos. O computador fica conectado por 10 horas.
- Não aparece no Google (noindex).

## Arquivos
| Arquivo | Para que serve |
|---|---|
| `config.php` | **Senha da página, dados do banco, regras de garantia, CNPJ** |
| `index.php` | A página |
| `nucleo.php` | Consulta ao banco e regras de garantia |
| `js/` | Gerador do PDF (pdf-lib) |
| `icones/` | Logomarca do certificado |

## Instalação
1. Abra o `config.php` e preencha:
   - `senha`: a senha da loja para entrar na página (não é a senha do banco);
   - `banco`: os mesmos dados do banco oficial que estão no `config.php` do app;
   - `cnpj`, se quiser que ele apareça no certificado.
2. Envie a pasta `garantia` inteira para `public_html` (fica `public_html/garantia/index.php`).

## Uso
1. Entre com a senha.
2. Digite o número do pedido e clique em **Consultar**.
3. Confira o resumo e a prévia, e clique em **Imprimir certificado** ou **Baixar PDF**.
4. Ao terminar, ou em computador compartilhado, clique em **Sair**.

As regras de garantia deste `config.php` são separadas das do app. Se mudar uma regra, mude nos dois.
