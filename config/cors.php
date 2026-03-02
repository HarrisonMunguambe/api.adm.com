<?php

return [
    /*
     * Caminhos que terão CORS aplicado
     * Expressões regulares são permitidas
     * 'api/*' significa todas as rotas que começam com 'api/'
     */
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    /*
     * Métodos HTTP permitidos
     * '*' significa todos (GET, POST, PUT, DELETE, etc)
     */
    'allowed_methods' => ['*'],

    /*
     * Origens (domínios) permitidas
     * Coloca aqui o endereço do teu frontend Vue
     * Se tiveres vários ambientes, podes adicionar todos
     */
    'allowed_origins' => [
        'http://localhost:5173',     // Vite (desenvolvimento)
        'http://localhost:3000',      // Outra porta comum
        'http://127.0.0.1:5173',     // Localhost com IP
        'http://localhost:8080',      // Vue CLI
        // Em produção, coloca o domínio real
        // 'https://adm.mocambique.co.mz'
    ],

    /*
     * Padrões de origens (para casos mais complexos)
     * Ex: '*.dominio.com' permitiria qualquer subdomínio
     */
    'allowed_origins_patterns' => [],

    /*
     * Headers HTTP permitidos
     */
    'allowed_headers' => ['*'],

    /*
     * Headers expostos ao cliente
     */
    'exposed_headers' => [],

    /*
     * Tempo de cache para preflight requests (OPTIONS)
     * Em segundos
     */
    'max_age' => 0,

    /*
     * Suportar cookies/credenciais?
     * Se usares autenticação com cookies, muda para true
     */
    'supports_credentials' => false,
];
