<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PartnerAccessGranted;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerBillingAddress;
use App\Models\CustomerShippingAddress;
use App\Models\Category;
use App\Models\PartnerProduct;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['customers' => []]);
        }

        $customers = Customer::query()
            ->where(function ($query) use ($q) {
                $query->where('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(10)
            ->get(['id', 'first_name', 'last_name', 'email', 'phone', 'is_partner']);

        $payload = $customers->map(function ($customer) {
            $name = trim(($customer->last_name ?? '') . ' ' . ($customer->first_name ?? ''));

            return [
                'id' => $customer->id,
                'name' => $name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'is_partner' => (bool) ($customer->is_partner ?? false),
            ];
        })->values();

        return response()->json([
            'customers' => $payload,
        ]);
    }

    public function index()
    {
        $categories = Category::active()
            ->orderBy('title')
            ->get(['id', 'title']);

        return view('admin.sales.customers', [
            'categories' => $categories,
        ]);
    }

    public function data()
    {
        $customers = Customer::select([
            'id',
            'last_name',
            'first_name',
            'phone',
            'email',
            'is_partner',
            'status',
            'created_at as created',
            'updated_at as updated',
            'viewed_by',
            'viewed_at'
        ]);

        return DataTables::of($customers)
            ->addColumn('customer_name', function ($customer) {
                return $customer->last_name . " " . $customer->first_name;
            })
            ->filterColumn('id', function ($query, $keyword) {
                if (is_numeric($keyword)) {
                    $query->where('id', '=', $keyword);
                }
            })
            ->filterColumn('customer_name', function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('first_name', 'like', "%{$keyword}%")
                        ->orWhere('last_name', 'like', "%{$keyword}%");
                });
            })
            ->filterColumn('email', function ($query, $keyword) {
                $query->where('email', 'like', "%{$keyword}%");
            })
            ->filterColumn('status', function ($query, $keyword) {
                $query->where('status', '=', "{$keyword}");
            })
            ->filterColumn('is_partner', function ($query, $keyword) {
                $keyword = (string) $keyword;

                if ($keyword === 'has_price') {
                    $query->where('is_partner', 1)
                        ->whereExists(function ($q) {
                            $q->selectRaw('1')
                                ->from('products_to_partners')
                                ->whereColumn('products_to_partners.customer_id', 'customers.id');
                        });
                    return;
                }

                if ($keyword === '1' || $keyword === '0') {
                    $query->where('is_partner', (int) $keyword);
                }
            })
            ->editColumn('created_at', function ($customer) {
                return $customer->created ? \Carbon\Carbon::parse($customer->created)->format('Y-m-d H:i:s') : '';
            })
            ->addColumn('viewed_by', function ($customer) {
                if ($customer->viewed_by) {
                    return '<span title="Megtekintve: '
                        . ($customer->viewed_at ? \Carbon\Carbon::parse($customer->viewed_at)->format('Y-m-d H:i:s') : '-')
                        . '">' . e($customer->viewed_by) . '</span>';
                }
                return '<span class="text-warning"><i class="fa-solid fa-eye-slash"></i></span>';
            })
            ->addColumn('action', function ($customer) {
                $user = auth('admin')->user();
                $actions = '';

                if ($user && $user->can('edit-customer')) {
                    $actions .= '
                        <button class="btn btn-sm btn-primary edit" data-id="' . $customer->id . '" title="Szerkesztés">
                            <i class="fas fa-edit"></i>
                        </button>';
                }

                if ($user && $user->can('delete-customer')) {
                    $actions .= '
                        <button class="btn btn-sm btn-danger delete" data-id="' . $customer->id . '" title="Törlés">
                            <i class="fas fa-trash"></i>
                        </button>';
                }

                return $actions;
            })
            ->setRowClass(fn($customer) => $customer->viewed_by ? '' : 'fw-bold')
            ->rawColumns(['action', 'viewed_by'])
            ->make(true);
    }


    public function show($id)
    {
        return response()->json([
            'customer' => Customer::with([
                'orders.items',
                'cart.items.product',
                'billingAddresses',
                'shippingAddresses'
            ])->findOrFail($id),
            'countries' => config('countries'),
        ]);
    }

    public function addresses($id)
    {
        $customer = Customer::query()
            ->with([
                'billingAddresses' => fn ($q) => $q->latest('id'),
                'shippingAddresses' => fn ($q) => $q->latest('id'),
            ])
            ->findOrFail($id);

        return response()->json([
            'billing_addresses' => $customer->billingAddresses->values(),
            'shipping_addresses' => $customer->shippingAddresses->values(),
        ]);
    }

    public function deleteCartItem($id)
    {
        $cartItem = CartItem::findOrFail($id);
        $cartItem->delete();

        return response()->json(['success' => true, 'message' => 'Cart item deleted successfully.']);
    }

    public function showProductsToPartner(Request $request, $id)
    {
        $search = $request->query('product_search');
        $categoryId = $request->query('category_id');

        $categoryIds = null;
        if (is_string($categoryId) && is_numeric($categoryId)) {
            $category = Category::with('children')->find((int) $categoryId);
            if ($category) {
                $categoryIds = collect([$category->id])
                    ->merge($category->children->pluck('id'))
                    ->unique()
                    ->values()
                    ->toArray();
            }
        }

        $products = Product::with(['partnerProducts' => function ($query) use ($id) {
            $query->where('customer_id', $id);
        }])
            ->when($categoryIds, function ($query) use ($categoryIds) {
                $query->whereIn('cat_id', $categoryIds);
            })
            ->when($search, function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%");
            })
            ->get();

        return response()->json($products);
    }
    public function setProductPriceToPartner(Request $request)
    {
        $customer_id = $request->input('customer_id');
        $product_id = $request->input('product_id');
        $discount_gross_price = $request->input('discount_gross_price');

        $product = Product::query()->findOrFail($product_id);

        $base_price = $product->partner_gross_price;
        if ($base_price === null) {
            $base_price = $product->gross_price;
        }
        $base_price = (float) ($base_price ?? 0);

        $discount_percentage = null;
        if ($base_price > 0) {
            $discount_percentage = round((1 - ((float) $discount_gross_price / $base_price)) * 100, 4);
            $discount_percentage = max(-100, min(100, $discount_percentage));
        }

        $partner_product = PartnerProduct::updateOrCreate(
            ['customer_id' => $customer_id, 'product_id' => $product_id],
            [
                'discount_gross_price' => $discount_gross_price,
                'discount_percentage' => $discount_percentage,
            ]
        );

        return response()->json(['success' => true, 'message' => 'Egyedi partnerár beállítása sikeres volt.', 'data' => $partner_product]);
    }

    public function destroyProductPriceToPartner(Request $request)
    {
        $customer_id = $request->input('customer_id');
        $product_id = $request->input('product_id');

        $partner_product = PartnerProduct::where('customer_id', $customer_id)
            ->where('product_id', $product_id)
            ->first();

        if ($partner_product) {
            $partner_product->delete();
            return response()->json(['success' => true, 'message' => 'Egyedi partnerár törlése sikeres volt.']);
        }

        return response()->json(['success' => false, 'message' => 'Egyedi partnerár nem található.'], 404);
    }

    public function setProductPricePercentToPartner(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'discount_percentage' => 'required|numeric|min:-100|max:100',
        ]);

        $customer_id = (int) $request->input('customer_id');
        $percent = (float) $request->input('discount_percentage');

        $products = Product::all(['id', 'gross_price', 'partner_gross_price']);

        foreach ($products as $product) {

            $basePrice = $product->partner_gross_price;
            if ($basePrice === null) {
                $basePrice = $product->gross_price;
            }

            $discounted_price = round($basePrice * (1 - $percent / 100), 2);

            PartnerProduct::updateOrInsert(
                [
                    'customer_id' => $customer_id,
                    'product_id' => $product->id,
                ],
                [
                    'discount_gross_price' => $discounted_price,
                    'discount_percentage' => $percent,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }


        return response()->json(['success' => true, 'message' => 'Egyedi partnerár százalékos beállítása sikeres volt.']);
    }

    public function setProductPricePercentToPartnerByCategory(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'category_id' => 'required|integer|exists:categories,id',
            'discount_percentage' => 'required|numeric|min:-100|max:100',
        ]);

        $customer_id = (int) $request->input('customer_id');
        $categoryId = (int) $request->input('category_id');
        $percent = (float) $request->input('discount_percentage');

        $category = Category::with('children')->findOrFail($categoryId);
        $categoryIds = collect([$category->id])
            ->merge($category->children->pluck('id'))
            ->unique()
            ->values()
            ->toArray();

        $products = Product::query()
            ->whereIn('cat_id', $categoryIds)
            ->get(['id', 'gross_price', 'partner_gross_price']);

        foreach ($products as $product) {
            $basePrice = $product->partner_gross_price;
            if ($basePrice === null) {
                $basePrice = $product->gross_price;
            }

            $discounted_price = round($basePrice * (1 - $percent / 100), 2);

            PartnerProduct::updateOrInsert(
                [
                    'customer_id' => $customer_id,
                    'product_id' => $product->id,
                ],
                [
                    'discount_gross_price' => $discounted_price,
                    'discount_percentage' => $percent,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Kategória szerinti százalékos partnerár beállítása sikeres volt.',
            'data' => [
                'updated_products' => $products->count(),
            ],
        ]);
    }

    public function destroyAllProductPriceToPartner(Request $request)
    {
        $customer_id = $request->input('customer_id');

        PartnerProduct::where('customer_id', $customer_id)->delete();

        return response()->json(['success' => true, 'message' => 'Minden egyedi partnerár törlése sikeres volt.']);
    }

    public function updateShippingAddress(Request $request)
    {
        $shipping_address_id = $request->input('id');
        $shipping_address = CustomerShippingAddress::findOrFail($shipping_address_id);

        $shippingAddress = [
            'name' => $request->input('name'),
            'email' => $request->input('email'),
            'phone' => $request->input('phone'),
            'country' => $request->input('country'),
            'zip_code' => $request->input('zip_code'),
            'city' => $request->input('city'),
            'address_line' => $request->input('address_line'),
        ];
        $shipping_address->update($shippingAddress);

        return response()->json(['success' => true, 'message' => 'Shipping address updated successfully.']);
    }

    public function destroyShippingAddress(Request $request)
    {
        $shipping_address_id = $request->input('id');
        $shipping_address = CustomerShippingAddress::findOrFail($shipping_address_id);
        $shipping_address->delete();

        return response()->json(['success' => true, 'message' => 'Shipping address deleted successfully.']);
    }

    public function updateBillingAddress(Request $request)
    {
        $billing_address_id = $request->input('id');
        $billing_address = CustomerBillingAddress::findOrFail($billing_address_id);

        $billingAddress = [
            'name' => $request->input('name'),
            'tax_number' => $request->input('tax_number'),
            'country' => $request->input('country'),
            'zip_code' => $request->input('zip_code'),
            'city' => $request->input('city'),
            'address_line' => $request->input('address_line'),
        ];
        $billing_address->update($billingAddress);

        return response()->json(['success' => true, 'message' => 'Billing address updated successfully.']);
    }
    public function destroyBillingAddress(Request $request)
    {
        $billing_address_id = $request->input('id');
        $billing_address = CustomerBillingAddress::findOrFail($billing_address_id);
        $billing_address->delete();

        return response()->json(['success' => true, 'message' => 'Billing address deleted successfully.']);
    }

    public function destroy($id)
    {
        $customer = Customer::findOrFail($id);
        $customer->delete();

        return response()->json(['success' => true, 'message' => 'Customer deleted successfully.']);
    }
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'is_partner' => 'nullable|boolean',

            'address_country' => 'required|string|max:10',
            'address_zip_code' => 'required|string|max:20',
            'address_city' => 'required|string|max:100',
            'address_address_line' => 'required|string|max:255',
            'address_client_name' => 'nullable|string|max:255',
            'address_tax_number' => 'nullable|string|max:50',
        ]);

        try {
            $email = $request->input('email');
            $email = is_string($email) ? trim($email) : '';
            $email = $email !== '' ? mb_strtolower($email) : null;

            if (!is_null($email)) {
                $existing = Customer::where('email', $email)->first();
                if ($existing) {
                    return response()->json([
                        'message' => 'Ezzel az e-mail címmel már létezik vevő.',
                        'errors' => [
                            'email' => ['Ezzel az e-mail címmel már létezik vevő.'],
                        ],
                    ], 422);
                }
            }

            // Magyar névsorrend: vezetéknév az első szó
            $fullName = trim((string) $request->input('name'));
            $parts = preg_split('/\s+/u', $fullName) ?: [];
            $lastName = $parts[0] ?? $fullName;
            $firstName = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';

            $adminUser = auth('admin')->user();
            $markViewed = $request->boolean('created_from_invoice') && $adminUser;

            $customer = Customer::create([
                'first_name' => $firstName !== '' ? $firstName : $lastName,
                'last_name' => $lastName,
                'email' => $email ?? ('vevo-' . uniqid() . '@localhost'),
                'phone' => $request->input('phone') ?: null,
                'password' => bcrypt(\Illuminate\Support\Str::random(32)),
                'is_partner' => $request->boolean('is_partner') ? 1 : 0,
                'status' => $markViewed ? 'inactive' : 'active',
                'viewed_by' => $markViewed ? $adminUser->name : null,
                'viewed_at' => $markViewed ? now() : null,
            ]);

            CustomerBillingAddress::create([
                'customer_id' => $customer->id,
                'name' => $request->input('address_client_name') ?: $fullName,
                'tax_number' => $request->input('address_tax_number') ?: null,
                'country' => $request->input('address_country') ?: 'HU',
                'zip_code' => $request->input('address_zip_code'),
                'city' => $request->input('address_city'),
                'address_line' => $request->input('address_address_line'),
            ]);

            return response()->json([
                'message' => 'Sikeres mentés!',
                'customer' => $customer,
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Vevő mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request)
    {
        $customer = Customer::findOrFail($request->input('id'));

        $was_inactive = $customer->status; // korábbi állapot

        if ($request->has('password') && !empty($request->input('password'))) {
            $customer->password = bcrypt($request->input('password'));
        }

        $customer->update($request->only([
            'first_name',
            'last_name',
            'email',
            'phone',
            'is_partner',
            'fgaz',
            'status'
        ]) + [
            'quantity_discount_max_quantity' => ($request->input('quantity_discount_max_quantity') !== null
                && $request->input('quantity_discount_max_quantity') !== ''
                && (int) $request->input('quantity_discount_max_quantity') > 0)
                ? (int) $request->input('quantity_discount_max_quantity')
                : null,
        ]);

        $updated_customer = $customer->fresh();

        // Ha most lett partner
        if ($was_inactive == 'inactive' && $updated_customer->status == 'active' && $updated_customer->is_partner == 1) {
            Mail::to($updated_customer->email)->send(new PartnerAccessGranted($updated_customer));
        }

        return response()->json(['success' => true, 'message' => 'Customer updated successfully.', 'customer' => $customer]);
    }
}
