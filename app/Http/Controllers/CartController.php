<?php

namespace App\Http\Controllers;

use App\Http\Requests\CartRequest;
use App\Models\BasicData;
use App\Models\Cart;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index()
    {
        $customer = auth('customer')->user();

        if (!$customer) {
            return redirect('/bejelentkezes')->with('error', 'Be kell jelentkezned a kosár megtekintéséhez.');
        }

        // A kosarat az elemeivel együtt töltjük be
        $cart = Cart::where('customer_id', $customer->id)
            ->with(['items' => function ($query) {
                $query->where('product_id', '<>', 1);
            }, 'items.product.unit', 'items.product.taxCategory', 'items.product.quantityDiscounts', 'items.product.productGroups'])
            ->first();

        $snapshot = [];
        if ($cart && $cart->items) {
            foreach ($cart->items as $item) {
                if (!$item->product) {
                    continue;
                }

                $snapshot[(int) $item->product_id] = (float) $item->product->display_gross_price;
            }
        }

        session()->put('cart_price_snapshot', $snapshot);


        return view('pages.cart',compact('cart'));
    }
    private function quantityLimitFor($customer): ?int
    {
        $max = $customer?->quantity_discount_max_quantity;

        return ($max !== null && (int) $max > 0) ? (int) $max : null;
    }

    public function add(CartRequest $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        try {

            $customer = $request->user('customer');

            $cart = Cart::firstOrCreate([
                'customer_id' => $customer->id,
            ]);

            $item = $cart->items()->where('product_id', $request->product_id)->first();

            $maxQuantity = $this->quantityLimitFor($customer);
            $limitMessage = null;

            if ($item) {

                // Mennyiségi egység ellenőrzése
                $unit_qty = $item->product->unit_qty ?? 1;
                if ($request->quantity % $unit_qty !== 0) {
                    return response()->json([
                        'result' => 'error',
                        'message' => "A mennyiségnek {$unit_qty} egységenként kell lennie."
                    ], 200);
                }

                $newQuantity = $item->quantity + $request->quantity;

                if ($maxQuantity !== null && $newQuantity > $maxQuantity) {
                    if ($item->quantity >= $maxQuantity) {
                        return response()->json([
                            'result' => 'error',
                            'message' => "Ebből a termékből legfeljebb {$maxQuantity} db rendelhető.",
                        ], 200);
                    }
                    $newQuantity = $maxQuantity;
                    $limitMessage = "A mennyiség a maximumra ({$maxQuantity} db) lett korlátozva.";
                }

                $item->quantity = $newQuantity;
                $item->save();
            } else {
                $quantity = (int) $request->quantity;

                if ($maxQuantity !== null && $quantity > $maxQuantity) {
                    $quantity = $maxQuantity;
                    $limitMessage = "A mennyiség a maximumra ({$maxQuantity} db) lett korlátozva.";
                }

                $cart->items()->create([
                    'product_id' => $request->product_id,
                    'quantity' => $quantity,
                ]);
            }
            $cart->touch();
        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'message' => $e->getMessage()], 200);
        }

        return response()->json([
            'result' => 'success',
            'cart_count' => $cart->items()->count(),
            'message' => $limitMessage,
            'limited' => $limitMessage !== null,
        ], 200);
    }

    function fetchSummary(Request $request)
    {
        $customer = $request->user('customer');

        $cart = Cart::where('customer_id', $customer->id)
        ->with(['items' => function ($query) {
            $query->where('product_id', '<>', 1);
        }, 'items.product.taxCategory', 'items.product.quantityDiscounts', 'items.product.productGroups'])
        ->first();


        if (!$cart) {
            return response()->json(['result' => 'error', 'error_message' => 'Cart not found'], 404);
        }

        $summary = [
            'total_items' => $cart->items->sum('quantity'),
            'total_price' => $cart->items->sum(function ($item) {
                return $item->discounted_row_gross_total ?? 0;
            }),
            'items' => $cart->items,
        ];

        return response()->json(['result' => 'success', 'summary' => $summary], 200);
    }

    public function removeItemFromCart(Request $request)
    {
        $customer = $request->user('customer');

        if (!$customer) {
            return response()->json(['result' => 'error', 'error_message' => 'Be kell jelentkezned a kosár módosításához.'], 401);
        }

        $cart = $customer->cart;

        if (!$cart) {
            return response()->json(['result' => 'error', 'error_message' => 'Kosár nem található.'], 404);
        }

        $item = $cart->items()->find($request->item_id);

        if (!$item) {
            return response()->json(['result' => 'error', 'error_message' => 'Kosár elem nem található.'], 404);
        }

        $cart->touch();

        $item->delete();

        return response()->json(['result' => 'success', 'message' => 'Elem eltávolítva a kosárból.'], 200);
    }

    public function changeItemQty(Request $request)
    {
        try {
            $request->validate([
                'item_id' => 'required|exists:cart_items,id',
                'quantity' => 'required|integer|min:1',
            ]);

            $customer = $request->user('customer');

            if (!$customer) {
                return response()->json([
                    'result' => 'error',
                    'message' => 'Be kell jelentkezned a kosár módosításához.'
                ], 401);
            }

            $cart = $customer->cart;

            if (!$cart) {
                return response()->json([
                    'result' => 'error',
                    'message' => 'Kosár nem található.'
                ], 404);
            }

            $item = $cart->items()->find($request->item_id);

            if (!$item) {
                return response()->json([
                    'result' => 'error',
                    'message' => 'Kosár elem nem található.'
                ], 404);
            }

            // Mennyiségi egység ellenőrzése
            $unit_qty = $item->product->unit_qty ?? 1;
            if ($request->quantity % $unit_qty !== 0) {
                return response()->json([
                    'result' => 'error',
                    'message' => "A mennyiségnek {$unit_qty} egységenként kell lennie."
                ], 422);
            }

            $maxQuantity = $this->quantityLimitFor($customer);
            $quantity = (int) $request->quantity;
            $limited = false;

            if ($maxQuantity !== null && $quantity > $maxQuantity) {
                $quantity = $maxQuantity;
                $limited = true;
            }

            $item->quantity = $quantity;
            $cart->touch();
            $item->save(); // Observer itt lefut

            return response()->json([
                'result' => 'success',
                'message' => $limited
                    ? "A mennyiség a maximumra ({$maxQuantity} db) lett korlátozva."
                    : 'Elem mennyisége frissítve.',
                'limited' => $limited,
                'new_quantity' => $item->quantity,
            ], 200);

        } catch (\App\Exceptions\OutOfStockException $e) {
            return response()->json([
                'result' => 'error',
                'message' => $e->getMessage()
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'result' => 'error',
                'message' => 'Érvénytelen adatok.',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'result' => 'error',
                'message' => 'Váratlan hiba történt.'
            ], 500);
        }
    }

    public function resetCarts(Request $request)
    {
        try {
            $days = BasicData::where('key', 'cart_expiration_days')->value('value') ?? 1; // Alapértelmezett 1 nap, ha nincs beállítva

            $expirationDate = now()->subDays($days);
            $deletedCount = \DB::table('carts')
                ->where('updated_at', '<', $expirationDate)
                ->delete();
        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'error_message' => $e->getMessage()], 500);
        }

        return response()->json(['result' => 'success', 'message' => 'Kosár törölve.'], 200);
    }
}
