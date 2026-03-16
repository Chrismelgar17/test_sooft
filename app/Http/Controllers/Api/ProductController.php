<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $productService) {}

    /**
     * @OA\Get(
     *     path="/products",
     *     tags={"Products"},
     *     summary="List all products",
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/Product"))
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        return response()->json(ProductResource::collection(Product::all()));
    }

    /**
     * @OA\Post(
     *     path="/products",
     *     tags={"Products"},
     *     summary="Create a new product",
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             required={"name","price","stock"},
     *             @OA\Property(property="name",        type="string",  example="Widget"),
     *             @OA\Property(property="description", type="string",  nullable=true),
     *             @OA\Property(property="price",       type="number",  format="float", example=19.99),
     *             @OA\Property(property="stock",       type="integer", example=50)
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=201, description="Created",          @OA\JsonContent(ref="#/components/schemas/Product")),
     *     @OA\Response(response=422, description="Validation error",  @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = $this->productService->store($request->validated());
        return response()->json(new ProductResource($product), 201);
    }

    /**
     * @OA\Get(
     *     path="/products/{id}",
     *     tags={"Products"},
     *     summary="Get a product by ID",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",        @OA\JsonContent(ref="#/components/schemas/Product")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function show(Product $product): JsonResponse
    {
        return response()->json(new ProductResource($product));
    }

    /**
     * @OA\Put(
     *     path="/products/{id}",
     *     tags={"Products"},
     *     summary="Update a product",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="name",        type="string"),
     *             @OA\Property(property="description", type="string", nullable=true),
     *             @OA\Property(property="price",       type="number", format="float"),
     *             @OA\Property(property="stock",       type="integer")
     *         )
     *     ),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="OK",              @OA\JsonContent(ref="#/components/schemas/Product")),
     *     @OA\Response(response=422, description="Validation error", @OA\JsonContent(ref="#/components/schemas/ValidationError")),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->productService->update($product, $request->validated());
        return response()->json(new ProductResource($product));
    }

    /**
     * @OA\Delete(
     *     path="/products/{id}",
     *     tags={"Products"},
     *     summary="Delete a product",
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Deleted"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function destroy(Product $product): JsonResponse
    {
        $this->productService->destroy($product);
        return response()->json(['message' => 'Product deleted.']);
    }
}
