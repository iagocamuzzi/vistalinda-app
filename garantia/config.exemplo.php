<?php
// =====================================================================
//  CONFIGURAÇÃO DA PÁGINA INTERNA DE CERTIFICADOS (/garantia)
//  O banco, as regras de garantia e a logomarca vêm do app (pasta /app).
// =====================================================================

return [
    // Senha que a equipe digita para entrar. Troque antes de usar!
    'senha' => 'TROQUE-ESTA-SENHA',   // >>> TROQUE <<<

    // Por quanto tempo o computador fica conectado sem pedir a senha de novo (em horas)
    'horas_conectado' => 10,

    // Proteção contra quem tentar adivinhar a senha
    'max_tentativas_senha' => 5,      // erros permitidos...
    'janela_minutos'       => 15,     // ...dentro deste intervalo

    // Onde está a pasta do app (com o config.php do banco). Normalmente não precisa mudar.
    'pasta_app' => __DIR__ . '/../app',
];
