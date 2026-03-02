<?php

namespace App\Services;

// Importações de classes que vamos usar
use Illuminate\Support\Facades\Http;      // Para fazer requisições HTTP (como axios no frontend)
use Illuminate\Support\Facades\Cache;     // Para guardar dados em cache (evita bater na API toda hora)
use Illuminate\Support\Facades\Log;        // Para registar erros (como console.log no backend)

class FlightService
{
    /**
     * Propriedades da classe (como data() no Vue)
     * protected significa que só podem ser acedidas dentro desta classe e nas que herdam dela
     */
    protected $apiKey;      // A chave da API da AviationStack
    protected $baseUrl;      // A URL base da API (ex: https://api.aviationstack.com/v1)

    /**
     * Construtor da classe
     * É executado automaticamente quando criamos uma instância desta classe
     * Assim como o mounted() no Vue é executado quando o componente é montado
     */
    public function __construct()
    {
        // Busca as configurações do ficheiro config/services.php
        // config('services.aviationstack.key') lê do array que definimos em config/services.php
        $this->apiKey = config('services.aviationstack.key');
        $this->baseUrl = config('services.aviationstack.base_url');

        // Log de debug - ajuda a ver se as configurações foram carregadas
        // Isto vai aparecer no ficheiro storage/logs/laravel.log
        Log::info('FlightService inicializado', [
            'base_url' => $this->baseUrl,
            'tem_chave' => !empty($this->apiKey) ? 'Sim' : 'Não'  // Verifica se a chave existe
        ]);
    }

    /**
     * Buscar voos por código do aeroporto
     *
     * @param string $airportCode Código IATA do aeroporto (ex: MPM, BEW)
     * @param string $type Tipo de voo: 'departure' (partidas) ou 'arrival' (chegadas)
     * @return array Retorna um array com os resultados ou mensagem de erro
     */
    public function getFlightsByAirport(string $airportCode, string $type = 'departure'): array
    {
        // Passo 1: Validar o código do aeroporto
        // strtoupper converte para maiúsculas (ex: mpm → MPM)
        $airportCode = strtoupper($airportCode);

        // Expressão regular: ^ = início, $ = fim, [A-Z] = letras maiúsculas, {3} = exatamente 3
        // preg_match retorna 1 se encontrar, 0 se não encontrar
        if (!preg_match('/^[A-Z]{3}$/', $airportCode)) {
            // Código inválido - retorna array com erro
            return [
                'success' => false,
                'error' => 'Código de aeroporto inválido. Deve ter 3 letras (ex: MPM)'
            ];
        }

        // Passo 2: Criar chave para cache
        // Cache é como o localStorage, mas no servidor
        // Vamos guardar os resultados para não bater na API a cada requisição
        $cacheKey = "flights_{$airportCode}_{$type}";  // Ex: "flights_MPM_departure"

        // Passo 3: Tentar buscar do cache, se não existir, chama a API
        // Cache::remember( chave, segundos, função que retorna os dados )
        return Cache::remember($cacheKey, 300, function () use ($airportCode, $type) {
            // Esta função só é executada se NÃO houver cache válido
            // 'use' permite usar as variáveis de fora dentro da função
            return $this->fetchFromApi($airportCode, $type);
        });
    }

    /**
     * Buscar voo específico por número
     *
     * @param string $flightNumber Número do voo (ex: TM101, EK764)
     * @param string|null $date Data opcional (formato YYYY-MM-DD)
     * @return array Retorna array com dados do voo ou erro
     */
    public function getFlightByNumber(string $flightNumber, ?string $date = null): array
    {
        // Se não veio data, usa a data de hoje
        $date = $date ?? date('Y-m-d');  // date('Y-m-d') retorna ex: 2024-01-20

        // Chave única para cache
        $cacheKey = "flight_{$flightNumber}_{$date}";

        return Cache::remember($cacheKey, 300, function () use ($flightNumber, $date) {
            return $this->fetchFlightFromApi($flightNumber, $date);
        });
    }

