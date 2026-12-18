@extends('layouts.shop')

@section('hero')
    @include('partials.hero', ['extra_class' => 'hero-normal'])
@endsection

@section('content')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        'page_title' => 'Ajánlatok',
        'nav' => [
            ['title' => 'Főoldal', 'url' => route('index')],
            ['title' => 'Ajánlatok', 'url' => route('partner.offers.index')]
        ],
    ]])

    <div class="container mt-3">
        @if($errors->any())
            <div class="shop-validation-error">{{ $errors->first() }}</div>
        @endif

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Saját ajánlatok</h4>
            <a href="{{ route('partner.offers.create') }}" class="site-btn site-btn-invoice">+ Új ajánlat</a>
        </div>

        <style>
            @media (max-width: 768px) {
                .offers-table thead {
                    display: none;
                }
                .offers-table,
                .offers-table tbody,
                .offers-table tr,
                .offers-table td {
                    display: block;
                    width: 100%;
                }
                .offers-table tr {
                    margin-bottom: 1rem;
                    border: 1px solid #dee2e6;
                    border-radius: 6px;
                    overflow: hidden;
                }
                .offers-table td {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    gap: 1rem;
                    border: none;
                    border-bottom: 1px solid #f0f0f0;
                    text-align: right;
                }
                .offers-table td:last-child {
                    border-bottom: none;
                }
                .offers-table td::before {
                    content: attr(data-label);
                    font-weight: 700;
                    text-align: left;
                    flex-shrink: 0;
                }
                .offers-table td .d-flex {
                    justify-content: flex-end;
                }
            }
        </style>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle offers-table">
                <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Cím</th>
                    <th>Címzett e-mail</th>
                    <th>Küldve</th>
                    <th>Létrehozva</th>
                    <th>Letöltés</th>
                </tr>
                </thead>
                <tbody>
                @forelse($offers as $offer)
                    <tr>
                        <td data-label="ID"><strong>#{{ $offer->id }}</strong></td>
                        <td data-label="Cím">
                            {{ $offer->title }}
                            @php
                                $thumbnails = collect($offer->items ?? [])
                                    ->map(function ($item) {
                                        $product = $item->product;
                                        if (!$product) {
                                            return null;
                                        }
                                        $photo = $product->photos->firstWhere('is_main', true) ?? $product->photos->first();
                                        return $photo && $photo->path ? asset('storage/' . ltrim($photo->path, '/')) : null;
                                    })
                                    ->filter()
                                    ->unique()
                                    ->take(8)
                                    ->values();
                            @endphp
                            @if($thumbnails->isNotEmpty())
                                <div class="d-flex flex-wrap align-items-center mt-1" style="gap: 4px;">
                                    @foreach($thumbnails as $thumb)
                                        <img src="{{ $thumb }}" alt="" style="width: 36px; height: 36px; object-fit: contain; border: 1px solid #e5e7eb; border-radius: 4px; background: #fff; padding: 2px;">
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td data-label="Címzett e-mail">{{ $offer->recipient_email }}</td>
                        <td data-label="Küldve">{{ $offer->sent_at ? \Carbon\Carbon::parse($offer->sent_at)->format('Y.m.d H:i') : '-' }}</td>
                        <td data-label="Létrehozva">{{ $offer->created_at ? \Carbon\Carbon::parse($offer->created_at)->format('Y.m.d H:i') : '-' }}</td>
                        <td data-label="Letöltés">
                            <div class="d-flex align-items-center" style="gap: .5rem;">
                                @if($offer->pdf_path)
                                    <a class="site-btn" href="{{ route('partner.offers.download', ['id' => $offer->id]) }}">PDF letöltés</a>
                                @else
                                    -
                                @endif
                                <form method="POST" action="{{ route('partner.offers.destroy', ['id' => $offer->id]) }}" onsubmit="return confirm('Biztosan törlöd ezt az ajánlatot?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="site-btn-delete">Törlés</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted">Nincs még ajánlat.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if(session('download_offer_id'))
        <iframe src="{{ route('partner.offers.download', ['id' => session('download_offer_id')]) }}" style="display:none;" title="PDF letöltés"></iframe>
    @endif
@endsection
