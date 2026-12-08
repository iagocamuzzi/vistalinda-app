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

## Próxima etapa (ainda não incluída)
**Notificações "Seu óculos está pronto!":** precisa de um lugar para guardar quem aceitou receber e de uma verificação automática na hospedagem (agendador de tarefas / cron).
