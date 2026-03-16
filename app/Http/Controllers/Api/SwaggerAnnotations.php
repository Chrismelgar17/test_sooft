<?php

namespace App\Http\Controllers\Api;

/**
 * @OA\Info(
 *     title="Sales API",
 *     version="1.0.0",
 *     description="API to manage clients, products, services and sales for a company.",
 *     @OA\Contact(name="Sales API Support", email="support@salesapi.com"),
 *     @OA\License(name="MIT")
 * )
 *
 * @OA\Server(
 *     url="/api",
 *     description="Local API Server"
 * )
 *
 * @OA\Tag(name="Clients",  description="Manage clients")
 * @OA\Tag(name="Products", description="Manage products")
 * @OA\Tag(name="Services", description="Manage services (may depend on product stock)")
 * @OA\Tag(name="Sales",    description="Record and query sales")
 * @OA\Tag(name="Auth",     description="Obtain and revoke API tokens")
 *
 * @OA\SecurityScheme(
 *     securityScheme="sanctum",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT",
 *     description="Enter the token returned by /api/auth/login"
 * )
 *
 * @OA\Schema(
 *     schema="AuthToken",
 *     @OA\Property(property="token", type="string", example="1|abcdefghijklmnop...")
 * )
 *
 * @OA\Schema(
 *     schema="Client",
 *     type="object",
 *     required={"name","email"},
 *     @OA\Property(property="id",         type="integer", example=1),
 *     @OA\Property(property="name",        type="string",  example="Alice"),
 *     @OA\Property(property="email",       type="string",  format="email", example="alice@example.com"),
 *     @OA\Property(property="phone",       type="string",  nullable=true, example="555-1234"),
 *     @OA\Property(property="created_at",  type="string",  format="date-time"),
 *     @OA\Property(property="updated_at",  type="string",  format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="Product",
 *     type="object",
 *     required={"name","price","stock"},
 *     @OA\Property(property="id",          type="integer", example=1),
 *     @OA\Property(property="name",        type="string",  example="Widget"),
 *     @OA\Property(property="description", type="string",  nullable=true),
 *     @OA\Property(property="price",       type="number",  format="float", example=19.99),
 *     @OA\Property(property="stock",       type="integer", example=50),
 *     @OA\Property(property="created_at",  type="string",  format="date-time"),
 *     @OA\Property(property="updated_at",  type="string",  format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="Service",
 *     type="object",
 *     required={"name","price"},
 *     @OA\Property(property="id",                    type="integer", example=1),
 *     @OA\Property(property="name",                  type="string",  example="Widget Install"),
 *     @OA\Property(property="description",           type="string",  nullable=true),
 *     @OA\Property(property="price",                 type="number",  format="float", example=9.99),
 *     @OA\Property(property="is_available",          type="boolean", example=true),
 *     @OA\Property(property="depends_on_product_id", type="integer", nullable=true, example=1),
 *     @OA\Property(property="created_at",            type="string",  format="date-time"),
 *     @OA\Property(property="updated_at",            type="string",  format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="SaleItem",
 *     type="object",
 *     @OA\Property(property="id",         type="integer", example=1),
 *     @OA\Property(property="item_type",  type="string",  enum={"product","service"}),
 *     @OA\Property(property="item_id",    type="integer", example=1),
 *     @OA\Property(property="name",       type="string",  example="Widget"),
 *     @OA\Property(property="quantity",   type="integer", example=2),
 *     @OA\Property(property="unit_price", type="number",  format="float", example=19.99),
 *     @OA\Property(property="subtotal",   type="number",  format="float", example=39.98)
 * )
 *
 * @OA\Schema(
 *     schema="Sale",
 *     type="object",
 *     @OA\Property(property="id",                    type="integer", example=1),
 *     @OA\Property(property="sale_date",             type="string",  format="date", example="2026-03-06"),
 *     @OA\Property(property="daily_client_sequence", type="integer", example=1,
 *         description="Nth purchase this client made on the same day (1st, 2nd, etc.)"),
 *     @OA\Property(property="total",                 type="number",  format="float", example=49.97),
 *     @OA\Property(property="client",                ref="#/components/schemas/Client"),
 *     @OA\Property(property="items",                 type="array", @OA\Items(ref="#/components/schemas/SaleItem"))
 * )
 *
 * @OA\Schema(
 *     schema="ValidationError",
 *     @OA\Property(property="message", type="string"),
 *     @OA\Property(property="errors",  type="object")
 * )
 *
 * @OA\Schema(
 *     schema="BusinessError",
 *     @OA\Property(property="error", type="string", example="Product has no stock available.")
 * )
 */
class SwaggerAnnotations {}
