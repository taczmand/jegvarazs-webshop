<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ProductsExport implements FromCollection, WithHeadings, WithMapping
{
    public function __construct(
        private readonly Collection $products,
        private readonly array $stocksByProduct = [],
        private readonly ?string $warehouseName = null,
    ) {
    }

    public function collection(): Collection
    {
        return $this->products;
    }

    public function headings(): array
    {
        $headings = [
            'ID',
            'Terméknév',
            'Vonalkód',
            'Kategória',
            'Bruttó ár',
            'Partner bruttó ár',
            'ÁFA',
            'Státusz',
        ];

        if ($this->warehouseName !== null) {
            $headings[] = 'Készlet (' . $this->warehouseName . ')';
        }

        $headings[] = 'Készlet (összesen)';
        $headings[] = 'Létrehozva';

        return $headings;
    }

    public function map($product): array
    {
        $statuses = [
            'active' => 'Aktív',
            'inactive' => 'Inaktív',
        ];

        $stocks = $this->stocksByProduct[$product->id] ?? ['total' => 0, 'warehouse' => null];

        $row = [
            (int) $product->id,
            (string) $product->title,
            (string) ($product->barcode ?? ''),
            (string) ($product->category?->title ?? ''),
            (float) ($product->gross_price ?? 0),
            (float) ($product->partner_gross_price ?? 0),
            $product->taxCategory?->tax_value !== null ? (float) $product->taxCategory->tax_value : '',
            $statuses[$product->status] ?? ucfirst((string) $product->status),
        ];

        if ($this->warehouseName !== null) {
            $row[] = (float) ($stocks['warehouse'] ?? 0);
        }

        $row[] = (float) ($stocks['total'] ?? 0);
        $row[] = $product->created_at ? $product->created_at->format('Y-m-d H:i:s') : '';

        return $row;
    }
}
