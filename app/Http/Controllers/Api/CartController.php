<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddCartItemRequest;
use App\Http\Requests\UpdateCartItemRequest;
use App\Http\Resources\CartItemResource;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->cartItems()->with('product')->get();

        return response()->json([
            'items' => CartItemResource::collection($items),
            'total_cents' => $items->sum(fn (CartItem $item) => $item->subtotalCents()),
            'total' => number_format($items->sum(fn (CartItem $item) => $item->subtotalCents()) / 100, 2),
        ]);
    }

    public function store(AddCartItemRequest $request): JsonResponse
    {
        $product = Product::active()->findOrFail($request->validated('product_id'));
        $quantity = $request->validated('quantity', 1);

        $item = $request->user()->cartItems()->firstOrNew(['product_id' => $product->id]);
        $newQuantity = ($item->exists ? $item->quantity : 0) + $quantity;

        if ($newQuantity > $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$product->stock} in stock for {$product->name}.",
            ]);
        }

        $item->quantity = $newQuantity;
        $item->save();

        return (new CartItemResource($item->load('product')))
            ->response()->setStatusCode($item->wasRecentlyCreated ? 201 : 200);
    }

    public function update(UpdateCartItemRequest $request, CartItem $cartItem): CartItemResource
    {
        abort_unless($cartItem->user_id === $request->user()->id, 404);

        if ($request->validated('quantity') > $cartItem->product->stock) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$cartItem->product->stock} in stock.",
            ]);
        }

        $cartItem->update($request->validated());

        return new CartItemResource($cartItem->load('product'));
    }

    public function destroy(Request $request, CartItem $cartItem): JsonResponse
    {
        abort_unless($cartItem->user_id === $request->user()->id, 404);

        $cartItem->delete();

        return response()->json(['message' => 'Item removed from cart.']);
    }
}
