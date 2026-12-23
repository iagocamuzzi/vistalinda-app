<?php
// =====================================================================
//  CONFIGURAÇÃO DA PÁGINA INTERNA DE CERTIFICADOS (/garantia)
//
//  Banco, nome da ótica, CNPJ e regras de garantia vêm do config.php do APP
//  (public_html/app/config.php). Assim, você muda tudo num lugar só.
//  Esta página só LÊ esse arquivo; não altera nada no app.
//
//  Aqui fica apenas o que é desta página: a senha da equipe.
// =====================================================================

$app = @include __DIR__ . '/../app/config.php';
if (!is_array($app)) {
    exit('Não encontrei o arquivo app/config.php. A pasta "garantia" precisa ficar ao lado da pasta "app" em public_html.');
}

return [
    // Senha que a equipe digita para entrar. Troque antes de usar!
    'senha' => 'TROQUE-ESTA-SENHA',   // >>> TROQUE <<<

    // Por quanto tempo o computador fica conectado sem pedir a senha de novo (em horas)
    'horas_conectado' => 10,
    // Proteção contra quem tentar adivinhar a senha
    'max_tentativas_senha' => 5,      // erros permitidos...
    'janela_minutos'       => 15,     // ...dentro deste intervalo

    // ---- daqui para baixo vem tudo do app/config.php (não precisa mexer) ----
    'banco'                   => $app['banco'],
    'nome_otica'              => $app['nome_otica'] ?? 'Ótica Vista Linda',
    'cnpj'                    => $app['cnpj'] ?? '',
    'garantia_lentes_meses'   => $app['garantia_lentes_meses'] ?? 12,
    'garantia_armacao_meses'  => $app['garantia_armacao_meses'] ?? 12,
    'garantia_armacao_regras' => $app['garantia_armacao_regras'] ?? [],
    'garantia_regras'         => $app['garantia_regras'] ?? [],
    'dsn_teste'               => $app['dsn_teste'] ?? null,
];
