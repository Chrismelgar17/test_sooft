<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;

class ServiceController extends Controller
{
    public function __construct(private readonly CatalogService $catalogService) {}

    /**
     * @OA\Get(
     *     path="/services",
     *     tags={"Services"},
     *     summary="List all services",
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/Service"))
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        return response()->json(ServiceResource::collection(Service::with('dependsOnProduct')->get()));
    }

    /**
     * @OA\Post(
     *     path="/services",
     *     tags={"Services"},
     *     summary="Create a new service",
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             required={"name","price"},
     *             @OA\Property(property="name",                  type="string",  example="Widget Install"),
     *             @OA\Property(property="description",           type="string",  nullable=true),
     *             @OA\Property(property="price",                 type="number",  format="float", example=9.99),
     *             @OA\Property(property="is_available",          type="boolean", example=true),
     *             @OA\Property(property="depends_on_product_id", type="integer", nullable=true, example=1,
     *                 description="If set, the service is only available when this product has stock > 0")
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=201, description="Created",          @OA\JsonContent(ref="#/components/schemas/Service")),
     *     @OA\Response(response=422, description="Validation error",  @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function store(StoreServiceRequest $request): JsonResponse
    {
        $service = $this->catalogService->store($request->validated());
        return response()->json(new ServiceResource($service), 201);
    }

    /**
     * @OA\Get(
     *     path="/services/{id}",
     *     tags={"Services"},
     *     summary="Get a service by ID",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",        @OA\JsonContent(ref="#/components/schemas/Service")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function show(Service $service): JsonResponse
    {
        return response()->json(new ServiceResource($service->load('dependsOnProduct')));
    }

    /**
     * @OA\Put(
     *     path="/services/{id}",
     *     tags={"Services"},
     *     summary="Update a service",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="name",                  type="string"),
     *             @OA\Property(property="description",           type="string", nullable=true),
     *             @OA\Property(property="price",                 type="number", format="float"),
     *             @OA\Property(property="is_available",          type="boolean"),
     *             @OA\Property(property="depends_on_product_id", type="integer", nullable=true)
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",              @OA\JsonContent(ref="#/components/schemas/Service")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function update(UpdateServiceRequest $request, Service $service): JsonResponse
    {
        $service = $this->catalogService->update($service, $request->validated());
        return response()->json(new ServiceResource($service));
    }

    /**
     * @OA\Delete(
     *     path="/services/{id}",
     *     tags={"Services"},
     *     summary="Delete a service",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Deleted"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function destroy(Service $service): JsonResponse
    {
        $this->catalogService->destroy($service);
        return response()->json(['message' => 'Service deleted.']);
    }
}
