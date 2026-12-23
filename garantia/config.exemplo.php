<?php
// =====================================================================
//  CONFIGURAÇÃO DA PÁGINA INTERNA DE CERTIFICADOS (/garantia)
//  Esta pasta é independente do app: tem seu próprio banco e regras aqui.
//  Edite só os valores entre aspas ou os números.
// =====================================================================

return [
    // Senha que a equipe digita para entrar. Troque antes de usar!
    'senha' => 'TROQUE-ESTA-SENHA',   // >>> TROQUE <<<

    // Por quanto tempo o computador fica conectado sem pedir a senha de novo (em horas)
    'horas_conectado' => 10,
    // Proteção contra quem tentar adivinhar a senha
    'max_tentativas_senha' => 5,      // erros permitidos...
    'janela_minutos'       => 15,     // ...dentro deste intervalo

    // Dados do banco OFICIAL (os mesmos do config.php do app). Recomendado: usuário SOMENTE LEITURA.
    'banco' => [
        'servidor' => 'ENDERECO-DO-BANCO.mysql.dbaas.com.br',   // >>> PREENCHA <<<
        'nome'     => 'NOME-DO-BANCO',                          // >>> PREENCHA <<<
        'usuario'  => 'USUARIO',                                // >>> PREENCHA <<<
        'senha'    => 'SENHA-DO-BANCO',                         // >>> PREENCHA <<<
    ],

    // ---------------- O QUE APARECE NO CERTIFICADO ----------------
    'nome_otica' => 'Ótica Vista Linda',
    'cnpj'       => '',               // vazio = não mostra

    // Garantia, em meses, contada a partir da data da compra
    'garantia_lentes_meses'  => 12,   // todas as lentes
    'garantia_armacao_meses' => 12,   // armações que não entram em nenhuma regra abaixo
    // Regras da armação, pelo que está escrito no campo "Armação" do pedido.
    // Vale a PRIMEIRA regra que combinar (maiúsculas, minúsculas e acentos não fazem diferença).
    // Sem 'exato': basta o campo conter a palavra ("armação do cliente" pega "cliente").
    // Com 'exato' => true: o campo precisa ser SÓ a palavra ("SOLAR" ou "SP").
    'garantia_armacao_regras' => [
        ['palavras' => ['cliente'], 'meses' => 0, 'nome' => 'Armação do cliente',
         'aviso' => 'A armação foi trazida pelo cliente, por isso não tem garantia da ótica.'],
        ['palavras' => ['solar', 'sp'], 'exato' => true, 'meses' => 3, 'nome' => 'Óculos de sol'],
    ],
    // Condições que aparecem no fim do certificado
    'garantia_regras' => [
        'Cobre defeitos de fabricação da armação e das lentes.',
        'Não cobre quebra por queda, pancada, uso inadequado ou riscos por limpeza com produtos impróprios.',
        'Para usar a garantia, leve o óculos e o comprovante da compra a qualquer uma das nossas lojas.',
    ],

    // Uso interno para testes. Deixe como está.
    'dsn_teste' => null,
];
