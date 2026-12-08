# App Vista Linda (PWA)

É um site que o cliente instala no celular como um app, com ícone na tela inicial. Funciona em Android e iPhone, **sem Play Store e sem App Store**. Ele substitui a página `acompanhe` feita antes: a consulta de pedido virou a aba **Meu pedido**.

## Abas
| Aba | O que mostra | De onde vem |
|---|---|---|
| Meu pedido | Etapa do óculos, linha do tempo, previsão, loja, botão de WhatsApp | Banco (`tblPedidos`, `tblLojas`) |
| Garantia | Até quando vão as garantias da armação e das lentes do pedido consultado, e as regras | Data da compra + `config.php` |
| Cuidados | Dicas de limpeza, guarda, adaptação, multifocal e ajustes | Texto fixo no `index.php` |
| Lojas | Endereço, horário, telefone, WhatsApp e "Como chegar" de cada loja | Banco (`tblLojas`) + horários do `config.php` |
| Novidades | Botão para a loja virtual (Nuvemshop) | `config.php` |

A consulta continua exigindo o **número do pedido + os 4 últimos dígitos do celular**, com bloqueio após 8 erros em 15 minutos. O cliente pode marcar **"Lembrar este pedido neste celular"**; o pedido fica salvo só no aparelho dele.

---

## Antes de publicar: preencher o `config.php`
Abra no Bloco de Notas e troque tudo o que estiver marcado com **`>>> CONFIRME <<<`**. Mantenha as aspas simples e as vírgulas.
- [ ] `url_loja_virtual`: endereço da loja na Nuvemshop
- [ ] `garantia_armacao_meses` e `garantia_lentes_meses`: os prazos reais (os valores que estão lá são só exemplos)
- [ ] `garantia_regras`: as regras de garantia da ótica
- [ ] `horarios`: o horário de cada loja, pelo código da loja (`idloja`). Exemplo: `1 => 'Seg a Sex 8h às 18h · Sáb 8h às 12h',`
- [ ] `banco`: os dados do **banco oficial** (de preferência um usuário só de leitura)

**Logo:** os ícones da pasta `icones` são provisórios ("VL" com um óculos). Para usar o logo da ótica, me mande o logo que eu gero os ícones nos tamanhos certos.

## Como publicar
1. **A hospedagem precisa ter PHP e HTTPS** (o cadeado no endereço). Sem HTTPS, o celular não oferece a instalação do app.
2. Crie a pasta do app na hospedagem (ou o subdomínio, por exemplo `app.vistalinda.com.br`).
3. Envie **tudo** desta pasta: `index.php`, `config.php`, `manifest.php`, `sw.js`, `offline.html` e a pasta `icones`. Este `LEIA-ME.md` não precisa ir.
4. Abra o endereço no celular e teste uma consulta.
5. Na Nuvemshop, crie um item no menu, por exemplo "App / Meu pedido", apontando para o endereço do app.

## Como o cliente instala
- **Android (Chrome):** aparece o botão **"Instalar app"** no topo. Se não aparecer, menu (⋮) → **Instalar app** ou **Adicionar à tela inicial**.
- **iPhone (Safari):** o próprio app mostra a dica: botão **Compartilhar** → **Adicionar à Tela de Início**.

## Divulgação
- Link com o número já preenchido: `https://SEU-ENDERECO/?pedido=91418`
- QR Code no comprovante, link no SMS que o sistema já envia, item no menu da Nuvemshop.

## Notificações ("Seu óculos está pronto!")
1. Na primeira consulta, ao tocar em **Consultar**, o celular pergunta se o app pode enviar notificações. Se o cliente permitir, os avisos daquele pedido já ficam ligados e chega na hora um aviso de confirmação. Nas próximas consultas, não aparece mais nenhuma pergunta: todo pedido consultado já fica com os avisos ligados.
2. O **painel da TV** (computador da loja) consulta o banco a cada 20 segundos. Quando percebe que algum pedido mudou de status, chama na hora o `verificar.php`, que envia o aviso; o atraso é de uns 20 a 30 segundos. A cada 10 minutos ele também chama a verificação, como garantia. A Locaweb compartilhada não permite agendar isso na hospedagem: o Crontab só roda das 2h às 3h, e o agendador HTTP só aceita frequência diária.
3. Ao tocar no aviso, o app abre direto no pedido (se ele estiver salvo naquele celular).

- No **iPhone**, só funciona com o app **instalado** na tela inicial (iOS 16.4 ou mais novo).
- Quais etapas geram aviso, e com que texto: `avisos` no `config.php`. O padrão é avisar em todas as etapas: lentes em produção (2), montagem (3), pronto (5) e entregue (6).
- O celular sempre pede permissão na primeira vez. É uma regra do Android e do iPhone, e nenhum site ou app consegue pular essa etapa.
- Os cadastros ficam em `app/dados/`, numa pasta criada sozinha e protegida. Não apague essa pasta: ela guarda as chaves das notificações. Se as chaves forem apagadas, os avisos já ativados param de funcionar.
- Depois que o pedido é **entregue**, ou depois de 180 dias, o cadastro é apagado sozinho.
- O envio é gratuito (serviços de notificação do Google e da Apple).

**Configuração no painel da TV** (`config.js` do computador da loja):
```js
  avisosApp: {
    url: 'https://oticavistalinda.com.br/app/verificar.php?chave=SUA_CHAVE_CRON',
    intervaloMinutos: 10,
  },
```
`SUA_CHAVE_CRON` = o valor de `chave_cron` no `config.php` do app. Abrindo esse endereço no navegador, aparece um resumo (avisos enviados, celulares aguardando). Os avisos só saem enquanto o computador do painel estiver ligado; o que mudar com ele desligado é enviado assim que ele ligar.
