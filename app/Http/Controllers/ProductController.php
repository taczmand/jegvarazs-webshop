<?php

namespace App\Http\Controllers;

use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Models\WatchedProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // Query paraméterek
        $tags = $request->query('tag');
        $brands = $request->query('brand');
        $attributes = $request->query('attribute');
        $sortBy = $request->query('sortBy');
        $itemsPerPage = $request->query('itemsPerPage', 36);

        // Alap query
        $query = Product::with(['category', 'photos', 'tags', 'quantityDiscounts'])
            ->where('status', 'active');

        $allProductIds = $query->pluck('id');

        // 🔍 Tag szűrés, ha van
        if ($tags) {
            $tagTokens = array_values(array_filter(array_map('trim', explode('|', (string) $tags)), function ($v) {
                return $v !== '';
            }));

            $numericTagIds = array_values(array_filter($tagTokens, function ($v) {
                return ctype_digit((string) $v);
            }));

            $nameTokens = array_values(array_filter($tagTokens, function ($v) {
                return !ctype_digit((string) $v);
            }));

            $resolvedNameTagIds = [];
            if (!empty($nameTokens)) {
                $resolvedNameTagIds = Tag::query()
                    ->whereIn('name', $nameTokens)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->all();
            }

            $resolvedTagIds = array_values(array_unique(array_merge($numericTagIds, $resolvedNameTagIds)));

            if (empty($resolvedTagIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('tags', function ($q) use ($resolvedTagIds) {
                    $q->whereIn('tag_id', $resolvedTagIds);
                });
            }
        }

        // 🔍 Brand szűrés, ha van
        if ($brands) {
            $brandArray = explode('|', $brands);
            $query->whereHas('brands', function ($q) use ($brandArray) {
                $q->whereIn('brand_id', $brandArray);
            });
        }

        // 🔍 Attribútum szűrés, ha van
        if ($attributes) {
            // pl.: "3:Fehér|1:3,5 kW|2:A+++/A++" (lehet URL-encoded is)
            $attributeArray = array_filter(explode('|', rawurldecode($attributes)), function ($v) {
                return trim($v) !== '';
            });

            foreach ($attributeArray as $attr) {
                // csak az első ":"-nál vágunk, mert az érték tartalmazhat kettőspontot is
                [$attrId, $value] = array_pad(explode(':', $attr, 2), 2, null);

                if (!$attrId || !$value) {
                    continue; // hibás formátum, kihagyjuk
                }

                $attrId = trim($attrId);
                $value  = trim($value);


                // minden attribútumra külön whereHas -> így biztosítjuk,
                // hogy minden feltételre legyen találat
                $query->whereHas('attributes', function ($q) use ($attrId, $value) {
                    $q->where('attribute_id', $attrId)
                        ->where('value', $value);
                });
            }
        }


        // 🔃 Rendezés
        switch ($sortBy) {
            case 'productDesc':
                $query->orderBy('title', 'desc');
                break;
            case 'priceAsc':
                $query->orderBy('gross_price', 'asc');
                break;
            case 'priceDesc':
                $query->orderBy('gross_price', 'desc');
                break;
            case 'productAsc':
                $query->orderBy('title', 'asc');
                break;
            default:
                $query->orderBy('title', 'asc'); // alapértelmezett
        }



        // Pagináció
        $products = $query->paginate($itemsPerPage)->withQueryString();

        $tags = Tag::whereHas('products', function ($q) use ($allProductIds) {
            $q->whereIn('products.id', $allProductIds);
        })->pluck('id', 'name');

        $brands = Brand::whereHas('products', function ($q) use ($allProductIds) {
            $q->whereIn('products.id', $allProductIds);
        })->pluck('id', 'title');


        $attributes = Attribute::select('attributes.id', 'attributes.name', 'product_attributes.value')
            ->join('product_attributes', 'attributes.id', '=', 'product_attributes.attribute_id')
            ->whereIn('product_attributes.product_id', $allProductIds)
            ->where('attributes.show_filter', true)
            ->distinct()
            ->get()
            ->groupBy('name');

        $latest_products = Product::with(['photos'])
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        $allProductsQuery = Product::where('status', 'active');
        $minPrice = $allProductsQuery->min('gross_price');
        $maxPrice = $allProductsQuery->max('gross_price');

        $nav = collect();

        $nav->prepend([
            'title' => 'Termékek',
            'url' => route('products.index'),
        ]);

        $nav->prepend([
            'title' => 'Főoldal',
            'url' => route('index'),
        ]);

        // Ha van szűrés, akkor a product_count a szűrt termékek száma
        if ($tags || $brands || $attributes) {
            $product_count = $products->total();
        } else {
            $product_count = $allProductsQuery->count();
        }

        return view('pages.products.index', [
            'products' => $products,
            'breadcrumbs' => [
                'page_title' => 'Termékek',
                'nav' => $nav
            ],
            'category' => null,
            'tags' => $tags,
            'brands' => $brands,
            'attributes' => $attributes,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'latest_products' => $latest_products,
            'product_count' => $product_count,
            'product_sub_categories' => [],
        ]);
    }

    public function resolve($slugs)
    {
        $parts = explode('/', $slugs);
        $last = end($parts);

        // Ellenőrizzük, hogy létezik-e ez slug-ként a termékek között
        $product = Product::where('slug', $last)->first();

        if ($product) {
            return $this->show(implode('/', array_slice($parts, 0, -1)), $last);
        }

        // Különben: csak kategóriaútvonal
        return $this->category($slugs);
    }

    public function category($categorySlugs)
    {
        $slugs = explode('/', $categorySlugs);
        $parent = null;
        foreach ($slugs as $slug) {
            $parent = Category::where('slug', $slug)
                ->when($parent, fn($q) => $q->where('parent_id', $parent->id))
                ->firstOrFail();
        }

        $parent->load('children');
        $categoryIds = $this->collectCategoryIds($parent);

        $request = request();

        // 🔍 Query paraméterek
        $tags = $request->query('tag');
        $brands = $request->query('brand');
        $attributes = $request->query('attribute');
        $sortBy = $request->query('sortBy');
        $itemsPerPage = $request->query('itemsPerPage', 36);

        // 🔎 Alap lekérdezés
        $query = Product::with(['category', 'photos', 'tags', 'quantityDiscounts'])
            ->whereIn('cat_id', $categoryIds)
            ->where('status', 'active');

        $allProductIds = $query->pluck('id');

        // 🔍 Tag szűrés
        if ($tags) {
            $tagArray = explode('|', $tags);
            $query->whereHas('tags', function ($q) use ($tagArray) {
                $q->whereIn('tag_id', $tagArray);
            });
        }

        // 🔍 Brand szűrés
        if ($brands) {
            $brandArray = explode('|', $brands);
            $query->whereHas('brands', function ($q) use ($brandArray) {
                $q->whereIn('brand_id', $brandArray);
            });
        }

        // 🔍 Attribútum szűrés, ha van
        if ($attributes) {
            // pl.: "3:Fehér|1:3,5 kW|2:A+++/A++" (lehet URL-encoded is)
            $attributeArray = array_filter(explode('|', rawurldecode($attributes)), function ($v) {
                return trim($v) !== '';
            });

            foreach ($attributeArray as $attr) {
                // csak az első ":"-nál vágunk, mert az érték tartalmazhat kettőspontot is
                [$attrId, $value] = array_pad(explode(':', $attr, 2), 2, null);

                if (!$attrId || !$value) {
                    continue; // hibás formátum, kihagyjuk
                }

                $attrId = trim($attrId);
                $value  = trim($value);


                // minden attribútumra külön whereHas -> így biztosítjuk,
                // hogy minden feltételre legyen találat
                $query->whereHas('attributes', function ($q) use ($attrId, $value) {
                    $q->where('attribute_id', $attrId)
                        ->where('value', $value);
                });
            }
        }

        // 🔃 Rendezés
        switch ($sortBy) {
            case 'productDesc':
                $query->orderBy('title', 'desc');
                break;
            case 'priceAsc':
                $query->orderBy('gross_price', 'asc');
                break;
            case 'priceDesc':
                $query->orderBy('gross_price', 'desc');
                break;
            case 'productAsc':
            default:
                $query->orderBy('title', 'asc');
                break;
        }



        $products = $query->paginate($itemsPerPage)->withQueryString();

        $tags = Tag::whereHas('products', function ($q) use ($allProductIds) {
            $q->whereIn('products.id', $allProductIds);
        })->pluck('id', 'name');

        $brands = Brand::whereHas('products', function ($q) use ($allProductIds) {
            $q->whereIn('products.id', $allProductIds);
        })->pluck('id', 'title');


        $attributes = Attribute::select('attributes.id', 'attributes.name', 'product_attributes.value')
            ->join('product_attributes', 'attributes.id', '=', 'product_attributes.attribute_id')
            ->whereIn('product_attributes.product_id', $allProductIds)
            ->where('attributes.show_filter', true)
            ->distinct()
            ->get()
            ->groupBy('name');

        $latest_products = Product::whereIn('cat_id', $categoryIds)
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        $allProductsQuery = Product::whereIn('cat_id', $categoryIds)->where('status', 'active');
        $minPrice = $allProductsQuery->min('gross_price');
        $maxPrice = $allProductsQuery->max('gross_price');

        // 🔻 Breadcrumbs
        $nav = collect();
        $current = $parent;
        while ($current) {
            $nav->prepend([
                'title' => $current->title,
                'url' => route('products.resolve', ['slugs' => $current->getFullSlug()])
            ]);
            $current = $current->parent;
        }
        $nav->prepend([
            'title' => 'Termékek',
            'url' => route('products.index'),
        ]);
        $nav->prepend([
            'title' => 'Főoldal',
            'url' => route('index'),
        ]);

        // Ha van szűrés, akkor a product_count a szűrt termékek száma
        if ($tags || $brands || $attributes) {
            $product_count = $products->total();
        } else {
            $product_count = $allProductsQuery->count();
        }

        return view('pages.products.index', [
            'products' => $products,
            'category' => $parent,
            'tags' => $tags,
            'brands' => $brands,
            'attributes' => $attributes,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'latest_products' => $latest_products,
            'breadcrumbs' => [
                'page_title' => $parent->title,
                'nav' => $nav
            ],
            'product_count' => $product_count,
            'product_sub_categories' => $parent->children,
        ]);
    }


    public function show(string $categorySlugs, string $productSlug)
    {
        $product = Product::with(['category', 'photos', 'attributes', 'tags', 'brands', 'unit', 'quantityDiscounts', 'productGroups.quantityDiscount'])
            ->where('slug', $productSlug)
            ->firstOrFail();

        WatchedProduct::updateOrCreate(
            [
                'product_id' => $product->id,
                'ip_address' => request()->ip(),
            ],
            [
                'updated_at' => now()
            ]
        );

        $relatedProducts = Product::with(['unit', 'quantityDiscounts'])
            ->where('cat_id', $product->cat_id)
            ->where('id', '!=', $product->id)
            ->where('status', 'active')
            ->take(4)
            ->get();

        // "Ezt is megvették mások" – azon rendelések, amelyekben ez a termék szerepel,
        // azokban a leggyakrabban együtt vásárolt egyéb termékek (max 3)
        $orderIdsWithProduct = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $product->id)
            ->whereNotIn('orders.status', ['cancelled', 'canceled'])
            ->pluck('order_items.order_id')
            ->unique()
            ->values();

        $frequentlyBoughtProductIds = collect();
        if ($orderIdsWithProduct->isNotEmpty()) {
            $frequentlyBoughtProductIds = DB::table('order_items')
                ->select('product_id', DB::raw('COUNT(DISTINCT order_id) as bought_together_count'))
                ->whereIn('order_id', $orderIdsWithProduct)
                ->where('product_id', '!=', $product->id)
                ->groupBy('product_id')
                ->orderByDesc('bought_together_count')
                ->limit(3)
                ->pluck('product_id');
        }

        $frequentlyBoughtProducts = $frequentlyBoughtProductIds->isNotEmpty()
            ? Product::with(['category', 'photos', 'unit', 'quantityDiscounts'])
                ->whereIn('id', $frequentlyBoughtProductIds)
                ->where('status', 'active')
                ->get()
                ->sortBy(function ($p) use ($frequentlyBoughtProductIds) {
                    return $frequentlyBoughtProductIds->search($p->id);
                })
                ->values()
            : collect();

        return view('pages.products.show', compact('product', 'relatedProducts', 'frequentlyBoughtProducts'));
    }

    protected function collectCategoryIds(Category $category): array
    {
        $ids = [$category->id];

        foreach ($category->children as $child) {
            $ids = array_merge($ids, $this->collectCategoryIds($child));
        }

        return $ids;
    }

}
