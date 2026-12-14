<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <title>Árajánlat PDF</title>
    <style>
        @page { margin: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; margin: 0; padding: 0; background-color: white; color: #1f2937; }
        .content { display: block; padding: 16mm 14mm; box-sizing: border-box; width: 182mm; }

        .doc-title { font-size: 34px; font-weight: bold; margin: 0; color: #111827; }
        .doc-meta { text-align: right; font-size: 11px; color: #374151; }
        .doc-meta .doc-number { font-weight: bold; color: #111827; }

        .party-label { font-size: 10px; letter-spacing: 1.5px; color: #7a8699; margin: 0; }
        .party-name { font-weight: bold; margin: 2px 0 1px; color: #111827; }
        .party-line { color: #4b5563; margin: 0; }

        .subject { margin-top: 8mm; border-bottom: 1px solid #d9dde3; padding-bottom: 4mm; }
        .subject .lbl { font-weight: bold; margin-right: 8mm; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 7mm; }
        table.items th { background: #2d3e52; color: #ffffff; text-align: left; padding: 7px 10px; font-size: 11px; }
        table.items th.num, table.items td.num { text-align: right; }
        table.items td { padding: 9px 10px; border-bottom: 1px solid #e3e6ea; vertical-align: middle; }
        table.items tr.alt td { background: #f3f5f8; }
        table.items td.item-title { color: #1f2937; }

        .totals-label { color: #4b5563; padding: 2px 0; }
        .totals-amount { text-align: right; font-weight: bold; padding: 2px 0; }
        .grand { background: #2d3e52; color: #ffffff; padding: 10px 12px; margin-top: 4px; }
        .grand .grand-label { font-size: 10px; letter-spacing: 1px; }
        .grand .grand-amount { font-size: 20px; font-weight: bold; text-align: right; }

        .footer-note { font-style: italic; font-size: 12px; margin: 3px 0; }
    </style>
</head>
<body>
@php
    $customer = $customer ?? null;
    $billing = $billing ?? null;

    $isAam = ($offer->tax_mode ?? 'vatable') === 'aam';
    $vatRate = $isAam ? 0.0 : 0.27; // ÁFA: alanyi adómentes esetén 0
    $issueDate = $offer->created_at ? \Carbon\Carbon::parse($offer->created_at) : \Carbon\Carbon::now();
    $validUntil = $issueDate->copy()->addDays(14);
    $offerNumber = $offer->id
        ? 'AJ-' . $issueDate->format('Y') . '-' . str_pad((string) $offer->id, 3, '0', STR_PAD_LEFT)
        : 'AJ-' . $issueDate->format('Y') . '-előnézet';

    $partnerName = trim(($customer?->last_name ?? '') . ' ' . ($customer?->first_name ?? ''));
    $partnerName = $partnerName !== '' ? $partnerName : 'Partner';
    $partnerAddr = $billing
        ? trim(($billing->zip_code ?? '') . ' ' . ($billing->city ?? '') . ', ' . ($billing->address_line ?? ''))
        : '';

    $totalGross = 0;
@endphp

<div class="content">

    {{-- Fejléc --}}
    <table style="width: 100%; border-collapse: collapse; margin-top: 0;">
        <tr>
            <td style="padding: 0; border: none; vertical-align: top;">
                <div class="doc-title">Árajánlat</div>
            </td>
            <td style="padding: 0; border: none; vertical-align: top; text-align: right; width: 60mm;">
                <div class="doc-meta">
                    <div class="doc-number">{{ $offerNumber }}</div>
                    <div>Kelt: {{ $issueDate->format('Y. m. d.') }}</div>
                    <div>Érvényes: {{ $validUntil->format('Y. m. d.') }}</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Felek --}}
    <table style="width: 100%; border-collapse: collapse; margin-top: 8mm;">
        <tr>
            <td style="padding: 0; border: none; vertical-align: top; width: 50%;">
                <div class="party-label">AJÁNLATADÓ</div>
                <div class="party-name">{{ $billing?->name ?: $partnerName }}</div>
                @if($partnerAddr !== '')
                    <div class="party-line">{{ $partnerAddr }}</div>
                @endif
                @if(!empty($billing?->tax_number))
                    <div class="party-line">Adószám: {{ $billing->tax_number }}</div>
                @endif
                <div class="party-line">{{ $customer?->phone ?? '' }}{{ ($customer?->phone && $customer?->email) ? ' • ' : '' }}{{ $customer?->email ?? '' }}</div>
            </td>
            <td style="padding: 0; border: none; vertical-align: top;">
                <div class="party-label">MEGRENDELŐ</div>
                <div class="party-name">{{ $offer->recipient_name ?: ($offer->recipient_email ?: '—') }}</div>
                @if($offer->recipient_address)
                    <div class="party-line">{{ $offer->recipient_address }}</div>
                @endif
                @if($offer->recipient_tax_number)
                    <div class="party-line">Adószám: {{ $offer->recipient_tax_number }}</div>
                @endif
                @if($offer->recipient_phone || $offer->recipient_email)
                    <div class="party-line">{{ $offer->recipient_phone ?? '' }}{{ ($offer->recipient_phone && $offer->recipient_email) ? ' • ' : '' }}{{ $offer->recipient_email ?? '' }}</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- Tárgy --}}
    <div class="subject">
        <span class="lbl">Ajánlat tárgya:</span>
        <span>{{ $offer->title }}</span>
    </div>

    {{-- Tételek --}}
    <table class="items">
        <tr>
            <th style="width: 20mm;">Kép</th>
            <th>Megnevezés</th>
            <th class="num" style="width: 20mm;">Menny.</th>
            <th class="num" style="width: 30mm;">Nettó egységár</th>
            <th class="num" style="width: 30mm;">Bruttó összeg</th>
        </tr>
        @foreach ($items as $idx => $item)
            @php
                $qty = (int) ($item['quantity'] ?? 1);
                $lineGross = (float) $item['gross_price'] * $qty;
                $lineNetUnit = (float) $item['gross_price'] / (1 + $vatRate);
                $totalGross += $lineGross;
            @endphp
            <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }}">
                <td style="text-align: center;">
                    @if(!empty($item['image']))
                        <img src="{{ $item['image'] }}" alt="" style="max-width: 16mm; max-height: 16mm;">
                    @endif
                </td>
                <td class="item-title">{{ $item['title'] }}</td>
                <td class="num">{{ $qty }} db</td>
                <td class="num">{{ number_format($lineNetUnit, 0, ',', ' ') }} Ft</td>
                <td class="num">{{ number_format($lineGross, 0, ',', ' ') }} Ft</td>
            </tr>
        @endforeach
    </table>

    {{-- Összesítő --}}
    @php
        $totalNet = $totalGross / (1 + $vatRate);
        $totalVat = $totalGross - $totalNet;
    @endphp
    <table style="width: 100%; border-collapse: collapse; margin-top: 6mm;">
        <tr>
            <td style="padding: 0; border: none; width: 45%;"></td>
            <td style="padding: 0; border: none;">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td class="totals-label" style="border: none;">Nettó összesen</td>
                        <td class="totals-amount" style="border: none;">{{ number_format($totalNet, 0, ',', ' ') }} Ft</td>
                    </tr>
                    <tr>
                        <td class="totals-label" style="border: none;">
                            @if($isAam)
                                ÁFA (alanyi adómentes)
                            @else
                                ÁFA ({{ (int) ($vatRate * 100) }}%)
                            @endif
                        </td>
                        <td class="totals-amount" style="border: none;">{{ number_format($totalVat, 0, ',', ' ') }} Ft</td>
                    </tr>
                </table>
                @if($isAam)
                    <div style="font-size: 10px; color: #6b7280; margin-top: 2px;">Alanyi adómentes (AAM) – ÁFA mentes</div>
                @endif
                <div class="grand">
                    <table style="width: 100%; border-collapse: collapse;">
                        <tr>
                            <td class="grand-label" style="border: none; vertical-align: middle;">BRUTTÓ VÉGÖSSZEG</td>
                            <td class="grand-amount" style="border: none; vertical-align: middle;">{{ number_format($totalGross, 0, ',', ' ') }} Ft</td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    {{-- Megjegyzés --}}
    @if(!empty($offer->note))
        <div style="margin-top: 8mm;">
            <div style="font-weight: bold;">Megjegyzés</div>
            <div style="white-space: pre-wrap; color: #4b5563;">{{ $offer->note }}</div>
        </div>
    @endif

    <div style="margin-top: 10mm;">
        <p class="footer-note">Az árváltozás jogát fenntartjuk. Árajánlatunk a kiadástól számítva 14 napig érvényes!</p>
        @if($isAam)
            <p class="footer-note">Az árajánlat alanyi adómentes (AAM) adózás szerint készült, ÁFÁT nem tartalmaz.</p>
        @endif
    </div>

</div>
</body>
</html>
