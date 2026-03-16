<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $saleService) {}

    /**
     * @OA\Get(
     *     path="/sales",
     *     tags={"Sales"},
     *     summary="List sales with optional filters",
     *     @OA\Parameter(name="client_id",  in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="date",       in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_from",  in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="date_to",    in="query", required=false, @OA\Schema(type="string", format="date")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/Sale"))
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        $query = Sale::with('client', 'items.itemable');

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->filled('date')) {
            $query->where('sale_date', $request->date);
        }

        if ($request->filled('date_from')) {
            $query->where('sale_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->where('sale_date', '<=', $request->date_to);
        }

        $sales = $query->orderBy('sale_date', 'desc')->orderBy('id', 'desc')->get();

        return response()->json(SaleResource::collection($sales));
    }

    /**
     * @OA\Get(
     *     path="/sales/{id}",
     *     tags={"Sales"},
     *     summary="Get a sale by ID",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",        @OA\JsonContent(ref="#/components/schemas/Sale")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function show(Sale $sale): JsonResponse
    {
        $sale->load('client', 'items.itemable');
        return response()->json(new SaleResource($sale));
    }

    /**
     * @OA\Post(
     *     path="/sales",
     *     tags={"Sales"},
     *     summary="Record a new sale",
     *     description="Creates a sale for a client. Enforces: stock availability, service dependency on product stock, max 3 distinct clients per product per day, and auto-calculates daily_client_sequence.",
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             required={"client_id","items"},
     *             @OA\Property(property="client_id", type="integer", example=1),
     *             @OA\Property(property="sale_date", type="string",  format="date", example="2026-03-06",
     *                 description="Defaults to today if omitted"),
     *             @OA\Property(property="items", type="array", @OA\Items(
     *                 required={"item_type","item_id","quantity"},
     *                 @OA\Property(property="item_type", type="string", enum={"product","service"}),
     *                 @OA\Property(property="item_id",   type="integer", example=1),
     *                 @OA\Property(property="quantity",  type="integer", example=2)
     *             ))
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=201, description="Sale created",       @OA\JsonContent(ref="#/components/schemas/Sale")),
     *     @OA\Response(response=422, description="Business or validation error", @OA\JsonContent(ref="#/components/schemas/BusinessError")),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function store(StoreSaleRequest $request): JsonResponse
    {
        try {
            $saleDate = $request->input('sale_date', Carbon::today()->toDateString());
            $sale = $this->saleService->createSale(
                $request->client_id,
                $saleDate,
                $request->items
            );
            return response()->json(new SaleResource($sale), 201);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

}
