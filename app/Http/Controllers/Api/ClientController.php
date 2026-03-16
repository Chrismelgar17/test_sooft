<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientRequest;
use App\Http\Requests\UpdateClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use App\Services\ClientService;
use Illuminate\Http\JsonResponse;

class ClientController extends Controller
{
    public function __construct(private readonly ClientService $clientService) {}

    /**
     * @OA\Get(
     *     path="/clients",
     *     tags={"Clients"},
     *     summary="List all clients",
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/Client"))
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        return response()->json(ClientResource::collection(Client::all()));
    }

    /**
     * @OA\Post(
     *     path="/clients",
     *     tags={"Clients"},
     *     summary="Create a new client",
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             required={"name","email"},
     *             @OA\Property(property="name",  type="string",  example="Alice"),
     *             @OA\Property(property="email", type="string",  format="email", example="alice@example.com"),
     *             @OA\Property(property="phone", type="string",  nullable=true,  example="555-1234")
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=201, description="Created",          @OA\JsonContent(ref="#/components/schemas/Client")),
     *     @OA\Response(response=422, description="Validation error",  @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function store(StoreClientRequest $request): JsonResponse
    {
        $client = $this->clientService->store($request->validated());
        return response()->json(new ClientResource($client), 201);
    }

    /**
     * @OA\Get(
     *     path="/clients/{id}",
     *     tags={"Clients"},
     *     summary="Get a client by ID",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",        @OA\JsonContent(ref="#/components/schemas/Client")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function show(Client $client): JsonResponse
    {
        return response()->json(new ClientResource($client));
    }

    /**
     * @OA\Put(
     *     path="/clients/{id}",
     *     tags={"Clients"},
     *     summary="Update a client",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="name",  type="string"),
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="phone", type="string", nullable=true)
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",              @OA\JsonContent(ref="#/components/schemas/Client")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function update(UpdateClientRequest $request, Client $client): JsonResponse
    {
        $client = $this->clientService->update($client, $request->validated());
        return response()->json(new ClientResource($client));
    }

    /**
     * @OA\Delete(
     *     path="/clients/{id}",
     *     tags={"Clients"},
     *     summary="Delete a client",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Deleted"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function destroy(Client $client): JsonResponse
    {
        $this->clientService->destroy($client);
        return response()->json(['message' => 'Client deleted.']);
    }
}
