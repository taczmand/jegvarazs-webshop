@extends('layouts.shop')

@section('hero')
    @include('partials.hero', ['extra_class' => 'hero-normal'])
@endsection

@section('content')
    @php
        $category = $product->category ?? $product->categories->first();
        $categoryTrail = [];

        $customer = auth('customer')->user();
        $isPartner = $customer && $customer->is_partner;

        while ($category) {
            $categoryTrail[] = [
                'title' => $category->title,
                'url' => route('products.resolve', ['slugs' => $category->getFullSlug()])
            ];
            $category = $category->parent;
        }

        $breadcrumbs = [
            'page_title' => $product->title,
            'nav' => array_merge([
                ['title' => 'Főoldal', 'url' => route('index')],
                ['title' => 'Termékek', 'url' => route('products.index')],
            ], array_reverse($categoryTrail)),
        ];
    @endphp

    @include('partials.breadcrumbs', ['breadcrumbs' => $breadcrumbs])
    @inject('qdService', 'App\Services\Pricing\QuantityDiscountService')




    <!-- Product Details Section Begin -->
    <section class="product-details spad">
        <div class="container">
            <div class="row">
                <!-- Product Image -->
                <div class="col-lg-6 col-md-6">
                    <div class="product__details__pic">
                        @php
                            $mainPhoto = $product->photos->firstWhere('is_main', true);
                        @endphp
                        <div class="product__details__pic__item">
                            @if($mainPhoto)
                                <img class="product__details__pic__item--large" src="{{ asset('storage/' . $mainPhoto->path) }}" alt="{{ $mainPhoto->alt ?? $product->title }}">
                            @else
                                <img class="product__details__pic__item--large" src="{{ asset('static_media/no-image.jpg') }}" alt="{{ $product->title }}">
                            @endif
                        </div>
                        <div class="product__details__pic__slider owl-carousel">
                            @foreach($product->photos as $image)
                                <img
                                    data-imgbigurl="{{ asset('storage/' . $image->path) }}"
                                    src="{{ asset('storage/' . $image->path) }}"
                                    alt="{{ $image->alt ?? $product->title }}">
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Product Details -->
                <div class="col-lg-6 col-md-6">
                    <div class="product__details__text">
                        @if($product->tags->isNotEmpty())
                            <div class="mb-3 product-tag-pills">
                                @foreach($product->tags as $tag)
                                    <span class="product-tag-pill">{{ $tag->name }}</span>
                                @endforeach
                            </div>
                        @endif
                        <h3>{{ $product->title }}</h3>
                        @auth('customer')
                            {!! $product->display_all_prices !!}
                        @endauth

                        @php
                            $now = now();
                            $qdMaxQuantity = ($customer && (int) ($customer->quantity_discount_max_quantity ?? 0) > 0)
                                ? (int) $customer->quantity_discount_max_quantity
                                : null;
                            $activeDiscounts = ($product->quantityDiscounts ?? collect())
                                ->filter(fn ($d) => (bool) $d->is_active)
                                ->filter(fn ($d) => !$d->starts_at || $d->starts_at->lte($now))
                                ->filter(fn ($d) => !$d->ends_at || $d->ends_at->gte($now))
                                ->filter(fn ($d) => $qdMaxQuantity === null || (int) $d->min_quantity <= $qdMaxQuantity)
                                ->sortBy('min_quantity')
                                ->values();
                            $baseGross = (float) $product->display_gross_price;
                            $unitLabel = $product->unit
                                ? ($product->unit->abbreviation ?? $product->unit->name)
                                : 'db';
                        @endphp

                        @auth('customer')
                            @if($activeDiscounts->count() > 0)
                                <div class="mt-3">
                                    <div class="fw-bold mb-2">Mennyiségi kedvezmények</div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead>
                                            <tr>
                                                <th>Mennyiség</th>
                                                <th>Bruttó ár / db</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach($activeDiscounts as $rule)
                                                @php
                                                    $discounted = $qdService->discountedUnitGrossPrice($product, (int) $rule->min_quantity, $baseGross);
                                                    $discountLabel = $rule->discount_type === 'percent'
                                                        ? '-' . number_format((float) $rule->discount_value, 0, ',', ' ') . '%'
                                                        : '-' . number_format((float) $rule->discount_value, 0, ',', ' ') . ' Ft / db';
                                                @endphp
                                                <tr>
                                                    <td>{{ (int) $rule->min_quantity }}+ db</td>
                                                    <td><strong>{{ number_format($discounted, 0, ',', ' ') }} Ft</strong></td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        @endauth

                        @php
                            $activeGroupDiscounts = ($product->productGroups ?? collect())
                                ->map(fn ($g) => $g->quantityDiscount)
                                ->filter()
                                ->filter(fn ($d) => (bool) $d->is_active)
                                ->filter(fn ($d) => !$d->starts_at || $d->starts_at->lte($now))
                                ->filter(fn ($d) => !$d->ends_at || $d->ends_at->gte($now))
                                ->values();
                        @endphp

                        @auth('customer')
                            @if($activeGroupDiscounts->count() > 0)
                                <div class="mt-3">
                                    <div class="fw-bold mb-2">Mennyiségi kedvezmények</div>

                                    <div class="table-responsive mt-2">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead>
                                            <tr>
                                                <th>Mennyiség</th>
                                                <th>Kedvezményes bruttó ár / {{ $unitLabel }}</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach($activeGroupDiscounts as $gd)
                                                @php
                                                    $baseQty = (int) $gd->base_quantity;
                                                    $stepPercent = (float) $gd->percent_per_step;
                                                    $maxPercent = $gd->max_percent !== null ? (float) $gd->max_percent : null;

                                                    $rows = [];
                                                    if ($baseQty > 0 && $stepPercent > 0) {
                                                        if ($maxPercent !== null && $maxPercent > 0) {
                                                            $maxSteps = (int) ceil($maxPercent / $stepPercent);
                                                        } else {
                                                            $maxSteps = 1;
                                                        }

                                                        for ($step = 1; $step <= $maxSteps; $step++) {
                                                            $percent = (float) $step * $stepPercent;
                                                            if ($maxPercent !== null) {
                                                                $percent = min($percent, $maxPercent);
                                                            }
                                                            $discounted = (float) max(0, round($baseGross * (1 - $percent / 100), 2));
                                                            $rows[] = [
                                                                'qty' => $step * $baseQty,
                                                                'discounted' => $discounted,
                                                            ];
                                                        }
                                                    }
                                                @endphp

                                                @foreach($rows as $r)
                                                    <tr>
                                                        <td>{{ (int) $r['qty'] }}+ {{ $unitLabel }}</td>
                                                        <td><strong>{{ number_format((float) $r['discounted'], 0, ',', ' ') }} Ft</strong></td>
                                                    </tr>
                                                @endforeach
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        @endauth

                        @php
                            $description = strip_tags($product->description);
                            $isInStockFlag = (bool) ($product->in_stock ?? false);
                            $status = $isInStockFlag
                                ? ['name' => 'Raktáron', 'slug' => 'in_stock', 'color' => 'success']
                                : ['name' => 'Érdeklődjön', 'slug' => 'backorder', 'color' => 'warning'];

                            // Ha a szöveg 500 karakternél hosszabb
                            if (strlen($description) > 500) {
                                $cutPosition = strrpos(substr($description, 0, 500), ' ');
                                $shortDescription = substr($description, 0, $cutPosition) . '...';
                            } else {
                                $shortDescription = $description;
                            }
                        @endphp

                        <p class="mt-5">
                            {!! $shortDescription !!}
                            <a href="#tabs-1">Tovább olvasom</a>
                        </p>

                        @if($product->attributes->isNotEmpty())
                            <ul>
                                @foreach($product->attributes as $attribute)
                                    <li><span>{{ $attribute->name }}:</span> {{ $attribute->pivot->value }}</li>
                                @endforeach
                            </ul>
                        @endif


                        @auth('customer')
                                @if($status['slug'] === 'in_stock')
                                    @if($product->unit)
                                        <div class="mb-2 text-muted" style="font-size: 0.95rem;">
                                            Mennyiség: <strong>{{ $product->unit->abbreviation ?? $product->unit->name }}</strong>
                                        </div>
                                    @endif
                                    <div class="product__details__quantity">
                                        <div class="quantity">
                                            <div class="pro-qty" data-unit-qty="{{ $product->unit_qty }}">
                                                <input type="text" value="{{ $product->unit_qty }}" min="{{ $product->unit_qty }}"@if($qdMaxQuantity !== null) max="{{ $qdMaxQuantity }}"@endif>
                                            </div>
                                        </div>
                                        @if($qdMaxQuantity !== null)
                                            <div class="text-muted mt-1" style="font-size: 0.85rem;">
                                                Maximum rendelhető mennyiség: <strong>{{ $qdMaxQuantity }} db</strong>
                                            </div>
                                        @endif
                                    </div>

                                    <a onclick="event.preventDefault(); addToCart({{ $product->id }}, this.previousElementSibling.querySelector('input').value); return false;" href="#" class="primary-btn">Kosárba</a>
                                @endif
                            <!--<a href="#" class="heart-icon"><span class="icon_heart_alt"></span></a>-->
                        @else
                            <a href="{{ route('login') }}" class="primary-btn mt-3">Jelentkezz be a vásárláshoz</a>
                        @endauth

                        @php
                            $fullSlug = $product->category ? $product->category->getFullSlug() . '/' . $product->slug : $product->slug;
                            $email = $basicdata['support_email'];

                            $interesting_subject = rawurlencode('Érdeklődés: ' . $product->title);

                            $interesting_bodyText = "Tisztelt Ügyfélszolgálat,\n\nSzeretnék érdeklődni a következő termékről:\n" .
                                        "Név: {$product->title}\n" .
                                        "Azonosító: {$product->id}";

                            $interesting_body = rawurlencode($interesting_bodyText);

                            $interesting_mailto = "mailto:{$email}?subject={$interesting_subject}&body={$interesting_body}";

                            $offer_subject = rawurlencode('Ajánlatkérés beszereléssel: ' . $product->title);
                            $offer_bodyText = "Tisztelt Ügyfélszolgálat,\n\nSzeretnék ajánlatot kérni a következő termékről beszereléssel együtt:\n" .
                                        "Név: {$product->title}\n" .
                                        "Azonosító: {$product->id}";
                            $offer_body = rawurlencode($offer_bodyText);
                            $offer_mailto = "mailto:{$email}?subject={$offer_subject}&body={$offer_body}";
                        @endphp


                        @auth('customer')
                                @unless($isPartner)
                                    <a href="" class="btn btn-outline-primary mt-2 interesting-badge" product-id="{{ $product->id }}" interesting_type="install-interesting" product-title="{{ $product->title }}">
                                        Ajánlatot szeretnék beszereléssel együtt <i class="fa fa-envelope"></i>
                                    </a>
                                @endif

                                @if ("backorder" === $status['slug'])
                                    <ul>
                                        <li><b>Készlet</b>
                                            <a href="" class="btn btn-sm btn-outline-primary mt-2 interesting-badge" interesting_type="product-interesting" product-id="{{ $product->id }}" product-title="{{ $product->title }}">
                                                {{ $status['name'] }} <i class="fa fa-envelope"></i>
                                            </a>
                                        </li>
                                    </ul>
                                @else
                                    <ul>
                                        <li><b>Készlet</b>
                                            <span class="badge bg-{{ $status['color'] }}">
                                                {{ $status['name'] }}
                                            </span>
                                        </li>
                                    </ul>
                                @endif
                        @endauth
                    </div>
                </div>

                <!-- Tabs Section -->
                <div class="col-lg-12">
                    <div class="product__details__tab">
                        <ul class="nav nav-tabs" role="tablist">
                            <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#tabs-1" role="tab">Leírás</a></li>
                        </ul>
                        <div class="tab-content">
                            <div class="tab-pane active" id="tabs-1" role="tabpanel">
                                <div class="product__details__tab__desc">
                                    <h6>Termék leírás</h6>
                                    <p>{!! $product->description !!}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <!-- Product Details Section End -->


    <!-- Frequently Bought Together Section Begin -->
    @if($frequentlyBoughtProducts->isNotEmpty())
        <section class="related-product">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        <div class="section-title related__product__title">
                            <h2>Mások ezt is megvették hozzá</h2>
                        </div>
                    </div>
                </div>
                <div class="row">
                    @foreach($frequentlyBoughtProducts as $bought_product)
                        @php
                            $boughtSlug = ($bought_product->category ? $bought_product->category->getFullSlug() . '/' : '') . $bought_product->slug;
                            $boughtPhoto = $bought_product->photos->firstWhere('is_main', true);
                        @endphp
                        <div class="col-lg-4 col-md-4 col-sm-6">
                            <div class="product__item">
                                <div class="product__item__pic set-bg" data-setbg="{{ asset('storage/' . $boughtPhoto?->path ?? 'static_media/no-image.jpg') }}">
                                    <a href="{{ route('products.resolve', ['slugs' => $boughtSlug]) }}">
                                        <ul class="product__item__pic__hover">
                                            @auth('customer')
                                                <li><a href="#" onclick="event.preventDefault(); addToCart({{ $bought_product->id }}, {{ $bought_product->unit_qty }}); return false;"><i class="fa fa-shopping-cart"></i></a></li>
                                            @endauth
                                        </ul>
                                    </a>
                                </div>
                                <div class="product__item__text">
                                    <h6><a href="{{ route('products.resolve', ['slugs' => $boughtSlug]) }}">{{ $bought_product->title }}</a></h6>
                                    @auth('customer')
                                        {!! $bought_product->display_all_prices_on_list !!}
                                        <div class="mt-2">
                                            <a href="#" class="primary-btn" style="padding: 8px 20px; font-size: 14px;" onclick="event.preventDefault(); addToCart({{ $bought_product->id }}, {{ $bought_product->unit_qty }}); return false;">
                                                <i class="fa fa-shopping-cart"></i> Kosárba
                                            </a>
                                        </div>
                                    @else
                                        <a href="{{ route('login') }}">Jelentkezz be a vásárláshoz</a>
                                    @endauth
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
    <!-- Frequently Bought Together Section End -->

    <!-- Related Product Section Begin -->
    <section class="related-product">
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <div class="section-title related__product__title">
                        <h2>Hasonló termékek</h2>
                    </div>
                </div>
            </div>
            <div class="row">

                <!-- Loop through related products -->
                @foreach($relatedProducts as $related_product)
                    @php
                        $fullSlug = $related_product->category->getFullSlug() . '/' . $related_product->slug;
                        $mainPhoto = $related_product->photos->firstWhere('is_main', true);
                    @endphp
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <div class="product__item">
                            <div class="product__item__pic set-bg" data-setbg="{{ asset('storage/' . $mainPhoto?->path ?? 'static_media/no-image.jpg') }}">
                                <a href="{{ route('products.resolve', ['slugs' => $fullSlug]) }}">
                                    <ul class="product__item__pic__hover">
                                        <!--<li><a href="#"><i class="fa fa-heart"></i></a></li>
                                        <li><a href="#"><i class="fa fa-retweet"></i></a></li>-->
                                        @auth('customer')
                                            <li><a href="#" onclick="addToCart({{ $related_product->id }}, {{ $related_product->unit_qty }})"><i class="fa fa-shopping-cart"></i></a></li>
                                        @endauth
                                    </ul>
                                </a>
                            </div>
                            <div class="product__item__text">
                                <h6><a href="{{ route('products.resolve', ['slugs' => $fullSlug]) }}">{{ $related_product->title }}</a></h6>
                                @auth('customer')
                                    {!! $related_product->display_all_prices_on_list !!}

                                    @php
                                        $now = now();
                                        $activeDiscounts = ($related_product->quantityDiscounts ?? collect())
                                            ->filter(fn ($d) => (bool) $d->is_active)
                                            ->filter(fn ($d) => !$d->starts_at || $d->starts_at->lte($now))
                                            ->filter(fn ($d) => !$d->ends_at || $d->ends_at->gte($now))
                                            ->filter(fn ($d) => $qdMaxQuantity === null || (int) $d->min_quantity <= $qdMaxQuantity)
                                            ->values();

                                        $baseGross = (float) $related_product->display_gross_price;
                                        $minDiscountedUnitGross = null;
                                        foreach ($activeDiscounts as $rule) {
                                            $candidate = $qdService->discountedUnitGrossPrice($related_product, (int) $rule->min_quantity, $baseGross);
                                            if ($minDiscountedUnitGross === null || $candidate < $minDiscountedUnitGross) {
                                                $minDiscountedUnitGross = $candidate;
                                            }
                                        }
                                    @endphp

                                    @if($minDiscountedUnitGross !== null && $minDiscountedUnitGross < $baseGross)
                                        <div class="text-muted" style="font-size: 0.9rem;">
                                            Mennyiségi kedvezménnyel akár <strong>{{ number_format($minDiscountedUnitGross, 0, ',', ' ') }} Ft</strong>
                                        </div>
                                    @endif
                                @endauth
                            </div>
                        </div>
                    </div>
                @endforeach

            </div>
        </div>
    </section>
    <!-- Related Product Section End -->

    <!-- Modális ablak -->
    <div class="modal fade" id="modal" tabindex="-1" role="dialog" aria-labelledby="modalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <form id="modalForm">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalLabel">Ajánlatot szeretnék beépítéssel együtt</h5>
                        <button type="button" class="close cancelModalButton" data-dismiss="modal" aria-label="Bezárás">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            @php
                                $customer = auth('customer')->user();
                            @endphp
                            @if ($customer)
                                <label class="form-label">Név</label>
                                <p>{{ $customer->last_name }} {{ $customer->first_name }}</p>
                                <label class="form-label">E-mail cím</label>
                                <p>{{ $customer->email }}</p>
                                <label for="" class="form-label">Termék</label>
                                <p id="interesting_product"></p>
                            @endif

                        </div>
                        <div class="mb-3">
                            <label for="interesting_message" class="form-label">Üzenet</label>
                            <textarea class="form-control" id="interesting_message" name="interesting_message"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary" id="sendInteresting" interesting_type="">Küldés</button>
                        <button type="button" class="btn btn-secondary cancelModalButton" data-dismiss="modal">Mégse</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