    /**
     * Chamada à API externa para voos por aeroporto
     * Este é o método que realmente contacta a AviationStack
     *
     * @param string $airportCode Código do aeroporto
     * @param string $type Tipo de voo
     * @return array Dados formatados ou erro
     */
    protected function fetchFromApi(string $airportCode, string $type): array
    {
        try {
            // Passo 1: Construir os parâmetros da requisição
            // É como fazer axios.get(url, { params: {...} }) no frontend
            $params = [
                'access_key' => $this->apiKey,           // Chave de autenticação
                'flight_status' => 'scheduled,active,landed,cancelled',  // Status que queremos
                'limit' => 50                            // Máximo de resultados
            ];

            // Passo 2: Adicionar filtro conforme o tipo (partida/chegada)
            if ($type === 'departure') {
                $params['dep_iata'] = $airportCode;      // Voos que PARTEM deste aeroporto
            } else {
                $params['arr_iata'] = $airportCode;      // Voos que CHEGAM a este aeroporto
            }

            // Passo 3: Log para debug
            Log::info('A fazer requisição à AviationStack', [
                'url' => $this->baseUrl . '/flights',
                'params' => $params
            ]);

            // Passo 4: Fazer a requisição HTTP
            // Http::timeout(10) → espera no máximo 10 segundos
            // retry(3, 100) → tenta 3 vezes, com 100ms entre tentativas
            $response = Http::timeout(10)
                ->retry(3, 100)
                ->get($this->baseUrl . '/flights', $params);

            // Passo 5: Verificar se a requisição falhou
            // failed() retorna true se status >= 400
            if ($response->failed()) {
                Log::error('Erro na resposta da AviationStack', [
                    'status' => $response->status(),     // Código HTTP (404, 500, etc)
                    'body' => $response->body()          // Corpo da resposta
                ]);

                return [
                    'success' => false,
                    'error' => 'Erro na comunicação com o serviço de voos'
                ];
            }

            // Passo 6: Converter resposta para array
            $data = $response->json();  // json() converte JSON para array PHP

            // Passo 7: Verificar se a API retornou erro (ex: chave inválida)
            if (isset($data['error'])) {
                Log::error('Erro retornado pela AviationStack', $data['error']);

                return [
                    'success' => false,
                    'error' => $data['error']['message'] ?? 'Erro desconhecido',
                    'code' => $data['error']['code'] ?? null
                ];
            }

            // Passo 8: Formatar e retornar os dados
            // $data['data'] contém os voos, ?? [] se não existir retorna array vazio
            return [
                'success' => true,
                'data' => $this->formatFlightsData($data['data'] ?? []),
                'pagination' => $data['pagination'] ?? null  // Info de paginação (se houver)
            ];
        } catch (\Exception $e) {
            // Passo 9: Capturar qualquer erro inesperado
            // Exception é a classe base para todos os erros no PHP
            Log::error('Exceção ao chamar API AviationStack', [
                'message' => $e->getMessage(),    // Mensagem de erro
                'airport' => $airportCode,
                'file' => $e->getFile(),          // Ficheiro onde ocorreu o erro
                'line' => $e->getLine()            // Linha onde ocorreu o erro
            ]);

            return [
                'success' => false,
                'error' => 'Erro interno ao processar requisição'
            ];
        }
    }

