# Página interna de Certificados de Garantia (/garantia)

Página para a equipe emitir e imprimir o Certificado de Garantia na loja, consultando **só pelo número do pedido**.

- Endereço: https://oticavistalinda.com.br/garantia/
- Protegida por **senha da loja**, definida no `config.php` desta pasta. Depois de 5 senhas erradas, o computador espera 15 minutos. O computador fica conectado por 10 horas.
- Usa o banco, as regras de garantia, a logomarca e o gerador de PDF do **app** (pasta `/app`). Por isso as duas pastas precisam estar lado a lado em `public_html`.
- Não aparece no Google (noindex).

## Instalação
1. Abra o `config.php` desta pasta e troque `'TROQUE-ESTA-SENHA'` por uma senha da loja. Ela não é a senha do banco.
2. Envie a pasta `garantia` inteira para `public_html` (fica `public_html/garantia/index.php`).
3. Envie também os arquivos atualizados do app para `public_html/app`.

## Uso
1. Entre com a senha.
2. Digite o número do pedido e clique em **Consultar**.
3. Confira o resumo e a prévia, e clique em **Imprimir certificado** ou **Baixar PDF**.
4. Ao terminar o expediente, ou em computador compartilhado, clique em **Sair**.
