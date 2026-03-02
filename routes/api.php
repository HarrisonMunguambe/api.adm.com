<?php

// Importações dos Controllers
use App\Http\Controllers\Api\FlightController;
use Illuminate\Support\Facades\Route;

/**
 * Rotas da API
 * Todas as rotas aqui começam automaticamente com /api/
 * Ex: /api/v1/flights/search
 */

// Grupo de rotas com prefixo 'v1' (versionamento da API)
// Boa prática para não quebrar clientes antigos quando atualizamos
Route::prefix('v1')->group(function () {

    /**
     * Grupo de rotas para voos
     * Todas começam com /api/v1/flights/
     */
    Route::prefix('flights')->group(function () {

        // GET /api/v1/flights/status
        // Verifica se a API externa está funcionando
        Route::get('/status', [FlightController::class, 'status']);

        // GET /api/v1/flights/search?airport_code=MPM&type=departure
        // Busca voos por código do aeroporto
        Route::get('/search', [FlightController::class, 'search']);

        // GET /api/v1/flights/airports
        // Lista todos os aeroportos de Moçambique
        Route::get('/airports', [FlightController::class, 'airports']);

        // GET /api/v1/flights/number/{flightNumber}
        // Busca voo específico por número
        // Ex: /api/v1/flights/number/TM101?date=2024-01-20
        Route::get('/number/{flightNumber}', [FlightController::class, 'show']);
    });
});

/**
 * Rota de teste simples
 * Útil para verificar se a API está no ar
 */
Route::get('/test', function () {
    return response()->json([
        'message' => 'API ADM funcionando!',
        'timestamp' => now(),  // now() é uma função helper do Laravel
        'version' => '1.0.0'
    ]);
});

Route::get('/debug-config', function () {
    return response()->json([
        'api_key_exists' => !empty(env('AVIATIONSTACK_API_KEY')),
        'api_key_value' => substr(env('AVIATIONSTACK_API_KEY'), 0, 10) . '...', // só os primeiros 10 caracteres
        'base_url' => env('AVIATIONSTACK_BASE_URL'),
        'config_key_exists' => !empty(config('services.aviationstack.key')),
        'config_key_value' => config('services.aviationstack.key') ? substr(config('services.aviationstack.key'), 0, 10) . '...' : null,
        'config_base_url' => config('services.aviationstack.base_url'),
    ]);
});
