<?php
// =====================================================================
//  CONFIGURAÇÃO DO APP VISTA LINDA
//  Edite só os valores entre aspas ou os números.
//  Itens marcados com  >>> CONFIRME <<<  são exemplos: troque antes de publicar.
// =====================================================================

return [
    'nome_otica'  => 'Vista Linda',
    'nome_curto'  => 'Vista Linda',          // nome embaixo do ícone no celular (até 12 letras)

    // CNPJ que aparece no Certificado de Garantia (vazio = não mostra)
    'cnpj' => '',

    // Endereço da loja virtual (Nuvemshop) para a aba Novidades
    'url_loja_virtual' => 'https://www.vistalinda.com.br',   // >>> CONFIRME <<<

    // Garantia, em meses, contada a partir da data da compra
    'garantia_lentes_meses'  => 12,   // todas as lentes
    'garantia_armacao_meses' => 12,   // armações que não entram em nenhuma regra abaixo
    // Regras da armação, pelo que está escrito no campo "Armação" do pedido.
    // Vale a PRIMEIRA regra que combinar (maiúsculas, minúsculas e acentos não fazem diferença).
    // Sem 'exato': basta o campo conter a palavra inteira ("armação do cliente" pega "cliente").
    'garantia_armacao_regras' => [
        ['palavras' => ['cliente'], 'meses' => 0, 'nome' => 'Armação do cliente',
         'aviso' => 'A armação foi trazida pelo cliente, por isso não tem garantia da ótica.'],
        // 'exato' => true: o campo precisa ser SÓ a palavra ("SOLAR" ou "SP"); "RAY-BAN SOLAR" não entra
        ['palavras' => ['solar', 'sp'], 'exato' => true, 'meses' => 3, 'nome' => 'Óculos de sol'],
    ],
    // Texto com as regras da garantia (aparece na aba Garantia)
    'garantia_regras' => [            // >>> CONFIRME <<<
        'Cobre defeitos de fabricação da armação e das lentes.',
        'Não cobre quebra por queda, pancada, uso inadequado ou riscos por limpeza com produtos impróprios.',
        'Para usar a garantia, leve o óculos e o comprovante da compra a qualquer uma das nossas lojas.',
    ],

    // Horário de funcionamento por loja: código da loja (tblLojas.idloja) => texto
    'horarios' => [                   // >>> CONFIRME <<<
        // 1 => 'Seg a Sex 8h às 18h · Sáb 8h às 12h',
    ],
    'horario_padrao' => '',           // usado nas lojas sem horário acima (vazio = não mostra)

    // Dados do banco OFICIAL (o mesmo que o sistema usa). Recomendado: usuário SOMENTE LEITURA.
    'banco' => [
        'servidor' => 'ENDERECO-DO-BANCO.mysql.dbaas.com.br',
        'nome'     => 'NOME-DO-BANCO',
        'usuario'  => 'USUARIO',
        'senha'    => 'SENHA',
    ],

    // Proteção contra tentativas repetidas na consulta de pedido
    'max_tentativas_erradas' => 8,
    'janela_minutos'         => 15,

    // -----------------------------------------------------------------
    //  NOTIFICAÇÕES NO CELULAR DO CLIENTE
    //  Status (código da tblStatus) => ['título', 'texto do aviso'].
    //  No iPhone, embaixo do título sempre aparece "from" + nome do app (regra da Apple).
    //  {pedido} = número do pedido · {loja} = nome da loja · {nome} = primeiro nome do cliente
    //  Para não avisar em alguma etapa, coloque // no começo da linha dela.
    //  Para desligar os avisos, deixe a lista vazia:  'avisos' => [],
    // -----------------------------------------------------------------
    'avisos' => [
        2 => ['Lentes em produção', 'As lentes do seu pedido nº {pedido} já estão sendo fabricadas no laboratório.'],
        3 => ['Seu óculos está na montagem', 'Suas lentes chegaram! O pedido nº {pedido} está sendo montado.'],
        5 => ['Seu óculos está pronto! 👓', 'O pedido nº {pedido} já pode ser retirado na loja {loja}.'],
        6 => ['Pedido entregue', 'Obrigado pela preferência, {nome}! Precisando de ajuste, é só passar na loja.'],
    ],
    // Endereço do site (vai junto nos avisos para identificar quem envia)
    'contato_push' => 'https://oticavistalinda.com.br',
    // Senha para rodar a verificação pela web (verificar.php?chave=...). Invente uma senha longa.
    'chave_cron' => 'TROQUE-POR-UMA-SENHA-LONGA',   // >>> CONFIRME <<<
    // Pasta onde ficam as inscrições e as chaves dos avisos (criada sozinha)
    'pasta_dados' => __DIR__ . '/dados',

    // Uso interno para testes. Deixe como está.
    'dsn_teste' => null,
];
