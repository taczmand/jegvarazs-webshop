<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PartnerProduct;
use App\Models\Product;
use App\Models\ProductGroupQuantityDiscount;
use App\Models\ProductQuantityDiscount;
use App\Models\ProductPhoto;
use App\Models\Warehouse;
use App\Services\Admin\ProductService;
use App\Services\Search\ProductSearchIndexer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ProductController extends Controller
{
    protected $product_service;

    public function __construct(ProductService $service)
    {
        $this->product_service = $service;
    }
    public function index()
    {
        $categories = Category::orderBy('title')->get();
        $warehouses = Warehouse::orderBy('name')->get(['id', 'name']);
        return view('admin.products.products', compact('categories', 'warehouses'));
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $customerId = $request->query('customer_id');
        $showPartnerPrices = $request->boolean('show_partner_prices');

        $warehouseIdRaw = $request->query('warehouse_id');

        $warehouseId = (
            $warehouseIdRaw !== null
            && $warehouseIdRaw !== ''
            && is_numeric($warehouseIdRaw)
        )
            ? (int) $warehouseIdRaw
            : null;

        if ($q === '' && !$request->boolean('favorites')) {
            return response()->json(['products' => []]);
        }

        $customer = null;

        if (
            $customerId !== null
            && $customerId !== ''
            && is_numeric($customerId)
        ) {
            $customer = Customer::query()
                ->find((int) $customerId);
        }

        $products = Product::query()
            ->with(['taxCategory', 'unit', 'quantityDiscounts', 'productGroups'])
            ->select([
                'products.id',
                'products.title',
                'products.barcode',
                'products.gross_price',
                'products.partner_gross_price',
                'products.tax_id',
                'products.unit_qty',
                'products.unit_id',
                'products.stock_tracking',
            ])
            ->where(function ($query) use ($q) {
                $query
                    ->where('products.title', 'like', "%{$q}%")
                    ->orWhere('products.barcode', '=', $q)
                    ->orWhere(
                        'products.id',
                        '=',
                        is_numeric($q) ? (int) $q : 0
                    );
            })
            ->when($request->boolean('favorites'), function ($query) {
                $query->where('products.favorite', true);
            })
            ->when($warehouseId !== null, function ($query) use ($warehouseId) {
                $query
                    ->leftJoin('product_stocks', function ($join) use ($warehouseId) {
                        $join
                            ->on('product_stocks.product_id', '=', 'products.id')
                            ->where(
                                'product_stocks.warehouse_id',
                                '=',
                                $warehouseId
                            );
                    })
                    ->addSelect(
                        DB::raw(
                            'COALESCE(product_stocks.quantity, 0) as available_quantity'
                        )
                    );
            })
            ->orderBy('products.title')
            ->limit(20)
            ->addSelect([
                'main_photo_path' => ProductPhoto::query()
                    ->select('path')
                    ->whereColumn(
                        'product_photos.product_id',
                        'products.id'
                    )
                    ->orderByDesc('is_main')
                    ->limit(1),
            ])
            ->get();


        /*
         * Összes raktár lekérése
         */
        $warehouses = Warehouse::query()
            ->select([
                'id',
                'name',
            ])
            ->orderBy('name')
            ->get();


        /*
         * A keresésben szereplő termékek összes készletének lekérése.
         *
         * Nincs ProductStock model, ezért közvetlenül a táblát használjuk.
         */
        $productStocks = DB::table('product_stocks')
            ->select([
                'product_id',
                'warehouse_id',
                'quantity',
            ])
            ->whereIn(
                'product_id',
                $products->pluck('id')->all()
            )
            ->get()
            ->groupBy('product_id');


        /*
         * Partner kedvezményes árak
         */
        $partnerDiscounts = collect();

        if (
            $customer
            && $customer->is_partner
            && $products->isNotEmpty()
        ) {
            $partnerDiscounts = PartnerProduct::query()
                ->where('customer_id', $customer->id)
                ->whereIn(
                    'product_id',
                    $products->pluck('id')->all()
                )
                ->pluck(
                    'discount_gross_price',
                    'product_id'
                );
        }


        $payload = $products
            ->map(function (
                $p
            ) use (
                $customer,
                $partnerDiscounts,
                $showPartnerPrices,
                $warehouses,
                $productStocks
            ) {
                $now = now();
                $effective = (float) ($p->gross_price ?? 0);

                if ($customer && $customer->is_partner) {
                    $disc = $partnerDiscounts->get($p->id);

                    if ($disc !== null) {
                        $effective = (float) $disc;
                    } elseif ($p->partner_gross_price !== null) {
                        $effective = (float) $p->partner_gross_price;
                    }
                } elseif (
                    !$customer
                    && $showPartnerPrices
                    && $p->partner_gross_price !== null
                ) {
                    $effective = (float) $p->partner_gross_price;
                }


                /*
                 * Az adott termék készleteinek gyors lookup táblája:
                 *
                 * [
                 *     warehouse_id => quantity
                 * ]
                 */
                $stocksByWarehouse = ($productStocks->get($p->id) ?? collect())
                    ->pluck('quantity', 'warehouse_id');


                /*
                 * MINDEN raktár bekerül.
                 * Ha nincs készlet rekord, akkor quantity = 0.
                 */
                $warehouseStocks = $warehouses
                    ->map(function ($warehouse) use ($stocksByWarehouse) {
                        return [
                            'id' => $warehouse->id,
                            'name' => $warehouse->name,
                            'quantity' => (float) (
                                $stocksByWarehouse->get($warehouse->id) ?? 0
                            ),
                        ];
                    })
                    ->values();


                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'barcode' => $p->barcode,
                    'gross_price' => $p->gross_price,
                    'partner_gross_price' => $p->partner_gross_price,
                    'effective_gross_price' => $effective,
                    'main_photo_path' => $p->main_photo_path,
                    'image_url' => $p->main_photo_path
                        ? asset('storage/' . ltrim($p->main_photo_path, '/'))
                        : null,

                    /*
                     * A kiválasztott raktár készlete.
                     */
                    'available_quantity' => isset($p->available_quantity)
                        ? (float) $p->available_quantity
                        : null,

                    /*
                     * Minden raktár készlete.
                     */
                    'warehouses' => $warehouseStocks,

                    'tax_value' => $p->taxCategory?->tax_value,
                    'stock_tracking' => (bool) ($p->stock_tracking ?? true),
                    'unit_qty' => $p->unit_qty,
                    'unit_name' => $p->unit?->name,
                    'unit_abbreviation' => $p->unit?->abbreviation,

                    /*
                     * Aktív mennyiségi kedvezmény szabályok a
                     * kedvezményes előnézeti árhoz.
                     */
                    'quantity_discounts' => $p->quantityDiscounts
                        ->filter(fn ($r) => (bool) $r->is_active
                            && (!$r->starts_at || $r->starts_at->lte($now))
                            && (!$r->ends_at || $r->ends_at->gte($now)))
                        ->map(fn ($r) => [
                            'min_quantity' => (int) $r->min_quantity,
                            'discount_type' => $r->discount_type,
                            'discount_value' => (float) $r->discount_value,
                        ])
                        ->values(),
                    'product_group_ids' => $p->productGroups
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->values(),
                ];
            })
            ->values();

        /*
         * Aktív termékcsoport mennyiségi kedvezmény szabályok
         * csoportonként csoportosítva (product_group_id => rules).
         */
        $groupIds = $products
            ->flatMap(fn ($p) => $p->productGroups->pluck('id'))
            ->unique()
            ->values();

        $groupQuantityDiscounts = $groupIds->isEmpty()
            ? collect()
            : ProductGroupQuantityDiscount::query()
                ->whereIn('product_group_id', $groupIds->all())
                ->get()
                ->filter(fn ($r) => (bool) $r->is_active
                    && (!$r->starts_at || $r->starts_at->lte(now()))
                    && (!$r->ends_at || $r->ends_at->gte(now())))
                ->groupBy('product_group_id')
                ->map(fn ($rules) => $rules->map(fn ($r) => [
                    'base_quantity' => (int) $r->base_quantity,
                    'percent_per_step' => (float) $r->percent_per_step,
                    'max_percent' => $r->max_percent !== null ? (float) $r->max_percent : null,
                ])->values());

        return response()->json([
            'products' => $payload,
            'group_quantity_discounts' => $groupQuantityDiscounts,
        ]);
    }

    public function data()
    {
        $warehouseIdRaw = request()->input('warehouse_id');
        $warehouseId = (
            $warehouseIdRaw !== null
            && $warehouseIdRaw !== ''
            && is_numeric($warehouseIdRaw)
        )
            ? (int) $warehouseIdRaw
            : null;

        $products = Product::with(['category', 'taxCategory'])
            ->select([
                'products.id',
                'products.title',
                'products.barcode',
                'products.in_stock',
                'products.gross_price',
                'products.partner_gross_price',
                'products.status',
                'products.created_at',
                'products.cat_id',
                'products.tax_id'
            ])
            ->when($warehouseId !== null, function ($query) use ($warehouseId) {
                $query
                    ->leftJoin('product_stocks', function ($join) use ($warehouseId) {
                        $join
                            ->on('product_stocks.product_id', '=', 'products.id')
                            ->where('product_stocks.warehouse_id', '=', $warehouseId);
                    })
                    ->addSelect(DB::raw('COALESCE(product_stocks.quantity, 0) as warehouse_quantity'));
            })
            ->when(request()->boolean('only_in_stock'), function ($query) use ($warehouseId) {
                $query->whereExists(function ($sub) use ($warehouseId) {
                    $sub->select(DB::raw(1))
                        ->from('product_stocks as ps')
                        ->whereColumn('ps.product_id', 'products.id')
                        ->where('ps.quantity', '>', 0);

                    if ($warehouseId !== null) {
                        $sub->where('ps.warehouse_id', '=', $warehouseId);
                    }
                });
            })
            ->addSelect([
                'in_cart_count' => CartItem::query()
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('cart_items.product_id', 'products.id'),
                'main_photo_path' => ProductPhoto::query()
                    ->select('path')
                    ->whereColumn('product_photos.product_id', 'products.id')
                    ->orderByDesc('is_main')
                    ->limit(1),
            ]);

        return DataTables::of($products)
            // ID szűrés: pontos egyezés
            ->filterColumn('id', function ($query, $keyword) {
                if (is_numeric($keyword)) {
                    $query->where('products.id', $keyword);
                }
            })
            ->filterColumn('category', function ($query, $keyword) {
                $query->whereHas('category', function ($q) use ($keyword) {
                    $q->where('id', '=', "{$keyword}");
                });
            })
            ->filterColumn('status', function ($query, $keyword) {
                $query->where('status', '=', "{$keyword}");
            })
            ->addColumn('photo_url', function ($product) {
                $path = $product->main_photo_path;
                if ($path) {
                    return asset('storage/' . ltrim($path, '/'));
                }
                return asset('static_media/no-image.jpg');
            })
            ->addColumn('category', function ($product) {
                return $product->category ? $product->category->title : '';
            })
            ->editColumn('gross_price', function ($product) {
                return number_format($product->gross_price, 0, ',', ' ') . ' Ft';
            })
            ->editColumn('partner_gross_price', function ($product) {
                return number_format($product->partner_gross_price, 0, ',', ' ') . ' Ft';
            })
            ->addColumn('tax_value', function ($product) {
                return $product->taxCategory?->tax_value . '%' ?? '';
            })
            ->orderColumn('warehouse_quantity', function ($query, $order) use ($warehouseId) {
                if ($warehouseId !== null) {
                    $query->orderByRaw('COALESCE(product_stocks.quantity, 0) ' . ($order === 'asc' ? 'asc' : 'desc'));
                }
            })
            ->addColumn('warehouse_quantity', function ($product) {
                return $product->warehouse_quantity ?? null;
            })
            ->editColumn('created_at', function ($product) {
                return $product->created_at ? $product->created_at->format('Y-m-d H:i:s') : '';
            })
            ->addColumn('in_cart', function ($product) {
                return (int) ($product->in_cart_count ?? 0) > 0;
            })
            ->addColumn('action', function ($product) {
                $user = auth('admin')->user();
                $buttons = '';

                if ($user && $user->can('edit-product')) {
                    $buttons .= '
                        <button class="btn btn-sm btn-primary edit" data-id="' . $product->id . '" title="Szerkesztés">
                            <i class="fas fa-edit"></i>
                        </button>
                    ';
                }

                if ($user && $user->can('delete-product')) {
                    $buttons .= '
                        <button class="btn btn-sm btn-danger delete" data-id="' . $product->id . '" title="Törlés">
                            <i class="fas fa-trash"></i>
                        </button>
                    ';
                }

                return $buttons;
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function export()
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('view-products')) {
            abort(403);
        }

        $warehouseIdRaw = request()->input('warehouse_id');
        $warehouseId = (
            $warehouseIdRaw !== null
            && $warehouseIdRaw !== ''
            && is_numeric($warehouseIdRaw)
        )
            ? (int) $warehouseIdRaw
            : null;

        $products = Product::with(['category', 'taxCategory'])
            ->select([
                'products.id',
                'products.title',
                'products.barcode',
                'products.gross_price',
                'products.partner_gross_price',
                'products.status',
                'products.created_at',
                'products.cat_id',
                'products.tax_id',
            ])
            ->when(request()->boolean('only_in_stock'), function ($query) use ($warehouseId) {
                $query->whereExists(function ($sub) use ($warehouseId) {
                    $sub->select(DB::raw(1))
                        ->from('product_stocks as ps')
                        ->whereColumn('ps.product_id', 'products.id')
                        ->where('ps.quantity', '>', 0);

                    if ($warehouseId !== null) {
                        $sub->where('ps.warehouse_id', '=', $warehouseId);
                    }
                });
            });

        $id = trim((string) request()->input('id', ''));
        if ($id !== '' && is_numeric($id)) {
            $products->where('products.id', '=', (int) $id);
        }

        $title = trim((string) request()->input('title', ''));
        if ($title !== '') {
            $like = '%' . addcslashes($title, '\\%_') . '%';
            $products->where('products.title', 'like', $like);
        }

        $categoryId = trim((string) request()->input('category', ''));
        if ($categoryId !== '') {
            $products->whereHas('category', function ($q) use ($categoryId) {
                $q->where('id', '=', $categoryId);
            });
        }

        $status = trim((string) request()->input('status', ''));
        if ($status !== '') {
            $products->where('products.status', '=', $status);
        }

        $rows = $products->orderBy('products.id')->get();

        // Készletek lekérése termékenként (összesítve és a kiválasztott raktárra)
        $stocksByProduct = [];
        if ($rows->isNotEmpty()) {
            $stockRows = DB::table('product_stocks')
                ->select(['product_id', 'warehouse_id', 'quantity'])
                ->whereIn('product_id', $rows->pluck('id')->all())
                ->get();

            foreach ($stockRows as $stockRow) {
                $pid = (int) $stockRow->product_id;
                if (!isset($stocksByProduct[$pid])) {
                    $stocksByProduct[$pid] = ['total' => 0.0, 'warehouse' => 0.0];
                }
                $qty = (float) $stockRow->quantity;
                $stocksByProduct[$pid]['total'] += $qty;
                if ($warehouseId !== null && (int) $stockRow->warehouse_id === $warehouseId) {
                    $stocksByProduct[$pid]['warehouse'] += $qty;
                }
            }
        }

        $warehouseName = null;
        if ($warehouseId !== null) {
            $warehouseName = Warehouse::query()->where('id', $warehouseId)->value('name');
        }

        $fileName = 'termekek_' . now()->format('Ymd_His') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\ProductsExport($rows, $stocksByProduct, $warehouseName),
            $fileName
        );
    }

    public function quantityDiscounts($id)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod.'], 403);
        }

        $product = Product::query()->findOrFail($id);

        $discounts = ProductQuantityDiscount::query()
            ->where('product_id', $product->id)
            ->orderBy('min_quantity')
            ->get();

        return response()->json([
            'product_id' => $product->id,
            'discounts' => $discounts,
        ]);
    }

    public function storeQuantityDiscount(Request $request, $id)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod.'], 403);
        }

        $product = Product::query()->findOrFail($id);

        $data = $request->validate([
            'min_quantity' => 'required|integer|min:1',
            'discount_type' => 'required|in:percent,fixed',
            'discount_value' => 'required|numeric|min:0',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'is_active' => 'nullable|boolean',
        ]);

        $data['product_id'] = $product->id;
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        $discount = ProductQuantityDiscount::create($data);

        return response()->json([
            'message' => 'Kedvezmény mentve.',
            'discount' => $discount,
        ]);
    }

    public function updateQuantityDiscount(Request $request, ProductQuantityDiscount $discount)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod.'], 403);
        }

        $data = $request->validate([
            'min_quantity' => 'required|integer|min:1',
            'discount_type' => 'required|in:percent,fixed',
            'discount_value' => 'required|numeric|min:0',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'is_active' => 'nullable|boolean',
        ]);

        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $discount->update($data);

        return response()->json([
            'message' => 'Kedvezmény frissítve.',
            'discount' => $discount->fresh(),
        ]);
    }

    public function destroyQuantityDiscount(ProductQuantityDiscount $discount)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod.'], 403);
        }

        $discount->delete();

        return response()->json([
            'message' => 'Kedvezmény törölve.',
        ]);
    }


    /**
     * AJAX endpoint: adott termék adatainak lekérése JSON-ként.
     */
    public function show($id)
    {
        try {
            $product = Product::query()->findOrFail($id);

            $productData = $this->product_service->getProductWithPivotMeta($id);
            if (!$productData) {
                return response()->json(['message' => 'Termék nem található'], 404);
            }

            $discounts = ProductQuantityDiscount::query()
                ->where('product_id', $product->id)
                ->orderBy('min_quantity')
                ->get();

            $original = $productData->getData(true);
            $original['quantity_discounts'] = $discounts;

            return response()->json($original);
        } catch (\Exception $e) {
            \Log::error('Termék mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a termék lekérdezése közben.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function historyData($id)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod a termék történetének megtekintéséhez.'], 403);
        }

        $productId = (int) $id;
        if ($productId <= 0) {
            return response()->json(['message' => 'Érvénytelen termék azonosító.'], 422);
        }

        $items = \DB::table('user_actions')
            ->leftJoin('users', 'user_actions.user_id', '=', 'users.id')
            ->where('user_actions.model', '=', 'products')
            ->where('user_actions.model_id', '=', $productId)
            ->select([
                'user_actions.id',
                'users.name as user_name',
                'user_actions.action',
                'user_actions.data',
                'user_actions.created_at',
            ])
            ->orderBy('user_actions.created_at', 'desc');

        return DataTables::of($items)
            ->editColumn('action', function ($row) {
                $map = [
                    'created' => 'Létrehozott',
                    'updated' => 'Frissített',
                    'deleted' => 'Törölt',
                ];
                $a = (string) ($row->action ?? '');
                return $map[$a] ?? $a;
            })
            ->editColumn('data', function ($row) {
                $data = $row->data;
                if (is_string($data)) {
                    $decoded = json_decode($data, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $data = $decoded;
                    }
                }

                if (!is_array($data)) {
                    return $data;
                }

                if (!array_key_exists('old', $data) && !array_key_exists('new', $data)) {
                    $data = [
                        'new' => $data,
                    ];
                }

                $old = isset($data['old']) && is_array($data['old']) ? $data['old'] : [];
                $new = isset($data['new']) && is_array($data['new']) ? $data['new'] : [];

                $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
                sort($keys);

                $changes = [];
                foreach ($keys as $k) {
                    if ($k === '_record') {
                        continue;
                    }
                    $before = $old[$k] ?? null;
                    $after = $new[$k] ?? null;
                    if ($before === $after) {
                        continue;
                    }
                    $changes[] = [
                        'field' => (string) $k,
                        'old' => $before,
                        'new' => $after,
                    ];
                }

                return [
                    'old' => $old,
                    'new' => $new,
                    'changes' => $changes,
                ];
            })
            ->make(true);
    }

    public function stocksData($id)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-product')) {
            return response()->json(['message' => 'Nincs jogosultságod a raktárkészletek megtekintéséhez.'], 403);
        }

        $productId = (int) $id;
        if ($productId <= 0) {
            return response()->json(['message' => 'Érvénytelen termék azonosító.'], 422);
        }

        $hasAnyStock = DB::table('product_stocks')
            ->where('product_id', '=', $productId)
            ->exists();

        $items = DB::table('warehouses')
            ->leftJoin('product_stocks', function ($join) use ($productId) {
                $join->on('product_stocks.warehouse_id', '=', 'warehouses.id')
                    ->where('product_stocks.product_id', '=', $productId);
            })
            ->select([
                'warehouses.id as warehouse_id',
                'warehouses.name as warehouse_name',
                DB::raw('COALESCE(product_stocks.quantity, 0) as quantity'),
                'product_stocks.updated_at as updated_at',
            ])
            ->orderBy('warehouses.name');

        return DataTables::of($items)
            ->editColumn('quantity', function ($row) {
                $qty = $row->quantity;
                if ($qty === null || $qty === '') {
                    return '0';
                }
                return rtrim(rtrim(number_format((float) $qty, 3, '.', ''), '0'), '.');
            })
            ->editColumn('updated_at', function ($row) {
                return $row->updated_at ? (string) $row->updated_at : '';
            })
            ->with('has_any_stock', $hasAnyStock)
            ->make(true);
    }

    public function meta()
    {
        $all_meta = $this->product_service->getAllMeta();

        if (!$all_meta) {
            return response()->json(['message' => 'Nem található meta'], 404);
        }

        return response()->json($all_meta);
    }

    public function store(ProductRequest $request)
    {
        try {
            $product = $this->product_service->store($request->all());

            return response()->json([
                'message' => 'Sikeres mentés!',
                'product' => $product,
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function quickStore(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'gross_price' => ['required', 'numeric', 'min:0'],
            'tax_id' => ['required', 'integer', 'exists:tax_categories,id'],
            'barcode' => ['nullable', 'string', 'max:255', 'unique:products,barcode'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'partner_gross_price' => ['nullable', 'numeric', 'min:0'],
            'stock_tracking' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'A megnevezés megadása kötelező.',
            'gross_price.required' => 'A bruttó ár megadása kötelező.',
            'gross_price.numeric' => 'A bruttó ár szám kell legyen.',
            'tax_id.required' => 'Az áfa kulcs kiválasztása kötelező.',
            'tax_id.exists' => 'A kiválasztott áfa kulcs nem létezik.',
            'barcode.unique' => 'Ez a vonalkód már foglalt.',
            'unit_id.exists' => 'A kiválasztott mértékegység nem létezik.',
        ]);

        $title = trim((string) $validated['title']);
        $grossPrice = (float) $validated['gross_price'];
        $partnerPrice = isset($validated['partner_gross_price']) && $validated['partner_gross_price'] !== ''
            ? (float) $validated['partner_gross_price']
            : $grossPrice;

        $slug = Str::slug($title);
        if ($slug === '' || Product::query()->where('slug', $slug)->exists()) {
            $slug = ($slug !== '' ? $slug . '-' : 'termek-') . Str::lower(Str::random(6));
        }

        $product = Product::create([
            'title' => $title,
            'slug' => $slug,
            'barcode' => ($validated['barcode'] ?? '') !== '' ? trim((string) $validated['barcode']) : null,
            'description' => null,
            'stock_tracking' => $request->boolean('stock_tracking'),
            'in_stock' => true,
            'favorite' => false,
            'unit_qty' => 1,
            'unit_id' => $validated['unit_id'] ?? null,
            'gross_price' => $grossPrice,
            'partner_gross_price' => $partnerPrice,
            'tax_id' => (int) $validated['tax_id'],
            'cat_id' => null,
            'brand_id' => null,
            'status' => 'active',
        ]);

        $product->load(['taxCategory', 'unit']);

        try {
            app(ProductSearchIndexer::class)->rebuild($product);
        } catch (\Throwable $e) {
            \Log::warning('Quick termék search index hiba: ' . $e->getMessage());
        }

        $warehouses = Warehouse::query()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get();

        return response()->json([
            'message' => 'Termék létrehozva.',
            'product' => [
                'id' => $product->id,
                'title' => $product->title,
                'barcode' => $product->barcode,
                'gross_price' => $product->gross_price,
                'partner_gross_price' => $product->partner_gross_price,
                'effective_gross_price' => $partnerPrice,
                'image_url' => null,
                'available_quantity' => null,
                'warehouses' => $warehouses->map(fn ($w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'quantity' => 0,
                ])->values(),
                'tax_value' => $product->taxCategory?->tax_value,
                'stock_tracking' => (bool) $product->stock_tracking,
                'unit_qty' => $product->unit_qty,
                'unit_name' => $product->unit?->name,
                'unit_abbreviation' => $product->unit?->abbreviation,
            ],
        ], 201);
    }

    public function update(ProductRequest $request)
    {
        try {
            $product = $this->product_service->update($request->all());

            return response()->json([
                'message' => 'Sikeres mentés!',
                'product' => $product,
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateProductPhotoAlt(Request $request) {
        try {
            $product_photo = ProductPhoto::findOrFail($request->id);
            $product_photo->alt = $request->alt;
            $product_photo->save();

            return response()->json([
                'message' => 'Sikeres mentés!',
                'product_photo' => $product_photo,
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék kép alt mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }

    }

    public function setPrimaryProductPhoto(Request $request) {
        try {
            $product_photo = ProductPhoto::findOrFail($request->id);
            $product = $product_photo->product;

            // Először minden képet nem primary-re állítunk
            $product->photos()->update(['is_main' => false]);

            // Majd az aktuális képet primary-re állítjuk
            $product_photo->is_main = true;
            $product_photo->save();

            return response()->json([
                'message' => 'Sikeres mentés!',
                'product_photo' => $product_photo,
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék fő kép mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }

    }

    public function deleteProductPhoto(Request $request) {
        try {
            $product_photo = ProductPhoto::findOrFail($request->id);

            Storage::disk('public')->delete($product_photo->path);
            $product_photo->delete();


            return response()->json([
                'message' => 'Sikeres törlés!',
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék kép törlési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a törlés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request) {

        $product = Product::findOrFail($request->id);

        try {
            // Először töröljük a termékhez tartozó képeket
            foreach ($product->photos as $photo) {
                Storage::disk('public')->delete($photo->path);
                $photo->delete();
            }

            // Majd töröljük magát a terméket
            $product->delete();

            return response()->json([
                'message' => 'Sikeres törlés!',
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék törlési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a törlés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }

    }

    public function fetchWithCategories() {
        $categories = Category::with(['products'])
            ->orderBy('title')
            ->get();

        return response()->json($categories);
    }

    public function uploadProductPhotos(Request $request) {
        try {
            $uploaded_photos = $this->product_service->uploadProductPhotos($request->all());

            return response()->json([
                'message' => 'Sikeres feltöltés!',
                'photos' => $uploaded_photos,
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék kép feltöltési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a feltöltés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function setProductInline(Request $request) {
        try {
            $product = Product::findOrFail($request->id);

            $old_gross_price = (float) ($product->gross_price ?? 0);
            $old_partner_gross_price = $product->partner_gross_price;
            $old_base_partner_price = (float) (($old_partner_gross_price !== null ? $old_partner_gross_price : $old_gross_price) ?? 0);
            $product->update([
                $request->field => $request->value,
            ]);

            $fresh = $product->fresh();
            $new_gross_price = (float) ($fresh->gross_price ?? 0);
            $new_partner_gross_price = $fresh->partner_gross_price;
            $new_base_partner_price = (float) (($new_partner_gross_price !== null ? $new_partner_gross_price : $new_gross_price) ?? 0);

            $field = (string) $request->field;
            if (in_array($field, ['gross_price', 'partner_gross_price'], true) && $new_base_partner_price !== $old_base_partner_price) {
                $this->product_service->sync_partner_discount_prices($fresh);
            }

            return response()->json([
                'message' => 'Sikeres módosítás!',
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Termék módosítási hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a módosítás során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }
}
