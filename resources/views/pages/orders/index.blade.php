@extends('layouts.shop')

@section('hero')
    @include('partials.hero', ['extra_class' => 'hero-normal'])
@endsection


@section('content')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        'page_title' => 'Rendelések',
        'nav' => [
            ['title' => 'Főoldal', 'url' => route('index')],
            ['title' => 'Rendelések', 'url' => route('customer.orders')]
        ],
    ]
    ])

    <div class="container mt-3">

        @if($errors->any())
            <div class="shop-validation-error">
                {{ $errors->first() }}
            </div>
        @endif

        @if (session('success'))
            <div class="alert alert-success">
                {{ session('success') }}
            </div>
        @endif

        <div class="responsive-table">
            <div class="table-row table-header">
                <div class="table-cell">Rendelés azonosító</div>
                <div class="table-cell">Dátum</div>
                <div class="table-cell">Fizetendő összeg</div>
                <div class="table-cell">Rendelés állapota</div>
                <div class="table-cell">Fizetés állapota</div>
                <div class="table-cell">Megtekintés</div>
                <div class="table-cell">Számla</div>
            </div>
            @forelse($orders as $order)
                @php
                    $order_total = $order->items->sum(function($item) {
                        return $item->gross_price * $item->quantity;
                    });
                @endphp
                <div class="table-row">
                    <div class="table-cell" data-label="Rendelés azonosító"><strong>{{ $order->id }}</strong></div>
                    <div class="table-cell" data-label="Dátum">{{ \Carbon\Carbon::parse($order->created_at)->format('Y.m.d H:i:s') }}</div>
                    <div class="table-cell" data-label="Fizetendő összeg">{{ $order_total }}</div>
                    <div class="table-cell" data-label="Rendelés állapota">{{ $order->status_label }}</div>
                    <div class="table-cell" data-label="Fizetés állapota">{{ $order->payment_status_label }}</div>
                    <div class="table-cell no-label" style="text-align:center;">
                        <a href="{{ route('customer.order.show', ['id' => $order->id]) }}" class="site-btn">
                            <i class="fas fa-eye me-1"></i> Megtekintés
                        </a>
                    </div>
                    <div class="table-cell no-label" style="text-align:center;">
                        @if($order->salesInvoices->filter(fn($i) => !empty($i->pdf_path) && $i->document_type !== 'storno')->isNotEmpty())
                            <a href="{{ route('customer.order.invoice_pdf', ['id' => $order->id]) }}" class="site-btn site-btn-invoice">
                                <i class="fas fa-file-invoice me-1"></i><span class="invoice-btn-label-desktop">Letöltés</span><span class="invoice-btn-label-mobile">Számla letöltése</span>
                            </a>
                        @else
                            -
                        @endif
                    </div>
                </div>
            @empty
                <div class="table-row">
                    <div class="table-cell" style="text-align:center;">Nem található rendelés.</div>
                </div>
            @endforelse
        </div>
    </div>

@endsection
