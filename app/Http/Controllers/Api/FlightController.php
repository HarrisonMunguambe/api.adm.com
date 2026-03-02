<?php

namespace App\Http\Controllers\Api;

// Importações necessárias
use App\Http\Controllers\Controller;  // Classe base do Laravel para controllers
use App\Services\FlightService;       // O nosso Service que acabámos de criar
use Illuminate\Http\Request;           // Classe que representa a requisição HTTP
use Illuminate\Http\JsonResponse;      // Classe para resposta JSON

class FlightController extends Controller
{
    /**
     * @var FlightService
     * Propriedade para guardar o Service
     */
    protected $flightService;

    /**
     * Construtor do Controller
     *
     * Aqui usamos Injeção de Dependência (Dependency Injection)
     * O Laravel automaticamente cria uma instância do FlightService e passa para cá
     *
     * @param FlightService $flightService
     */
    public function __construct(FlightService $flightService)
    {
        $this->flightService = $flightService;
    }

    /**
     * Buscar voos por aeroporto
     *
     * @param Request $request Objeto com todos os dados da requisição
     * @return JsonResponse Resposta em formato JSON
     *
     * Endpoint: GET /api/v1/flights/search?airport_code=MPM&type=departure
     */
    public function search(Request $request): JsonResponse
    {
        // Passo 1: Validar os parâmetros da requisição
        // Se a validação falhar, o Laravel automaticamente retorna erro 422
        $request->validate([
            // 'required' → obrigatório
            // 'string' → tem que ser string
            // 'size:3' → tem que ter exatamente 3 caracteres
            'airport_code' => 'required|string|size:3',

            // 'nullable' → pode não vir
            // 'in:departure,arrival' → só pode ser estes valores
            'type' => 'nullable|in:departure,arrival'
        ]);

        // Passo 2: Extrair os parâmetros validados
        // strtoupper() → converte para maiúsculas (ex: mpm → MPM)
        $airportCode = strtoupper($request->airport_code);

        // get('type', 'departure') → pega o parâmetro 'type', se não existir usa 'departure'
        $type = $request->get('type', 'departure');

        // Passo 3: Chamar o Service para obter os dados
        $result = $this->flightService->getFlightsByAirport($airportCode, $type);

        // Passo 4: Verificar se houve erro
        if (!$result['success']) {
            // Retorna resposta com status HTTP 400 (Bad Request)
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Erro desconhecido'
            ], 400);
        }

        // Passo 5: Retornar sucesso com os dados
        return response()->json([
            'success' => true,
            'airport' => $airportCode,
            'type' => $type,
            'count' => count($result['data']),
            'data' => $result['data'],
            'pagination' => $result['pagination'] ?? null
        ]);
    }

    /**
     * Buscar voo por número
     *
     * @param Request $request
     * @param string $flightNumber Número do voo vindo da URL
     * @return JsonResponse
     *
     * Endpoint: GET /api/v1/flights/number/TM101?date=2024-01-20
     */
    public function show(Request $request, string $flightNumber): JsonResponse
    {
        // Validar a data (opcional)
        $request->validate([
            // date_format:Y-m-d → tem que estar no formato ano-mês-dia
            'date' => 'nullable|date_format:Y-m-d'
        ]);

        // Chamar o Service
        $result = $this->flightService->getFlightByNumber(
            $flightNumber,
            $request->get('date')  // Pode ser null
        );

        // Se não encontrou, retorna 404 (Not Found)
        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Voo não encontrado'
            ], 404);
        }

        // Sucesso
        return response()->json([
            'success' => true,
            'flight_number' => $flightNumber,
            'data' => $result['data']
        ]);
    }

    /**
     * Listar aeroportos de Moçambique
     *
     * @return JsonResponse
     *
     * Endpoint: GET /api/v1/flights/airports
     */
    public function airports(): JsonResponse
    {
        // Chamar o Service (este método é simples, não precisa de try/catch)
        $airports = $this->flightService->getMozambiqueAirports();

        return response()->json([
            'success' => true,
            'data' => $airports
        ]);
    }

    /**
     * Verificar status da API (útil para debug)
     *
     * @return JsonResponse
     *
     * Endpoint: GET /api/v1/flights/status
     */
    public function status(): JsonResponse
    {
        // Testa a conexão com a API externa
        $status = $this->flightService->checkApiStatus();

        return response()->json($status);
    }
}