@endsection

@section('scripts')
    <script>
        $(document).ready(function() {

            $('.interesting-badge').click(function(event) {
                event.preventDefault();
                let interesting_type = $(this).attr('interesting_type');
                if (interesting_type == "install-interesting") {
                    $('#modalLabel').text('Ajánlatot szeretnék beépítéssel együtt');
                }
                if (interesting_type == "product-interesting") {
                    $('#modalLabel').text('Termék érdeklődés elküldése');
                }
                $('#interesting_product').text($(this).attr('product-title'));
                $('#sendInteresting').attr('interesting_type', $(this).attr('interesting_type'));
                $('#modal').modal('show');
            });

            $('#sendInteresting').click(function(event) {

                event.preventDefault();

                const url = new URL('/email/send', window.location.origin);
                fetch(url.toString(), {
                    method: 'POST',
                    body: JSON.stringify({
                        email_type: $(this).attr('interesting_type'),
                        productID: $('.interesting-badge').attr('product-id'),
                        contact_message: $('#interesting_message').val()
                    }),

                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Hiba történt a beküldés során.');
                        }
                        return response.json(); // vagy .text() ha nem JSON-t vársz vissza
                    })
                    .then(data => {
                        if (data.result !== 'success') {
                            throw new Error(data.error_message || 'Ismeretlen hiba történt.');
                        }
                        showToast(data.message, 'success');

                        if (typeof fbq === 'function') {
                            fbq('trackCustom', 'ProductInquirySent', {
                                content_ids: [String($('.interesting-badge').attr('product-id'))],
                                content_type: 'product',
                                inquiry_type: String($('#sendInteresting').attr('interesting_type') || ''),
                            });
                        }

                        $('#interesting_message').val("");
                        $('#modal').modal('hide');
                    })
                    .catch(error => {
                        showToast(error || 'Ismeretlen hiba történt.', 'error');
                    });
            });

            $('.cancelModalButton').click(function () {
                $('#modal').modal('hide'); // Itt "#modal" a modál ablak ID-je
            });


        });
    </script>
@endsection