    /**
     * Buscar voo específico da API
     * Similar ao método anterior, mas para um único voo
     */
    protected function fetchFlightFromApi(string $flightNumber, ?string $date): array
    {
        try {
            // Parâmetros específicos para busca por número de voo
            $params = [
                'access_key' => $this->apiKey,
                'flight_iata' => $flightNumber,    // Código IATA do voo (ex: TM101)
                'flight_date' => $date             // Data específica
            ];

            $response = Http::timeout(10)
                ->get($this->baseUrl . '/flights', $params);

            if ($response->failed()) {
                return [
                    'success' => false,
                    'error' => 'Erro na comunicação com o serviço de voos'
                ];
            }

            $data = $response->json();

            if (isset($data['error'])) {
                return [
                    'success' => false,
                    'error' => $data['error']['message'] ?? 'Erro desconhecido'
                ];
            }

            // Pega o primeiro voo do array (deve ser só um)
            $flight = $data['data'][0] ?? null;

            if (!$flight) {
                return [
                    'success' => false,
                    'error' => 'Voo não encontrado para esta data'
                ];
            }

            return [
                'success' => true,
                'data' => $this->formatSingleFlightData($flight)
            ];
        } catch (\Exception $e) {
            Log::error('Erro ao buscar voo específico', [
                'flight' => $flightNumber,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => 'Erro interno ao processar requisição'
            ];
        }
    }

    /**
     * Formatar dados dos voos (remover campos desnecessários)
     * A API retorna muitos campos, nós só queremos alguns
     *
     * @param array $flights Array de voos da API
     * @return array Voos formatados
     */
    protected function formatFlightsData(array $flights): array
    {
        // array_map é como o map() no JavaScript
        // Percorre cada voo e aplica uma transformação
        return array_map(function ($flight) {
            // Operador ?? (null coalescing) é como o || no JavaScript
            // Se o valor à esquerda for null, usa o da direita

            return [
                'flight_number' => $flight['flight']['iata'] ?? $flight['flight']['number'] ?? 'N/A',
                'airline' => $flight['airline']['name'] ?? 'N/A',
                'airline_iata' => $flight['airline']['iata'] ?? null,
                'status' => $this->translateStatus($flight['flight_status'] ?? 'unknown'),

                // Dados da partida
                'departure' => [
                    'airport' => $flight['departure']['iata'] ?? 'N/A',
                    'airport_name' => $flight['departure']['airport'] ?? 'N/A',
                    'scheduled' => $flight['departure']['scheduled'] ?? null,
                    'estimated' => $flight['departure']['estimated'] ?? null,
                    'actual' => $flight['departure']['actual'] ?? null,
                    'gate' => $flight['departure']['gate'] ?? null,
                    'terminal' => $flight['departure']['terminal'] ?? null,
                    'delay' => $flight['departure']['delay'] ?? null
                ],

                // Dados da chegada
                'arrival' => [
                    'airport' => $flight['arrival']['iata'] ?? 'N/A',
                    'airport_name' => $flight['arrival']['airport'] ?? 'N/A',
                    'scheduled' => $flight['arrival']['scheduled'] ?? null,
                    'estimated' => $flight['arrival']['estimated'] ?? null,
                    'actual' => $flight['arrival']['actual'] ?? null,
                    'gate' => $flight['arrival']['gate'] ?? null,
                    'terminal' => $flight['arrival']['terminal'] ?? null,
                    'baggage' => $flight['arrival']['baggage'] ?? null
                ]
            ];
        }, $flights);
    }

    /**
     * Formatar dados de um único voo
     * Similar ao método anterior, mas para um voo específico
     */
    protected function formatSingleFlightData(array $flight): array
    {
        return [
            'flight_number' => $flight['flight']['iata'] ?? $flight['flight']['number'] ?? 'N/A',
            'airline' => $flight['airline']['name'] ?? 'N/A',
            'airline_iata' => $flight['airline']['iata'] ?? null,
            'status' => $this->translateStatus($flight['flight_status'] ?? 'unknown'),
            'departure' => [
                'airport' => $flight['departure']['iata'] ?? 'N/A',
                'airport_name' => $flight['departure']['airport'] ?? 'N/A',
                'scheduled' => $flight['departure']['scheduled'] ?? null,
                'estimated' => $flight['departure']['estimated'] ?? null,
                'actual' => $flight['departure']['actual'] ?? null,
                'gate' => $flight['departure']['gate'] ?? null,
                'terminal' => $flight['departure']['terminal'] ?? null
            ],
            'arrival' => [
                'airport' => $flight['arrival']['iata'] ?? 'N/A',
                'airport_name' => $flight['arrival']['airport'] ?? 'N/A',
                'scheduled' => $flight['arrival']['scheduled'] ?? null,
                'estimated' => $flight['arrival']['estimated'] ?? null,
                'actual' => $flight['arrival']['actual'] ?? null,
                'gate' => $flight['arrival']['gate'] ?? null,
                'terminal' => $flight['arrival']['terminal'] ?? null,
                'baggage' => $flight['arrival']['baggage'] ?? null
            ]
        ];
    }

    /**
     * Traduzir status do inglês para português
     *
     * @param string $status Status em inglês (ex: 'scheduled')
     * @return string Status em português (ex: 'Programado')
     */
    protected function translateStatus(string $status): string
    {
        // Array associativo (como objeto JavaScript)
        $statusMap = [
            'scheduled' => 'Programado',
            'active' => 'Em voo',
            'landed' => 'Aterrou',
            'cancelled' => 'Cancelado',
            'incident' => 'Incidente',
            'diverted' => 'Desviado',
            'unknown' => 'Desconhecido'
        ];

        // Retorna o valor do mapa, ou o próprio status se não encontrar
        return $statusMap[$status] ?? $status;
    }

    /**
     * Lista de aeroportos de Moçambique
     * Como é um dado estático, não precisa de API
     */
    public function getMozambiqueAirports(): array
    {
        return [
            ['code' => 'MPM', 'name' => 'Aeroporto Internacional de Maputo', 'city' => 'Maputo'],
            ['code' => 'BEW', 'name' => 'Aeroporto Internacional da Beira', 'city' => 'Beira'],
            ['code' => 'APL', 'name' => 'Aeroporto de Nampula', 'city' => 'Nampula'],
            ['code' => 'POL', 'name' => 'Aeroporto de Pemba', 'city' => 'Pemba'],
            ['code' => 'VNX', 'name' => 'Aeroporto de Vilankulo', 'city' => 'Vilankulo'],
            ['code' => 'TET', 'name' => 'Aeroporto de Tete', 'city' => 'Tete'],
            ['code' => 'UEL', 'name' => 'Aeroporto de Quelimane', 'city' => 'Quelimane'],
            ['code' => 'VPY', 'name' => 'Aeroporto de Chimoio', 'city' => 'Chimoio']
        ];
    }

    /**
     * Verificar status da API (para testes)
     * Útil para debug quando algo não funciona
     */
    public function checkApiStatus(): array
    {
        try {
            // Faz uma requisição mínima para testar a conexão
            $response = Http::timeout(5)
                ->get($this->baseUrl . '/flights', [
                    'access_key' => $this->apiKey,
                    'limit' => 1  // Pede só 1 resultado
                ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => 'API está funcionando'
                ];
            }

            return [
                'success' => false,
                'message' => 'API não respondeu',
                'status' => $response->status()
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Erro de conexão: ' . $e->getMessage()
            ];
        }
    }
}
