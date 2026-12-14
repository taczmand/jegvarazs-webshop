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
            <a href="{{ route('partner.offers.create') }}" class="site-btn">+ Új ajánlat</a>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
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
                        <td><strong>#{{ $offer->id }}</strong></td>
                        <td>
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
                        <td>{{ $offer->recipient_email }}</td>
                        <td>{{ $offer->sent_at ? \Carbon\Carbon::parse($offer->sent_at)->format('Y.m.d H:i') : '-' }}</td>
                        <td>{{ $offer->created_at ? \Carbon\Carbon::parse($offer->created_at)->format('Y.m.d H:i') : '-' }}</td>
                        <td>
                            @if($offer->pdf_path)
                                <a class="site-btn" href="{{ route('partner.offers.download', ['id' => $offer->id]) }}">PDF letöltés</a>
                            @else
                                -
                            @endif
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
