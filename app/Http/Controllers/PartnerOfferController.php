<?php

namespace App\Http\Controllers;

use App\Models\PartnerOffer;
use App\Models\PartnerOfferItem;
use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PartnerOfferController extends Controller
{
    public function index()
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $offers = PartnerOffer::query()
            ->where('customer_id', $customer->id)
            ->with(['items.product.photos'])
            ->orderByDesc('id')
            ->get();

        return view('pages.partner_offers.index', compact('offers'));
    }

    public function create()
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $billingAddresses = $customer->billingAddresses()->orderByDesc('id')->get();

        return view('pages.partner_offers.create', compact('billingAddresses'));
    }

    /**
     * A kiválasztott vagy újonnan megadott számlázási cím feloldása.
     * Ha $persist igaz, az új címet el is mentjük a partner profiljához.
     *
     * @return \App\Models\CustomerBillingAddress|null
     */
    protected function resolveBillingAddress($customer, Request $request, bool $persist)
    {
        $isNew = $request->input('billing_address_id') === 'new'
            || $request->filled('billing_new_name');

        if ($isNew) {
            $name = trim((string) $request->input('billing_new_name', ''));

            if ($name !== '') {
                $data = [
                    'customer_id' => $customer->id,
                    'name' => $name,
                    'tax_number' => $request->input('billing_new_tax_number') ?: null,
                    'country' => $request->input('billing_new_country') ?: null,
                    'zip_code' => $request->input('billing_new_zip') ?: null,
                    'city' => $request->input('billing_new_city') ?: null,
                    'address_line' => $request->input('billing_new_address') ?: null,
                ];

                if ($persist) {
                    return \App\Models\CustomerBillingAddress::create($data);
                }

                return new \App\Models\CustomerBillingAddress($data);
            }
        }

        $id = (int) $request->input('billing_address_id');
        if ($id > 0) {
            $billing = $customer->billingAddresses()->find($id);
            if ($billing) {
                return $billing;
            }
        }

        return $customer->billingAddresses()->latest('id')->first();
    }

    public function products(Request $request)
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $q = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->select(['id', 'title', 'gross_price'])
            ->where('status', 'active')
            ->with('photos')
            ->when($q !== '', function ($query) use ($q) {
                $query->where('title', 'like', "%{$q}%");
            })
            ->orderBy('title')
            ->limit(30)
            ->get()
            ->map(function ($p) {
                $photo = $p->photos->firstWhere('is_main', true) ?? $p->photos->first();

                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'gross_price' => (float) $p->gross_price,
                    'image_url' => $photo && $photo->path ? asset('storage/' . ltrim($photo->path, '/')) : null,
                ];
            })
            ->values();

        return response()->json(['products' => $products]);
    }

    public function previewPdf(Request $request)
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'recipient_name' => 'nullable|string|max:255',
            'recipient_address' => 'nullable|string|max:500',
            'recipient_tax_number' => 'nullable|string|max:255',
            'recipient_phone' => 'nullable|string|max:50',
            'recipient_email' => 'nullable|email|max:255',
            'note' => 'nullable|string|max:20000',
            'tax_mode' => 'nullable|string|in:vatable,aam',
            'items_json' => 'required|string|max:200000',
            'billing_address_id' => 'nullable',
            'billing_new_name' => 'nullable|string|max:255',
            'billing_new_tax_number' => 'nullable|string|max:50',
            'billing_new_country' => 'nullable|string|max:100',
            'billing_new_zip' => 'nullable|string|max:20',
            'billing_new_city' => 'nullable|string|max:100',
            'billing_new_address' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Hibás adatok.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $items = json_decode((string) $request->input('items_json'), true);
            if (!is_array($items) || count($items) === 0) {
                return response()->json([
                    'message' => 'Legalább 1 tétel kötelező.',
                ], 422);
            }

            $offer = new PartnerOffer([
                'customer_id' => $customer->id,
                'title' => (string) $request->input('title'),
                'recipient_email' => $request->input('recipient_email') ?: null,
                'recipient_name' => $request->input('recipient_name') ?: null,
                'recipient_address' => $request->input('recipient_address') ?: null,
                'recipient_tax_number' => $request->input('recipient_tax_number') ?: null,
                'recipient_phone' => $request->input('recipient_phone') ?: null,
                'note' => $request->input('note') ?: null,
                'tax_mode' => in_array($request->input('tax_mode'), ['vatable', 'aam'], true)
                    ? $request->input('tax_mode')
                    : 'vatable',
                'sent_at' => null,
                'pdf_path' => null,
            ]);

            $productIds = collect($items)
                ->filter(fn ($i) => ($i['type'] ?? null) === 'product')
                ->pluck('product_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $titlesById = $productIds->count()
                ? Product::query()->whereIn('id', $productIds)->pluck('title', 'id')->toArray()
                : [];

            $imagesById = $this->productImagesById($productIds);

            $pdfItems = [];
            foreach ($items as $i) {
                $type = (string) ($i['type'] ?? 'custom');
                $qty = (int) ($i['quantity'] ?? 1);
                $qty = $qty > 0 ? $qty : 1;
                $grossPrice = (float) ($i['gross_price'] ?? 0);

                if ($type === 'product') {
                    $productId = (int) ($i['product_id'] ?? 0);
                    if (!$productId) {
                        continue;
                    }

                    $title = (string) ($titlesById[$productId] ?? 'N/A');
                    $pdfItems[] = [
                        'title' => $title,
                        'quantity' => $qty,
                        'gross_price' => $grossPrice,
                        'image' => $imagesById[$productId] ?? null,
                    ];
                    continue;
                }

                $title = trim((string) ($i['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                $pdfItems[] = [
                    'title' => $title,
                    'quantity' => $qty,
                    'gross_price' => $grossPrice,
                ];
            }

            if (count($pdfItems) === 0) {
                return response()->json([
                    'message' => 'Legalább 1 érvényes tétel kötelező.',
                ], 422);
            }

            $pdf = Pdf::loadView('pdf.partner_offer', [
                'offer' => $offer,
                'items' => $pdfItems,
                'customer' => $customer,
                'billing' => $this->resolveBillingAddress($customer, $request, false),
            ]);

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="partner_ajanlat_elonezet.pdf"',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Partner offer PDF preview failed', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'Hiba történt a PDF előnézet generálása során.',
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_name' => 'nullable|string|max:255',
            'recipient_address' => 'nullable|string|max:500',
            'recipient_tax_number' => 'nullable|string|max:255',
            'recipient_phone' => 'nullable|string|max:50',
            'note' => 'nullable|string|max:20000',
            'tax_mode' => 'nullable|string|in:vatable,aam',
            'items_json' => 'required|string|max:200000',
            'billing_address_id' => 'nullable',
            'billing_new_name' => 'nullable|string|max:255',
            'billing_new_tax_number' => 'nullable|string|max:50',
            'billing_new_country' => 'nullable|string|max:100',
            'billing_new_zip' => 'nullable|string|max:20',
            'billing_new_city' => 'nullable|string|max:100',
            'billing_new_address' => 'nullable|string|max:255',
        ]);

        $items = json_decode($validated['items_json'], true);
        if (!is_array($items) || count($items) === 0) {
            return back()->withErrors(['items_json' => 'Legalább 1 tétel kötelező.'])->withInput();
        }

        DB::beginTransaction();

        try {
            $offer = PartnerOffer::create([
                'customer_id' => $customer->id,
                'title' => $validated['title'],
                'recipient_email' => $validated['recipient_email'] ?? '',
                'recipient_name' => $validated['recipient_name'] ?? null,
                'recipient_address' => $validated['recipient_address'] ?? null,
                'recipient_tax_number' => $validated['recipient_tax_number'] ?? null,
                'recipient_phone' => $validated['recipient_phone'] ?? null,
                'note' => $validated['note'] ?? null,
                'tax_mode' => $validated['tax_mode'] ?? 'vatable',
                'sent_at' => null,
                'pdf_path' => null,
            ]);

            $productIds = collect($items)
                ->filter(fn ($i) => ($i['type'] ?? null) === 'product')
                ->pluck('product_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $titlesById = $productIds->count()
                ? Product::query()->whereIn('id', $productIds)->pluck('title', 'id')->toArray()
                : [];

            $imagesById = $this->productImagesById($productIds);

            $pdfItems = [];

            foreach ($items as $i) {
                $type = (string) ($i['type'] ?? 'custom');
                $qty = (int) ($i['quantity'] ?? 1);
                $qty = $qty > 0 ? $qty : 1;
                $grossPrice = (float) ($i['gross_price'] ?? 0);

                if ($type === 'product') {
                    $productId = (int) ($i['product_id'] ?? 0);
                    if (!$productId) {
                        continue;
                    }

                    $title = (string) ($titlesById[$productId] ?? 'N/A');

                    PartnerOfferItem::create([
                        'partner_offer_id' => $offer->id,
                        'type' => 'product',
                        'product_id' => $productId,
                        'title' => $title,
                        'quantity' => $qty,
                        'gross_price' => $grossPrice,
                    ]);

                    $pdfItems[] = [
                        'title' => $title,
                        'quantity' => $qty,
                        'gross_price' => $grossPrice,
                        'image' => $imagesById[$productId] ?? null,
                    ];

                    continue;
                }

                $title = trim((string) ($i['title'] ?? ''));
                if ($title === '') {
                    continue;
                }

                PartnerOfferItem::create([
                    'partner_offer_id' => $offer->id,
                    'type' => 'custom',
                    'product_id' => null,
                    'title' => $title,
                    'quantity' => $qty,
                    'gross_price' => $grossPrice,
                ]);

                $pdfItems[] = [
                    'title' => $title,
                    'quantity' => $qty,
                    'gross_price' => $grossPrice,
                ];
            }

            if (count($pdfItems) === 0) {
                DB::rollBack();
                return back()->withErrors(['items_json' => 'Legalább 1 érvényes tétel kötelező.'])->withInput();
            }

            $pdf = Pdf::loadView('pdf.partner_offer', [
                'offer' => $offer,
                'items' => $pdfItems,
                'customer' => $customer,
                'billing' => $this->resolveBillingAddress($customer, $request, true),
            ]);

            $fileName = 'partner_offer_' . $offer->id . '.pdf';
            $path = 'partner_offers/' . $fileName;
            Storage::put($path, $pdf->output());

            $offer->update(['pdf_path' => $path]);

            DB::commit();

            return redirect()->route('partner.offers.index')
                ->with('success', 'Ajánlat elmentve.')
                ->with('download_offer_id', $offer->id);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Partner offer store failed', ['error' => $e->getMessage()]);
            return back()->withErrors(['message' => 'Hiba történt az ajánlat elkészítésekor.'])->withInput();
        }
    }

    /**
     * Termékenként a fő fotó base64 data URI-ként (dompdf-hez).
     *
     * @param  \Illuminate\Support\Collection  $productIds
     */
    protected function productImagesById($productIds): array
    {
        if (!$productIds->count()) {
            return [];
        }

        $result = [];

        Product::query()
            ->whereIn('id', $productIds)
            ->with('photos')
            ->get()
            ->each(function ($product) use (&$result) {
                $photo = $product->photos->firstWhere('is_main', true) ?? $product->photos->first();
                if (!$photo || empty($photo->path)) {
                    return;
                }

                $diskPath = ltrim((string) $photo->path, '/');
                $fullPath = storage_path('app/public/' . $diskPath);

                if (!is_file($fullPath)) {
                    return;
                }

                $mime = mime_content_type($fullPath) ?: 'image/jpeg';
                if (!str_starts_with((string) $mime, 'image/')) {
                    return;
                }

                $result[$product->id] = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($fullPath));
            });

        return $result;
    }

    public function destroy($id)
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $offer = PartnerOffer::query()
            ->where('customer_id', $customer->id)
            ->findOrFail($id);

        try {
            if ($offer->pdf_path && Storage::exists($offer->pdf_path)) {
                Storage::delete($offer->pdf_path);
            }

            $offer->items()->delete();
            $offer->delete();

            return redirect()->route('partner.offers.index')
                ->with('success', 'Ajánlat törölve.');
        } catch (\Throwable $e) {
            \Log::error('Partner offer delete failed', ['error' => $e->getMessage(), 'offer_id' => $id]);
            return redirect()->route('partner.offers.index')
                ->withErrors(['message' => 'Hiba történt az ajánlat törlésekor.']);
        }
    }

    public function download($id)
    {
        $customer = auth('customer')->user();
        abort_unless($customer && $customer->is_partner, 403);

        $offer = PartnerOffer::query()
            ->where('customer_id', $customer->id)
            ->findOrFail($id);

        abort_unless($offer->pdf_path && Storage::exists($offer->pdf_path), 404);

        return Storage::download($offer->pdf_path, 'partner_ajanlat_' . $offer->id . '.pdf');
    }
}
