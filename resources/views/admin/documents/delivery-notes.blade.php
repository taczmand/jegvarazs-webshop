@extends('layouts.admin')

@section('content')

    <style>
        .item-thumb {
            width: 44px;
            height: 44px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #dee2e6;
            background: #fff;
            flex: 0 0 auto;
            transition: transform .15s ease;
            cursor: zoom-in;
        }
        .item-thumb:hover {
            transform: scale(4);
            transform-origin: left center;
            position: relative;
            z-index: 10;
        }
        .item-thumb-placeholder {
            width: 44px;
            height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            border: 1px dashed #ced4da;
            color: #adb5bd;
            font-size: 1rem;
            flex: 0 0 auto;
        }
        .admin-fieldset__legend {
            background: #e9ecef;
            padding: .25rem .75rem;
            border-radius: .375rem;
        }
        .item-drag-handle {
            cursor: grab;
            color: #adb5bd;
            padding: 4px 2px;
            user-select: none;
            touch-action: none;
        }
        .item-drag-handle:hover {
            color: #495057;
        }
        .item-drag-handle:active {
            cursor: grabbing;
        }
        #delivery_note_items_table tbody tr.drag-over td {
            background: #e7f1ff;
        }
        #delivery_note_items_table tbody tr.dragging {
            opacity: 0.85;
        }
        #delivery_note_items_table tbody tr.dragging td {
            border-top: 2px solid #0d6efd !important;
            border-bottom: 2px solid #0d6efd !important;
            background: #e7f1ff;
        }
        #delivery_note_items_table tbody tr.dragging td:first-child {
            border-left: 2px solid #0d6efd !important;
        }
        #delivery_note_items_table tbody tr.dragging td:last-child {
            border-right: 2px solid #0d6efd !important;
        }
    </style>

    <div class="container-fluid px-0">

        <div class="d-flex justify-content-between align-items-center mb-3 pb-2">
            <h2 class="color-dark-blue mb-0">Ügyvitel / Bizonylatok / Szállítólevelek</h2>
            @if(auth('admin')->user()->can('create-delivery-note'))
                <button class="btn btn-success" id="addButton"><i class="fas fa-plus me-1"></i> Új szállítólevél</button>
            @endif
        </div>

        <div class="rounded-xl bg-white shadow-lg p-4">

            @if(auth('admin')->user()->can('view-delivery-notes'))

                <div class="filters d-flex flex-wrap gap-2 mb-3 align-items-center">
                    <div class="filter-group">
                        <i class="fa-solid fa-filter text-gray-500"></i>
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <input type="text" placeholder="ID" class="filter-input form-control" data-column="0">
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <input type="text" placeholder="Bizonylatszám" class="filter-input form-control" data-column="1">
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <input type="text" placeholder="Partner" class="filter-input form-control" data-column="2">
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <select class="form-select filter-input" data-column="8">
                            <option value="">Állapot (összes)</option>
                            <option value="draft">draft</option>
                            <option value="issued">issued</option>
                            <option value="delivered">delivered</option>
                            <option value="cancelled">cancelled</option>
                        </select>
                    </div>
                </div>

                <table class="table table-bordered display responsive nowrap" id="adminTable" style="width:100%">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th data-priority="1">Bizonylatszám</th>
                        <th>Partner</th>
                        <th>Kelt</th>
                        <th>Átadás</th>
                        <th>Nettó</th>
                        <th>ÁFA</th>
                        <th>Bruttó</th>
                        <th>Állapot</th>
                        <th data-priority="2">Műveletek</th>
                    </tr>
                    </thead>
                </table>
            @else
                <div class="alert alert-warning">
                    <i class="fa-solid fa-exclamation-triangle me-2"></i>
                    Nincs jogosultságod a szállítólevelek megtekintéséhez.
                </div>
            @endif
        </div>
    </div>


    <x-admin.document-modal id="deliveryNoteModal" title="Szállítólevél" form-id="deliveryNoteForm" save-button-id="" pane-left="40%" pane-mid="60%">
        <x-slot:left>
            <input type="hidden" id="delivery_note_id" name="id">

            <fieldset class="admin-fieldset mb-3">
                <legend class="admin-fieldset__legend">Kiállító adatai</legend>

                <div class="mb-2">
                    <label for="company_id" class="form-label">Cég*</label>
                    <select class="form-select" id="company_id" name="company_id" required>
                        @foreach(($companies ?? []) as $c)
                            <option value="{{ $c->id }}" @selected(isset($defaultCompanyId) && (int) $c->id === (int) $defaultCompanyId)>
                                {{ $c->name }}@if($c->is_default) (alapértelmezett)@endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-2">
                    <label for="warehouse_id" class="form-label">Raktár*</label>
                    <select class="form-select" id="warehouse_id" name="warehouse_id" required>
                        @foreach(($warehouses ?? []) as $w)
                            <option value="{{ $w->id }}">{{ $w->name }}</option>
                        @endforeach
                    </select>
                </div>
            </fieldset>

            <fieldset class="admin-fieldset mb-3">
                <legend class="admin-fieldset__legend">Partner</legend>

                <div class="row g-2">
                    <div class="col-12">
                        <button type="button" class="btn btn-outline-primary btn-sm w-100" id="selectPartnerBtn">
                            <i class="fas fa-user-tag me-1"></i> Partner kiválasztása
                        </button>
                    </div>
                    <div class="col-12">
                        <label for="partner_name" class="form-label">Név*</label>
                        <input type="text" class="form-control" id="partner_name" name="partner_name" required autocomplete="off">
                    </div>
                    <div class="col-12">
                        <label for="partner_tax_number" class="form-label">Adószám</label>
                        <input type="text" class="form-control" id="partner_tax_number" name="partner_tax_number">
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12">
                        <label for="partner_country" class="form-label">Ország</label>
                        <select class="form-select" id="partner_country" name="partner_country">
                            @foreach(config('countries') as $code => $name)
                                <option value="{{ $code }}" {{ $code === 'HU' ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12 col-md-3">
                        <label for="partner_zip_code" class="form-label">Irányítószám</label>
                        <input type="text" class="form-control" id="partner_zip_code" name="partner_zip_code">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="partner_city" class="form-label">Város</label>
                        <input type="text" class="form-control" id="partner_city" name="partner_city">
                    </div>
                    <div class="col-12 col-md-5">
                        <label for="partner_address_line" class="form-label">Cím</label>
                        <input type="text" class="form-control" id="partner_address_line" name="partner_address_line">
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12 col-md-6">
                        <label for="partner_email" class="form-label">E-mail</label>
                        <input type="email" class="form-control" id="partner_email" name="partner_email">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="partner_phone" class="form-label">Telefon</label>
                        <input type="text" class="form-control" id="partner_phone" name="partner_phone">
                    </div>
                </div>
            </fieldset>

            <fieldset class="admin-fieldset mb-3">
                <legend class="admin-fieldset__legend">Szállítási cím (opcionális)</legend>

                <div class="row g-2">
                    <div class="col-12">
                        <label for="shipping_country" class="form-label">Ország</label>
                        <select class="form-select" id="shipping_country" name="shipping_country">
                            @foreach(config('countries') as $code => $name)
                                <option value="{{ $code }}" {{ $code === 'HU' ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12 col-md-3">
                        <label for="shipping_zip_code" class="form-label">Irányítószám</label>
                        <input type="text" class="form-control" id="shipping_zip_code" name="shipping_zip_code">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="shipping_city" class="form-label">Város</label>
                        <input type="text" class="form-control" id="shipping_city" name="shipping_city">
                    </div>
                    <div class="col-12 col-md-5">
                        <label for="shipping_address_line" class="form-label">Cím</label>
                        <input type="text" class="form-control" id="shipping_address_line" name="shipping_address_line">
                    </div>
                </div>
            </fieldset>

            <fieldset class="admin-fieldset mb-0">
                <legend class="admin-fieldset__legend">Dátumok</legend>

                <div class="row g-2">
                    <div class="col-12 col-md-6">
                        <label for="issued_at" class="form-label">Kelt</label>
                        <input type="date" class="form-control" id="issued_at" name="issued_at" max="2099-12-31">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="delivered_at" class="form-label">Átadás / kiszállítás</label>
                        <input type="date" class="form-control" id="delivered_at" name="delivered_at" max="2099-12-31">
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12">
                        <label for="note_for_document" class="form-label">Megjegyzés a bizonylatra</label>
                        <textarea class="form-control" id="note_for_document" name="note_for_document" rows="3"></textarea>
                    </div>
                </div>

                <div class="row g-2 mt-1">
                    <div class="col-12">
                        <label for="note" class="form-label">Megjegyzés</label>
                        <textarea class="form-control" id="note" name="note" rows="3"></textarea>
                    </div>
                </div>

            </fieldset>
        </x-slot:left>

        <x-slot:middle>
            <fieldset class="admin-fieldset mb-3">
                <legend class="admin-fieldset__legend">Tételek</legend>

                <div class="mb-2">
                    <label for="product_search" class="form-label">Termék keresés</label>
                    <input type="text" class="form-control form-control-sm" id="product_search" placeholder="Kezdj el gépelni..." style="font-size: 0.85rem;">
                </div>

                <div class="list-group mb-3" id="product_search_results" style="max-height: 240px; overflow:auto; font-size: 0.85rem;"></div>

                <div class="table-responsive" style="overflow-x:auto;">
                    <table class="table table-sm align-middle" id="delivery_note_items_table" style="font-size: 0.85rem; min-width: 1000px;">
                        <thead>
                        <tr>
                            <th>Megnevezés</th>
                            <th class="text-end">Mennyiség</th>
                            <th class="text-center">Mee.</th>
                            <th class="text-end">Nettó ár</th>
                            <th class="text-center">ÁFA %</th>
                            <th class="text-end">Bruttó ár</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <input type="hidden" name="items_json" id="items_json" value="[]">
            </fieldset>
        </x-slot:middle>

        <x-slot:footer>
            <button type="button" class="btn btn-outline-primary" id="previewDeliveryNote">Előnézet</button>
        </x-slot:footer>
    </x-admin.document-modal>

    <div class="modal fade" id="deliveryNotePreviewModal" tabindex="-1" aria-labelledby="deliveryNotePreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deliveryNotePreviewModalLabel">Szállítólevél előnézet</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button>
                </div>
                <div class="modal-body p-0">
                    <iframe id="delivery_note_preview_iframe" title="PDF előnézet" style="width: 100%; height: 100%; border: 0; display:block;"></iframe>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-success" id="createDeliveryNote">Szállítólevél létrehozása</button>
                    <button type="button" class="btn btn-outline-secondary saveDraftDeliveryNote">Piszkozat mentése</button>
                    <button type="button" class="btn btn-secondary" id="cancelDeliveryNotePreview" data-bs-dismiss="modal">Mégse</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modális ablak partner kiválasztására / létrehozására -->
    <div class="modal fade admin-modal-soft" id="partnerSelectModal" tabindex="-1" aria-labelledby="partnerSelectModalLabel" aria-hidden="true" style="z-index: 2100;">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-gradient-custom">
                    <h5 class="modal-title" id="partnerSelectModalLabel">Partner kiválasztása</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button>
                </div>
                <div class="modal-body">

                    <div id="partnerSearchPane">
                        <div class="mb-2">
                            <label for="partner_search_input" class="form-label">Keresés (név, e-mail, telefon)</label>
                            <input type="text" class="form-control" id="partner_search_input" placeholder="Kezdj el gépelni..." autocomplete="off">
                        </div>
                        <div id="partner_select_results" style="max-height: 360px; overflow-y: auto;"></div>
                    </div>

                    <div id="partnerCreatePane" style="display:none;">
                        <div id="nav_taxpayer_results" class="mb-2"></div>
                        <form id="partnerCreateForm">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label for="new_client_name" class="form-label">Név*</label>
                                    <input type="text" class="form-control" id="new_client_name" name="name" required>
                                </div>
                                <div class="col-12">
                                    <label for="new_client_client_name" class="form-label">Cégnév</label>
                                    <input type="text" class="form-control" id="new_client_client_name" name="address_client_name">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="new_client_tax_number" class="form-label">Adószám</label>
                                    <input type="text" class="form-control" id="new_client_tax_number" name="address_tax_number">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="new_client_phone" class="form-label">Telefon</label>
                                    <input type="text" class="form-control" id="new_client_phone" name="phone">
                                </div>
                                <div class="col-12">
                                    <label for="new_client_email" class="form-label">E-mail</label>
                                    <input type="email" class="form-control" id="new_client_email" name="email">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="new_client_country" class="form-label">Ország*</label>
                                    <select class="form-select" id="new_client_country" name="address_country" required>
                                        @foreach(config('countries') as $code => $name)
                                            <option value="{{ $code }}" {{ $code === 'HU' ? 'selected' : '' }}>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="new_client_zip_code" class="form-label">Irányítószám*</label>
                                    <input type="text" class="form-control" id="new_client_zip_code" name="address_zip_code" required>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="new_client_city" class="form-label">Város*</label>
                                    <input type="text" class="form-control" id="new_client_city" name="address_city" required>
                                </div>
                                <div class="col-12">
                                    <label for="new_client_address_line" class="form-label">Cím*</label>
                                    <input type="text" class="form-control" id="new_client_address_line" name="address_address_line" required>
                                </div>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="new_client_is_partner" name="is_partner" value="1">
                                        <label for="new_client_is_partner" class="form-check-label" title="Bejelölve partnerként (szerelőként) jön létre a vevő">Partner?</label>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" id="partnerCreateBackBtn" style="display:none;">
                        <i class="fas fa-arrow-left me-1"></i> Vissza a kereséshez
                    </button>
                    <button type="button" class="btn btn-success" id="partnerCreateToggleBtn">
                        <i class="fas fa-plus me-1"></i> Új partner létrehozása
                    </button>
                    <button type="button" class="btn btn-primary" id="partnerCreateSaveBtn" style="display:none;">
                        Partner mentése és kiválasztása
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Mégse</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    <script type="module">

        const companies = @json($companies ?? []);
        const warehouses = @json($warehouses ?? []);
        const defaultCompanyId = @json($defaultCompanyId ?? null);

        const modalDOM = document.getElementById('deliveryNoteModal');
        const modal = new bootstrap.Modal(modalDOM);
        const previewModalDOM = document.getElementById('deliveryNotePreviewModal');
        const previewModal = previewModalDOM ? new bootstrap.Modal(previewModalDOM) : null;
        const partnerSelectModalDOM = document.getElementById('partnerSelectModal');
        const partnerSelectModal = partnerSelectModalDOM ? new bootstrap.Modal(partnerSelectModalDOM) : null;
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        $(document).ready(function() {

            function escapeHtml(value) {
                if (value === null || value === undefined) return '';
                return String(value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function todayDate() {
                const d = new Date();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return `${d.getFullYear()}-${m}-${day}`;
            }

            function resetPreview() {
                $('#delivery_note_preview_iframe').attr('src', 'about:blank');
            }

            function setPreviewMode(mode) {
                const createBtn = document.getElementById('createDeliveryNote');
                const draftBtns = document.querySelectorAll('.saveDraftDeliveryNote');
                const cancelBtn = document.getElementById('cancelDeliveryNotePreview');
                if (mode === 'view') {
                    if (createBtn) createBtn.classList.add('d-none');
                    if (draftBtns?.length) draftBtns.forEach(btn => btn.classList.add('d-none'));
                    if (cancelBtn) cancelBtn.classList.add('d-none');
                } else {
                    if (createBtn) createBtn.classList.remove('d-none');
                    if (draftBtns?.length) draftBtns.forEach(btn => btn.classList.remove('d-none'));
                    if (cancelBtn) cancelBtn.classList.remove('d-none');
                }
            }

            if (previewModalDOM) {
                previewModalDOM.addEventListener('show.bs.modal', function () {
                    // A korábbi mentés/kiállítás során letiltott vezérlők (X, Mégse)
                    // mindig legyenek újra engedélyezve, amikor a modal megnyílik.
                    setPreviewActionsDisabled(false);
                });

                previewModalDOM.addEventListener('shown.bs.modal', function () {
                    if (modalDOM) {
                        modalDOM.style.visibility = 'hidden';
                    }
                });

                previewModalDOM.addEventListener('hidden.bs.modal', function () {
                    if (modalDOM) {
                        modalDOM.style.visibility = '';
                    }
                    resetPreview();
                    setPreviewMode('preview');
                });
            }

            async function loadDeliveryNotePdfPreview() {
                const previewBtn = document.getElementById('previewDeliveryNote');
                if (!previewBtn) return;
                const originalText = previewBtn ? previewBtn.innerHTML : null;
                const saveDraftBtns = document.querySelectorAll('.saveDraftDeliveryNote');
                const createBtn = document.getElementById('createDeliveryNote');
                if (previewBtn) {
                    previewBtn.disabled = true;
                    previewBtn.innerHTML = 'Betöltés...';
                }
                if (saveDraftBtns?.length) {
                    saveDraftBtns.forEach(btn => btn.disabled = true);
                }
                if (createBtn) {
                    createBtn.disabled = true;
                }

                try {
                    syncItemsJson();
                    const form = document.getElementById('deliveryNoteForm');
                    const formData = new FormData(form);

                    const resp = await fetch('{{ route('admin.documents.delivery-notes.preview-pdf') }}', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                        body: formData,
                    });

                    if (!resp.ok) {
                        let msg = 'Hiba történt a PDF előnézet generálásakor.';
                        try {
                            const json = await resp.json();
                            if (json?.message) msg = json.message;
                            if (json?.errors) msg = Object.values(json.errors).flat().join(' ');
                        } catch (e) {}
                        throw new Error(msg);
                    }

                    const blob = await resp.blob();
                    const blobUrl = URL.createObjectURL(blob);
                    $('#delivery_note_preview_iframe').attr('src', blobUrl);
                    if (previewModal) previewModal.show();
                } catch (e) {
                    showToast(e?.message || 'Hiba!', 'danger');
                } finally {
                    if (previewBtn) {
                        previewBtn.disabled = false;
                        if (originalText !== null) previewBtn.innerHTML = originalText;
                    }
                    if (saveDraftBtns?.length) {
                        saveDraftBtns.forEach(btn => btn.disabled = false);
                    }
                    if (createBtn) {
                        createBtn.disabled = false;
                    }
                }
            }

            async function saveDeliveryNoteDraft() {
                syncItemsJson();

                const id = String($('#delivery_note_id').val() || '').trim();
                const isEdit = !!id;

                const url = isEdit
                    ? `{{ url('/admin/bizonylatok/szallitolevelek') }}/${id}`
                    : `{{ url('/admin/bizonylatok/szallitolevelek') }}`;

                const method = isEdit ? 'PUT' : 'POST';

                const form = document.getElementById('deliveryNoteForm');
                const formData = new FormData(form);

                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: (() => {
                        if (method === 'PUT') {
                            formData.append('_method', 'PUT');
                        }
                        return formData;
                    })(),
                });

                if (!resp.ok) {
                    let msg = 'Hiba történt a mentés során.';
                    try {
                        const json = await resp.json();
                        if (json?.message) msg = json.message;
                        if (json?.errors) msg = Object.values(json.errors).flat().join(' ');
                    } catch (e) {}
                    throw new Error(msg);
                }

                return await resp.json();
            }

            async function issueDeliveryNotePdf(noteId) {
                syncItemsJson();

                const form = document.getElementById('deliveryNoteForm');
                const formData = new FormData(form);

                const resp = await fetch(`{{ url('/admin/bizonylatok/szallitolevelek') }}/${noteId}/issue-pdf`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: formData,
                });

                if (!resp.ok) {
                    let msg = 'Hiba történt a szállítólevél kiállításakor.';
                    try {
                        const json = await resp.json();
                        if (json?.message) msg = json.message;
                        if (json?.errors) msg = Object.values(json.errors).flat().join(' ');
                    } catch (e) {}
                    throw new Error(msg);
                }

                return true;
            }

            let partnerClientSearchDebounce = null;
            let partnerCustomerId = null;
            let selectedPartnerName = '';

            function clearPartnerClientResults() {
                $('#partner_select_results').empty();
            }

            function fillPartnerFromClient({ name = '', clientName = '', tax = '', email = '', phone = '', country = 'HU', zip = '', city = '', line = '', customerId = null } = {}) {
                partnerCustomerId = (customerId !== null && customerId !== '') ? Number(customerId) : null;
                const partnerName = String(clientName || '').trim() || String(name || '').trim();
                selectedPartnerName = partnerName;

                $('#partner_name').val(partnerName);
                $('#partner_tax_number').val(tax || '');
                $('#partner_email').val(email || '');
                $('#partner_phone').val(phone || '');
                $('#partner_country').val(country || 'HU');
                $('#partner_zip_code').val(zip || '');
                $('#partner_city').val(city || '');
                $('#partner_address_line').val(line || '');

                $('#shipping_country').val(country || 'HU');
                $('#shipping_zip_code').val(zip || '');
                $('#shipping_city').val(city || '');
                $('#shipping_address_line').val(line || '');
            }

            // Ha a felhasználó kézzel módosítja a nevet, a korábban kiválasztott partner
            // kapcsolat (partner árazás) törlődik.
            $('#partner_name').on('input', function () {
                if (selectedPartnerName !== '' && ($(this).val() || '').trim() !== selectedPartnerName) {
                    partnerCustomerId = null;
                    selectedPartnerName = '';
                }
            });

            function showPartnerCreatePane(show) {
                $('#partnerSearchPane').toggle(!show);
                $('#partnerCreatePane').toggle(show);
                $('#partnerCreateToggleBtn').toggle(!show);
                $('#partnerCreateSaveBtn').toggle(show);
                $('#partnerCreateBackBtn').toggle(show);
            }

            $('#selectPartnerBtn').on('click', function () {
                showPartnerCreatePane(false);
                $('#partner_search_input').val('');
                clearPartnerClientResults();
                if (partnerSelectModal) partnerSelectModal.show();
            });

            if (partnerSelectModalDOM) {
                partnerSelectModalDOM.addEventListener('shown.bs.modal', function () {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    const lastBackdrop = backdrops.length ? backdrops[backdrops.length - 1] : null;
                    if (lastBackdrop) {
                        lastBackdrop.style.zIndex = '2095';
                    }
                    $('#partner_search_input').trigger('focus');
                });

                partnerSelectModalDOM.addEventListener('hidden.bs.modal', function () {
                    showPartnerCreatePane(false);
                    $('#partnerCreateForm')[0].reset();
                    $('#partner_search_input').val('');
                    clearPartnerClientResults();
                    clearNavTaxpayerResults();
                });
            }

            $('#partner_search_input').on('input', function () {
                const q = ($(this).val() || '').trim();
                clearTimeout(partnerClientSearchDebounce);
                clearPartnerClientResults();

                if (q.length < 2) {
                    return;
                }

                partnerClientSearchDebounce = setTimeout(() => {
                    $.ajax({
                        url: `${window.appConfig.APP_URL}admin/bizonylatok/partner-kereses?q=${encodeURIComponent(q)}`,
                        method: 'GET',
                        success: function (response) {
                            const clients = response?.partners || [];
                            const $list = $('#partner_select_results');
                            $list.empty();

                            if (clients.length) {
                                clients.forEach(c => {
                                    const name = c?.name || '';
                                    const taxNumber = c?.tax_number || '';
                                    const email = c?.email || '';
                                    const phone = c?.phone || '';
                                    const source = c?.source || '';
                                    const isPartnerCustomer = source === 'customer' && Boolean(c?.is_partner);
                                    const addresses = Array.isArray(c?.addresses) ? c.addresses : [];

                                    const isCustomer = source === 'customer';
                                    const sourceLabel = isCustomer ? 'Vásárló' : 'Ügyfél';
                                    const sourceBadge = `<span class="badge ${isCustomer ? 'bg-success' : 'bg-primary'} ms-1">${sourceLabel}</span>`;
                                    const partnerBadge = isPartnerCustomer
                                        ? '<span class="badge bg-warning text-dark ms-1">Szerelő</span>'
                                        : '';

                                    const initials = (name || email || '?')
                                        .split(' ')
                                        .filter(Boolean)
                                        .map(w => w[0])
                                        .slice(0, 2)
                                        .join('')
                                        .toUpperCase();
                                    const avatarClass = isCustomer ? 'bg-success' : 'bg-primary';

                                    const metaParts = [];
                                    if (taxNumber) metaParts.push(`<span class="me-3"><i class="fas fa-id-card me-1"></i>${escapeHtml(taxNumber)}</span>`);
                                    if (email) metaParts.push(`<span class="me-3"><i class="fas fa-envelope me-1"></i>${escapeHtml(email)}</span>`);
                                    if (phone) metaParts.push(`<span><i class="fas fa-phone me-1"></i>${escapeHtml(phone)}</span>`);
                                    const metaHtml = metaParts.length
                                        ? `<div class="small text-muted mt-1">${metaParts.join('')}</div>`
                                        : '';

                                    let addressesHtml = '';
                                    if (!addresses.length) {
                                        addressesHtml = `
                                            <button type="button" class="list-group-item list-group-item-action d-flex align-items-center client-no-address"
                                                data-name="${escapeHtml(name)}"
                                                data-tax="${escapeHtml(taxNumber)}"
                                                data-email="${escapeHtml(email)}"
                                                data-phone="${escapeHtml(phone)}"
                                                data-cid="${isPartnerCustomer ? c.id : ''}">
                                                <i class="fas fa-check-circle text-primary me-2"></i>
                                                <span class="small">Kiválasztás — nincs rögzített cím</span>
                                            </button>
                                        `;
                                    } else {
                                        addresses.forEach(a => {
                                            const addrText = `${a?.zip_code || ''} ${a?.city || ''}, ${a?.address_line || ''}`.trim();
                                            const addrClientName = a?.client_name || '';
                                            const addrTax = a?.tax_number || taxNumber;
                                            addressesHtml += `
                                                <button type="button" class="list-group-item list-group-item-action d-flex align-items-center client-address-item"
                                                    data-name="${escapeHtml(name)}"
                                                    data-client-name="${escapeHtml(addrClientName)}"
                                                    data-tax="${escapeHtml(addrTax)}"
                                                    data-email="${escapeHtml(email)}"
                                                    data-phone="${escapeHtml(phone)}"
                                                    data-country="${escapeHtml(a?.country || 'HU')}"
                                                    data-zip="${escapeHtml(a?.zip_code || '')}"
                                                    data-city="${escapeHtml(a?.city || '')}"
                                                    data-line="${escapeHtml(a?.address_line || '')}"
                                                    data-source="${escapeHtml(source)}"
                                                    data-pid="${escapeHtml(c?.id ?? '')}"
                                                    data-aid="${escapeHtml(a?.id ?? '')}"
                                                    data-addr-tax="${escapeHtml(a?.tax_number || '')}"
                                                    data-cid="${isPartnerCustomer ? c.id : ''}">
                                                    <i class="fas fa-map-marker-alt text-danger me-2"></i>
                                                    <span>
                                                        ${addrClientName ? `<span class="d-block fw-semibold">${escapeHtml(addrClientName)}</span>` : ''}
                                                        <span class="small ${addrClientName ? 'text-muted' : 'fw-semibold'}">${escapeHtml(addrText || 'Cím nélkül')}${a?.is_default ? ' (alapértelmezett)' : ''}</span>
                                                        ${addrTax ? `<span class="d-block small text-muted"><i class="fas fa-id-card me-1"></i>${escapeHtml(addrTax)}</span>` : ''}
                                                    </span>
                                                    <span class="partner-address-edit ms-auto ps-3 text-secondary" role="button" title="Cím szerkesztése"><i class="fas fa-pen"></i></span>
                                                </button>
                                            `;
                                        });
                                    }

                                    $list.append(`
                                        <div class="card partner-card mb-2 shadow-sm">
                                            <div class="card-body p-2">
                                                <div class="d-flex align-items-center">
                                                    <div class="rounded-circle ${avatarClass} text-white d-flex align-items-center justify-content-center fw-bold me-2" style="width:40px;height:40px;flex:0 0 40px;font-size:.9rem;">${escapeHtml(initials)}</div>
                                                    <div class="flex-grow-1" style="min-width:0;">
                                                        <div class="fw-bold">${escapeHtml(name || email || 'N/A')}${sourceBadge}${partnerBadge}</div>
                                                        ${metaHtml}
                                                    </div>
                                                </div>
                                                <div class="list-group list-group-flush mt-2">
                                                    ${addressesHtml}
                                                </div>
                                                <div class="mt-2 partner-address-new-wrap">
                                                    <button type="button" class="btn btn-sm btn-outline-success partner-address-new" data-source="${escapeHtml(source)}" data-pid="${escapeHtml(c?.id ?? '')}">
                                                        <i class="fas fa-plus me-1"></i> Új számlázási cím
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    `);
                                });
                            } else {
                                $list.append(`
                                    <div class="py-2 px-1 small text-muted">Nincs találat.</div>
                                `);
                            }
                        },
                        error: function () {
                            const $list = $('#partner_select_results');
                            $list.empty();
                            $list.append(`
                                <div class="py-2 px-1 small text-muted">A keresés sikertelen volt.</div>
                            `);
                        }
                    });
                }, 300);
            });

            $('#partner_select_results').on('click', '.client-address-item', function () {
                const $btn = $(this);
                fillPartnerFromClient({
                    name: $btn.data('name') || '',
                    clientName: $btn.data('clientName') || '',
                    tax: $btn.data('tax') || '',
                    email: $btn.data('email') || '',
                    phone: $btn.data('phone') || '',
                    country: $btn.data('country') || 'HU',
                    zip: $btn.data('zip') || '',
                    city: $btn.data('city') || '',
                    line: $btn.data('line') || '',
                    customerId: $btn.data('cid') || null,
                });
                if (partnerSelectModal) partnerSelectModal.hide();
            });

            $('#partner_select_results').on('click', '.client-no-address', function () {
                const $btn = $(this);
                fillPartnerFromClient({
                    name: $btn.data('name') || '',
                    clientName: $btn.data('clientName') || '',
                    tax: $btn.data('tax') || '',
                    email: $btn.data('email') || '',
                    phone: $btn.data('phone') || '',
                    country: 'HU',
                    zip: '',
                    city: '',
                    line: '',
                    customerId: $btn.data('cid') || null,
                });
                if (partnerSelectModal) partnerSelectModal.hide();
                setTimeout(() => {
                    $('#partner_zip_code').trigger('focus');
                }, 0);
            });

            @include('admin.documents.partials.partner-address-editor')

            $('#partnerCreateToggleBtn').on('click', function () {
                const q = ($('#partner_search_input').val() || '').trim();
                if (q !== '' && !$('#new_client_name').val()) {
                    $('#new_client_name').val(q);
                }
                showPartnerCreatePane(true);
                setTimeout(() => {
                    $('#new_client_name').trigger('focus');
                }, 0);
            });

            $('#partnerCreateBackBtn').on('click', function () {
                showPartnerCreatePane(false);
            });

            // --- NAV adózó-kereső (szamlazz.hu) az új partner űrlaphoz ---
            let navTaxpayerDebounce = null;
            let navTaxpayerRequestSeq = 0;

            function clearNavTaxpayerResults() {
                $('#nav_taxpayer_results').empty();
            }

            function fillPartnerCreateFromTaxpayer(t) {
                const taxpayerName = t?.name || '';
                if (taxpayerName) {
                    $('#new_client_name').val(taxpayerName);
                    $('#new_client_client_name').val(taxpayerName);
                }
                if (t?.tax_number) {
                    $('#new_client_tax_number').val(t.tax_number);
                }
                $('#new_client_country').val(t?.country || 'HU');
                $('#new_client_zip_code').val(t?.zip_code || '');
                $('#new_client_city').val(t?.city || '');
                $('#new_client_address_line').val(t?.address_line || '');
            }

            function lookupNavTaxpayer() {
                const seq = ++navTaxpayerRequestSeq;
                const raw = ($('#new_client_tax_number').val() || '') + ' ' + ($('#new_client_name').val() || '');
                const digits = raw.replace(/\D/g, '').slice(0, 8);

                if (digits.length !== 8) {
                    return;
                }

                const companyId = $('#company_id').val() || '';
                $.ajax({
                    url: `${window.appConfig.APP_URL}admin/bizonylatok/adozo-kereses?q=${encodeURIComponent(digits)}&company_id=${encodeURIComponent(companyId)}`,
                    method: 'GET',
                    success: function (response) {
                        if (seq !== navTaxpayerRequestSeq) {
                            return;
                        }

                        const $results = $('#nav_taxpayer_results');
                        $results.empty();

                        if (response?.error) {
                            $results.append(`<div class="small text-muted"><i class="fas fa-info-circle me-1"></i>${escapeHtml(response.error)}</div>`);
                            return;
                        }

                        if (response?.invalid) {
                            $results.append(`<div class="small text-warning"><i class="fas fa-exclamation-triangle me-1"></i>Érvénytelen adószám a NAV nyilvántartásban.</div>`);
                            return;
                        }

                        const taxpayers = response?.taxpayers || [];
                        if (!taxpayers.length) {
                            return;
                        }

                        const $list = $('<div class="list-group"></div>');
                        taxpayers.forEach(t => {
                            const addrText = `${t?.zip_code || ''} ${t?.city || ''}, ${t?.address_line || ''}`.trim();
                            const typeBadge = t?.address_type_label
                                ? `<span class="badge bg-secondary ms-1">${escapeHtml(t.address_type_label)}</span>`
                                : '';
                            const $btn = $(`
                                <button type="button" class="list-group-item list-group-item-action py-1 px-2 small nav-taxpayer-item">
                                    <div class="fw-semibold"><i class="fas fa-building me-1 text-primary"></i>${escapeHtml(t?.name || 'N/A')}${typeBadge}</div>
                                    <div class="text-muted">
                                        <span class="me-2"><i class="fas fa-id-card me-1"></i>${escapeHtml(t?.tax_number || '')}</span>
                                        ${addrText ? `<span><i class="fas fa-map-marker-alt me-1"></i>${escapeHtml(addrText)}</span>` : ''}
                                    </div>
                                </button>
                            `);
                            $btn.on('click', function () {
                                fillPartnerCreateFromTaxpayer(t);
                                clearNavTaxpayerResults();
                            });
                            $list.append($btn);
                        });
                        $results.append($list);
                    },
                });
            }

            function scheduleNavTaxpayerLookup() {
                clearTimeout(navTaxpayerDebounce);
                navTaxpayerDebounce = setTimeout(lookupNavTaxpayer, 500);
            }

            $('#new_client_name').on('input', function () {
                const digits = ($(this).val() || '').replace(/\D/g, '');
                if (digits.length >= 8) {
                    scheduleNavTaxpayerLookup();
                }
            });

            $('#new_client_tax_number').on('input', function () {
                const digits = ($(this).val() || '').replace(/\D/g, '');
                if (digits.length >= 8) {
                    scheduleNavTaxpayerLookup();
                } else {
                    clearNavTaxpayerResults();
                }
            });

            $('#partnerCreateSaveBtn').on('click', async function () {
                const form = document.getElementById('partnerCreateForm');
                if (!form) return;

                if (!form.reportValidity()) {
                    return;
                }

                const formData = new FormData(form);
                const saveBtn = $(this);
                const originalHtml = saveBtn.html();
                saveBtn.prop('disabled', true).html('Mentés...');

                try {
                    const resp = await fetch(`${window.appConfig.APP_URL}admin/ertekesites/vevo/letrehozas`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: formData,
                    });

                    if (!resp.ok) {
                        let msg = 'Hiba történt a partner mentésekor.';
                        try {
                            const json = await resp.json();
                            if (json?.message) msg = json.message;
                            if (json?.errors && typeof json.errors === 'object') {
                                const first = Object.values(json.errors).flat()[0];
                                if (first) msg = String(first);
                            }
                        } catch (e) {}
                        throw new Error(msg);
                    }

                    const json = await resp.json().catch(() => ({}));
                    const customer = json?.customer || {};

                    fillPartnerFromClient({
                        name: formData.get('name') || '',
                        clientName: formData.get('address_client_name') || '',
                        tax: formData.get('address_tax_number') || '',
                        email: customer.email || formData.get('email') || '',
                        phone: customer.phone || formData.get('phone') || '',
                        country: formData.get('address_country') || 'HU',
                        zip: formData.get('address_zip_code') || '',
                        city: formData.get('address_city') || '',
                        line: formData.get('address_address_line') || '',
                        customerId: customer.id || null,
                    });

                    showToast(json?.message || 'Partner mentve.', 'success');
                    if (partnerSelectModal) partnerSelectModal.hide();
                } catch (e) {
                    showToast(e?.message || 'Hiba!', 'danger');
                } finally {
                    saveBtn.prop('disabled', false).html(originalHtml);
                }
            });

            const table = $('#adminTable').DataTable({
                language: {
                    url: '/lang/datatables/hu.json'
                },
                processing: true,
                serverSide: true,
                ajax: '{{ route('admin.documents.delivery-notes.data') }}',
                order: [[0, 'desc']],
                columns: [
                    { data: 'id' },
                    { data: 'document_number' },
                    { data: 'partner_name' },
                    { data: 'issued_at' },
                    { data: 'delivered_at' },
                    { data: 'net_total', orderable: false, searchable: false },
                    { data: 'vat_total', orderable: false, searchable: false },
                    { data: 'gross_total', orderable: false, searchable: false },
                    { data: 'status' },
                    { data: 'action', orderable: false, searchable: false }
                ],
            });

            $('.filter-input').on('change keyup', function () {
                var i =$(this).attr('data-column');
                var v =$(this).val();
                table.columns(i).search(v).draw();
            });

            function resetForm(title) {
                $('#delivery_note_id').val('');
                $('#issued_at').val(todayDate());
                $('#delivered_at').val('');
                $('#partner_name').val('');
                $('#partner_tax_number').val('');
                $('#partner_country').val('HU');
                $('#partner_zip_code').val('');
                $('#partner_city').val('');
                $('#partner_address_line').val('');
                $('#shipping_country').val('HU');
                $('#shipping_zip_code').val('');
                $('#shipping_city').val('');
                $('#shipping_address_line').val('');
                $('#note').val('');
                $('#note_for_document').val('');

                const companyId = defaultCompanyId || $('#company_id').val();
                if (companyId) {
                    $('#company_id').val(companyId);
                }

                if (warehouses.length) {
                    $('#warehouse_id').val(warehouses[0].id);
                }

                partnerCustomerId = null;
                selectedPartnerName = '';

                items.splice(0, items.length);
                renderItems();
                syncItemsJson();
                $('#product_search').val('');
                $('#product_search_results').empty();
                resetPreview();
                clearPartnerClientResults();

                const label = document.getElementById('deliveryNoteModalLabel');
                if (label && title) {
                    label.textContent = title;
                }
            }

            $('#addButton').on('click', async function () {
                resetForm('Új szállítólevél');
                modal.show();
            });

            $('#previewDeliveryNote').on('click', function () {
                loadDeliveryNotePdfPreview();
            });

            function setPreviewActionsDisabled(disabled) {
                const $previewRoot = $('#deliveryNotePreviewModal');
                $previewRoot.find('#createDeliveryNote').prop('disabled', !!disabled);
                $previewRoot.find('.saveDraftDeliveryNote').prop('disabled', !!disabled);
                $previewRoot.find('[data-bs-dismiss="modal"]').prop('disabled', !!disabled);
                $previewRoot.find('.btn-close').prop('disabled', !!disabled);
            }

            $('.saveDraftDeliveryNote').on('click', async function (e) {
                e.preventDefault();

                const $btn = $('.saveDraftDeliveryNote');
                const originalText = $btn.length ? $btn.html() : null;
                if ($btn.length) {
                    $btn.prop('disabled', true).html('Mentés...');
                }

                setPreviewActionsDisabled(true);

                try {
                    const json = await saveDeliveryNoteDraft();
                    showToast(json?.message || 'Sikeres mentés!', 'success');
                    table.ajax.reload(null, false);
                    if (previewModal) previewModal.hide();
                    modal.hide();

                    const note = json?.delivery_note;
                    if (note?.id) {
                        $('#delivery_note_id').val(note.id);
                    }
                } catch (e2) {
                    showToast(e2?.message || 'Hiba!', 'danger');
                } finally {
                    if ($btn.length) {
                        $btn.prop('disabled', false);
                        if (originalText !== null) $btn.html(originalText);
                    }

                    setPreviewActionsDisabled(false);
                }
            });

            $('#createDeliveryNote').on('click', async function () {
                const $btn = $('#createDeliveryNote');
                const $draftBtn = $('.saveDraftDeliveryNote');
                const $previewBtn = $('#previewDeliveryNote');

                const originalText = $btn.length ? $btn.html() : null;
                if ($btn.length) $btn.prop('disabled', true).html('Létrehozás...');
                if ($draftBtn.length) $draftBtn.prop('disabled', true);
                if ($previewBtn.length) $previewBtn.prop('disabled', true);

                setPreviewActionsDisabled(true);

                try {
                    const json = await saveDeliveryNoteDraft();
                    const noteId = json?.delivery_note?.id;
                    if (!noteId) {
                        throw new Error('Hiányzó szállítólevél azonosító.');
                    }

                    await issueDeliveryNotePdf(noteId);

                    showToast('Sikeres kiállítás!', 'success');
                    table.ajax.reload(null, false);
                    if (previewModal) previewModal.hide();
                    modal.hide();
                } catch (e2) {
                    showToast(e2?.message || 'Hiba!', 'danger');
                } finally {
                    if ($btn.length) {
                        $btn.prop('disabled', false);
                        if (originalText !== null) $btn.html(originalText);
                    }
                    if ($draftBtn.length) $draftBtn.prop('disabled', false);
                    if ($previewBtn.length) $previewBtn.prop('disabled', false);

                    setPreviewActionsDisabled(false);
                }
            });

            $('#adminTable').on('click', '.edit', async function () {
                resetForm('Szállítólevél szerkesztése');

                const row_data = $('#adminTable').DataTable().row($(this).parents('tr')).data();
                const id = row_data.id;

                const resp = await fetch(`{{ url('/admin/bizonylatok/szallitolevelek') }}/${id}`);
                const json = await resp.json();

                const note = json?.delivery_note;
                const noteItems = json?.items || [];

                $('#delivery_note_id').val(note.id);
                $('#company_id').val(note.company_id || defaultCompanyId);
                $('#warehouse_id').val($('#warehouse_id').val() || (warehouses[0]?.id ?? ''));

                $('#partner_name').val(note.partner_name || '');
                $('#partner_tax_number').val(note.partner_tax_number || '');
                $('#partner_country').val(note.partner_country || 'HU');
                $('#partner_zip_code').val(note.partner_zip_code || '');
                $('#partner_city').val(note.partner_city || '');
                $('#partner_address_line').val(note.partner_address_line || '');

                $('#shipping_country').val(note.shipping_country || 'HU');
                $('#shipping_zip_code').val(note.shipping_zip_code || '');
                $('#shipping_city').val(note.shipping_city || '');
                $('#shipping_address_line').val(note.shipping_address_line || '');

                $('#issued_at').val(note.issued_at || todayDate());
                $('#delivered_at').val(note.delivered_at || '');

                $('#note').val(note.note || '');
                $('#note_for_document').val(note.note_for_document || '');

                const pdfPath = row_data.pdf_path;
                if (pdfPath) {
                    const src = `{{ route('admin.documents.delivery-notes.pdf', ['id' => '__ID__']) }}`.replace('__ID__', String(note.id));
                    $('#delivery_note_preview_iframe').attr('src', src);
                } else {
                    resetPreview();
                }

                items.splice(0, items.length);
                noteItems.forEach(it => {
                    items.push({
                        product_id: it.product_id,
                        image_url: it.image_url ?? null,
                        name: it.name,
                        quantity: it.quantity,
                        unit: it.unit || 'db',
                        net_price: it.net_price,
                        vat_percent: it.vat_percent,
                        gross_price: it.gross_price,
                        note: it.note || '',
                        unit_qty: Number(it.unit_qty || 0),
                        available_quantity: Number(it.available_quantity ?? it.stock ?? 0),
                    });
                });
                renderItems();
                syncItemsJson();

                modal.show();
            });

            $('#adminTable').on('click', '.pdf', function () {
                const row_data = $('#adminTable').DataTable().row($(this).parents('tr')).data();
                const id = row_data?.id;
                if (!id) return;

                const src = `{{ route('admin.documents.delivery-notes.pdf', ['id' => '__ID__']) }}`.replace('__ID__', String(id));
                setPreviewMode('view');
                $('#delivery_note_preview_iframe').attr('src', src);
                previewModal.show();
            });

            $('#adminTable').on('click', '.delete', async function () {
                const row_data = $('#adminTable').DataTable().row($(this).parents('tr')).data();
                const id = row_data?.id;
                if (!id) {
                    showToast('Hiányzó azonosító.', 'danger');
                    return;
                }

                const ok = confirm('Biztosan törlöd a szállítólevelet?');
                if (!ok) {
                    return;
                }

                try {
                    const url = `{{ route('admin.documents.delivery-notes.destroy', ['id' => '__ID__']) }}`.replace('__ID__', String(id));
                    const resp = await fetch(url, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });

                    if (!resp.ok) {
                        let msg = 'Hiba történt a törlés során.';
                        try {
                            const json = await resp.json();
                            if (json?.message) msg = json.message;
                        } catch (e) {}
                        throw new Error(msg);
                    }

                    showToast('Sikeres törlés!', 'success');
                    table.ajax.reload(null, false);
                } catch (e) {
                    showToast(e?.message || 'Hiba!', 'danger');
                }
            });

            modalDOM.addEventListener('hidden.bs.modal', function () {
                $('#product_search_results').empty();
                resetPreview();
                clearPartnerClientResults();
            });

            $('#deliveryNoteForm').on('submit', function (e) {
                e.preventDefault();
            });

            const items = [];

            function renderItems() {
                const tbody = $('#delivery_note_items_table tbody');
                tbody.empty();

                items.forEach((item, idx) => {
                    const maxQty = (item.available_quantity === null || item.available_quantity === undefined)
                        ? null
                        : Number(item.available_quantity);
                    const maxAttr = Number.isFinite(maxQty) ? `max="${escapeHtml(maxQty)}"` : '';

                    const grossNum = Number(item.gross_price);
                    const vatNum = Number(item.vat_percent);
                    const hasGross = Number.isFinite(grossNum);
                    const hasVat = Number.isFinite(vatNum);
                    const netUnit = (hasGross && hasVat) ? (grossNum / (1 + vatNum / 100)) : null;
                    if (netUnit !== null && Number.isFinite(netUnit)) {
                        item.net_price = Math.round(netUnit * 100) / 100;
                    } else {
                        item.net_price = null;
                    }

                    const netText = item.net_price !== null && Number.isFinite(Number(item.net_price))
                        ? String(Math.round(Number(item.net_price) * 100) / 100)
                        : '';

                    const row = $(
                        `<tr data-idx="${idx}">
                            <td style="min-width: 320px;">
                                <div class="d-flex align-items-start gap-2">
                                    ${item.image_url
                                        ? `<img src="${escapeHtml(item.image_url)}" class="item-thumb" alt="">`
                                        : `<span class="item-thumb-placeholder"><i class="fas fa-image"></i></span>`}
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        <input type="text" class="form-control form-control-sm item-name" value="${escapeHtml(item.name)}">
                                        <input type="text" class="form-control form-control-sm item-note mt-1" placeholder="Megjegyzés" value="${escapeHtml(item.note || '')}" style="font-size: 0.78rem;">
                                    </div>
                                </div>
                            </td>
                            <td style="width: 90px;">
                                <input type="number" min="0" step="any" ${maxAttr} class="form-control form-control-sm text-end item-qty" value="${escapeHtml(item.quantity)}">
                            </td>
                            <td class="text-center" style="width: 60px;">
                                <input type="text" class="form-control form-control-sm text-center item-unit" value="${escapeHtml(item.unit || 'db')}">
                            </td>
                            <td class="text-end" style="width: 95px;">
                                <span class="item-net-price-display" style="padding: 0.375rem 0.5rem; display: inline-block;">${escapeHtml(netText)}</span>
                            </td>
                            <td style="width: 90px;">
                                <input type="number" step="0.01" class="form-control form-control-sm text-center item-vat-percent" value="${escapeHtml(item.vat_percent ?? '')}">
                            </td>
                            <td style="width: 120px;">
                                <input type="number" step="0.01" class="form-control form-control-sm text-end item-gross-price" value="${escapeHtml(item.gross_price ?? '')}">
                            </td>
                            <td class="text-center" style="width: 70px; white-space: nowrap;">
                                <span class="item-drag-handle me-3" draggable="true" title="Húzd a sorrend módosításához"><i class="fas fa-grip-vertical"></i></span>
                                <button type="button" class="btn btn-sm btn-outline-danger item-remove" title="Tétel törlése">&times;</button>
                            </td>
                        </tr>`
                    );

                    tbody.append(row);
                });
            }

            function syncItemsJson() {
                $('#items_json').val(JSON.stringify(items));
            }

            // Tételsorok átrendezése drag and droppal (csak kliens oldalon, a mentéskor az aktuális sorrend kerül az items_json-be)
            (function initItemDragAndDrop() {
                const tbody = document.querySelector('#delivery_note_items_table tbody');
                if (!tbody) return;

                let dragIdx = null;

                tbody.addEventListener('dragstart', function (e) {
                    const row = e.target.closest('tr[data-idx]');
                    if (!row) return;

                    dragIdx = parseInt(row.dataset.idx, 10);
                    row.classList.add('dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', String(dragIdx));

                    // Az egész sor legyen a drag kép, ne csak a fogópont ikon
                    const rect = row.getBoundingClientRect();
                    e.dataTransfer.setDragImage(row, e.clientX - rect.left, e.clientY - rect.top);
                });

                tbody.addEventListener('dragend', function () {
                    dragIdx = null;
                    tbody.querySelectorAll('tr').forEach(tr => tr.classList.remove('dragging', 'drag-over'));
                });

                tbody.addEventListener('dragover', function (e) {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';

                    const row = e.target.closest('tr[data-idx]');
                    tbody.querySelectorAll('tr.drag-over').forEach(tr => tr.classList.remove('drag-over'));
                    if (row && parseInt(row.dataset.idx, 10) !== dragIdx) {
                        row.classList.add('drag-over');
                    }
                });

                tbody.addEventListener('drop', function (e) {
                    e.preventDefault();

                    const targetRow = e.target.closest('tr[data-idx]');
                    tbody.querySelectorAll('tr.drag-over').forEach(tr => tr.classList.remove('drag-over'));

                    if (dragIdx === null || !targetRow) return;

                    const targetIdx = parseInt(targetRow.dataset.idx, 10);
                    if (isNaN(targetIdx) || targetIdx === dragIdx) return;

                    // Az items tömb átrendezése
                    const [moved] = items.splice(dragIdx, 1);
                    items.splice(targetIdx, 0, moved);

                    dragIdx = null;

                    renderItems();
                    syncItemsJson();
                });
            })();

            function formatMoney(value) {
                const n = Number(value);
                if (!Number.isFinite(n)) return '0';
                return String(Math.round(n));
            }

            function addProductAsItem(product) {
                const unitAbbrev = product.unit_abbreviation ?? '';

                const vatPercent = Number(product.tax_value ?? 0);
                const gross = Number(product.effective_gross_price ?? product.gross_price ?? 0);
                const net = vatPercent > 0 ? (gross / (1 + vatPercent / 100)) : gross;
                const packQty = Number(product.unit_qty || 0);
                const defaultQty = Number.isFinite(packQty) && packQty > 0 ? packQty : 1;

                const item = {
                    product_id: product.id,
                    image_url: product.image_url ?? null,
                    name: product.title,
                    quantity: defaultQty,
                    unit: unitAbbrev || 'db',
                    net_price: Number.isFinite(net) ? Math.round(net * 100) / 100 : null,
                    vat_percent: Number.isFinite(vatPercent) ? vatPercent : null,
                    gross_price: Number.isFinite(gross) ? Math.round(gross * 100) / 100 : null,
                    note: '',
                    unit_qty: Number(product.unit_qty || 0),
                    available_quantity: (product.available_quantity === null || product.available_quantity === undefined)
                        ? null
                        : Number(product.available_quantity),
                };

                items.push(item);
                renderItems();
                syncItemsJson();
            }

            let searchTimeout = null;
            $('#product_search').on('input', function () {
                const q = $(this).val().trim();
                clearTimeout(searchTimeout);
                if (q.length < 2) {
                    $('#product_search_results').empty();
                    return;
                }

                const warehouseId = String($('#warehouse_id').val() || '').trim();
                if (!warehouseId) {
                    $('#product_search_results').empty();
                    return;
                }

                searchTimeout = setTimeout(() => {
                    $.ajax({
                        url: `${window.appConfig.APP_URL}admin/termekek/search?q=${encodeURIComponent(q)}&warehouse_id=${encodeURIComponent(warehouseId)}&show_partner_prices=1${partnerCustomerId ? '&customer_id=' + encodeURIComponent(partnerCustomerId) : ''}`,
                        method: 'GET',
                        success: function (resp) {
                            const results = resp?.products ?? [];
                            const container = $('#product_search_results');
                            container.empty();

                            const docWarehouseId = Number(warehouseId);

                            results.forEach(p => {
                                const unitQty = Number(p.unit_qty);
                                const unitText = (p.unit_abbreviation || p.unit_name)
                                    ? escapeHtml(p.unit_abbreviation || p.unit_name)
                                    : '';
                                const packagingLabel = Number.isFinite(unitQty) && unitQty > 1
                                    ? ` (kiszerelés: ${escapeHtml(unitQty)}${unitText ? ' ' + unitText : ''})`
                                    : '';

                                const warehouses = (Array.isArray(p.warehouses) ? p.warehouses : [])
                                    .filter(w => Number(w.id) === docWarehouseId);

                                const productItem = $(
                                    `<div class="list-group-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center gap-2">
                                                ${p.image_url ? `<img src="${escapeHtml(p.image_url)}" class="item-thumb" alt="">` : ''}
                                                <div>
                                                    <strong>${escapeHtml(p.title)}</strong>
                                                    ${packagingLabel}
                                                </div>
                                            </div>
                                            <div class="text-muted">
                                                ${formatMoney(p.effective_gross_price ?? p.gross_price ?? 0)} HUF
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-1 mt-1 product-warehouses"></div>
                                    </div>`
                                );

                                const warehousesContainer = productItem.find('.product-warehouses');
                                const isStockTracked = p.stock_tracking !== false && p.stock_tracking !== 0 && p.stock_tracking !== '0';

                                if (!isStockTracked) {
                                    const addButton = $(
                                        `<button type="button" class="btn btn-outline-secondary text-dark" style="font-size: 0.7rem; padding: 0.05rem 0.45rem; line-height: 1.4;">Hozzáadás</button>`
                                    );

                                    addButton.on('click', function (e) {
                                        e.preventDefault();
                                        e.stopPropagation();

                                        addProductAsItem({
                                            ...p,
                                            available_quantity: null,
                                        });

                                        $('#product_search').val('');
                                        $('#product_search_results').empty();
                                        $('#product_search').trigger('focus');
                                    });

                                    warehousesContainer.append(addButton);
                                } else {
                                    if (warehouses.length === 0) {
                                        warehousesContainer.append(
                                            `<span class="badge text-bg-secondary">nincs készletinformáció</span>`
                                        );
                                    }

                                    warehouses.forEach(warehouse => {
                                        const quantity = Number(warehouse.quantity ?? 0);
                                        const isAvailable = Number.isFinite(quantity) && quantity > 0;
                                        const quantityText = Number.isFinite(quantity) ? String(quantity) : '0';

                                        const warehouseButton = $(
                                            `<button type="button" class="btn btn-outline-secondary ${isAvailable ? 'text-dark' : ''}" style="font-size: 0.7rem; padding: 0.05rem 0.45rem; line-height: 1.4;" ${!isAvailable ? 'disabled aria-disabled="true"' : ''}>
                                                ${escapeHtml(warehouse.name)}
                                                <span class="ms-1 text-muted">(${escapeHtml(quantityText)})</span>
                                            </button>`
                                        );

                                        if (isAvailable) {
                                            warehouseButton.on('click', function (e) {
                                                e.preventDefault();
                                                e.stopPropagation();

                                                addProductAsItem({
                                                    ...p,
                                                    available_quantity: quantity,
                                                });

                                                $('#product_search').val('');
                                                $('#product_search_results').empty();
                                                $('#product_search').trigger('focus');
                                            });
                                        }

                                        warehousesContainer.append(warehouseButton);
                                    });
                                }

                                container.append(productItem);
                            });
                        },
                        error: function () {
                            $('#product_search_results').empty();
                        }
                    });
                }, 250);
            });

            $('#delivery_note_items_table').on('input', '.item-name, .item-qty, .item-unit, .item-vat-percent, .item-gross-price, .item-note', function () {
                const tr = $(this).closest('tr');
                const idx = Number(tr.data('idx'));
                const item = items[idx];
                if (!item) return;

                const $qty = tr.find('.item-qty');
                let qty = Number($qty.val()) || 0;

                const maxQty = (item.available_quantity === null || item.available_quantity === undefined)
                    ? null
                    : Number(item.available_quantity);
                if (Number.isFinite(maxQty) && qty > maxQty) {
                    qty = maxQty;
                    $qty.val(String(qty));
                }

                item.quantity = qty;
                item.name = String(tr.find('.item-name').val() ?? '').trim() || item.name;
                item.unit = String(tr.find('.item-unit').val() || '').trim();

                const vatRaw = String(tr.find('.item-vat-percent').val() || '').trim();
                const grossRaw = String(tr.find('.item-gross-price').val() || '').trim();

                item.vat_percent = vatRaw !== '' && Number.isFinite(Number(vatRaw)) ? Number(vatRaw) : null;
                item.note = String(tr.find('.item-note').val() || '').trim();

                item.gross_price = grossRaw !== '' && Number.isFinite(Number(grossRaw)) ? Number(grossRaw) : null;

                if (item.gross_price !== null && item.vat_percent !== null) {
                    const net = Number(item.gross_price) / (1 + Number(item.vat_percent) / 100);
                    item.net_price = Number.isFinite(net) ? Math.round(net * 100) / 100 : null;
                } else {
                    item.net_price = null;
                }

                const netText = item.net_price !== null && Number.isFinite(Number(item.net_price))
                    ? String(Math.round(Number(item.net_price) * 100) / 100)
                    : '';
                tr.find('.item-net-price-display').text(netText);

                syncItemsJson();
            });

            $('#delivery_note_items_table').on('click', '.item-remove', function () {
                const tr = $(this).closest('tr');
                const idx = Number(tr.data('idx'));
                if (!Number.isFinite(idx)) return;
                items.splice(idx, 1);
                renderItems();
                syncItemsJson();
            });

            resetPreview();
        });

    </script>
@endsection
