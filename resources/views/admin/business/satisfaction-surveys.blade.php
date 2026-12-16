@extends('layouts.admin')

@section('content')

    <div class="container p-0">

        <div class="d-flex justify-content-between align-items-center mb-3 pb-2">
            <h2 class="color-dark-blue mb-0">Ügyvitel / Elégedettségi kérdőívek</h2>
            @if(auth('admin')->user()->can('create-satisfaction-survey'))
                <button class="btn btn-success" id="addSurvey"><i class="fas fa-plus me-1"></i> Új kérdőív</button>
            @endif
        </div>

        <div class="rounded-xl bg-white shadow-lg p-4">

            @if(auth('admin')->user()->can('view-satisfaction-surveys'))

                <div class="filters d-flex flex-wrap gap-2 mb-3 align-items-center">
                    <div class="filter-group">
                        <i class="fa-solid fa-filter text-gray-500"></i>
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <input type="text" placeholder="ID" class="filter-input form-control" data-column="0">
                    </div>

                    <div class="filter-group flex-grow-1 flex-md-shrink-0">
                        <input type="text" placeholder="Cím" class="filter-input form-control" data-column="1">
                    </div>
                </div>

                <table class="table table-bordered display responsive nowrap" id="surveysTable" style="width:100%">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th data-priority="1">Cím</th>
                        <th>Kérdések száma</th>
                        <th>Kitöltések</th>
                        <th>Státusz</th>
                        <th>Létrehozva</th>
                        <th data-priority="2">Műveletek</th>
                    </tr>
                    </thead>
                </table>
            @else
                <div class="alert alert-warning" role="alert">
                    <i class="fa-solid fa-exclamation-triangle me-2"></i> Nincs jogosultságod a kérdőívek megtekintésére.
                </div>
            @endif
        </div>
    </div>


    <div class="modal fade" id="surveyModal" tabindex="-1" aria-labelledby="surveyModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="surveyForm">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="surveyModalLabel">Új kérdőív létrehozása</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="survey_id" name="id">
                        <div class="mb-3">
                            <label for="title" class="form-label">Cím</label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Leírás / bevezető szöveg</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="trigger" class="form-label">Trigger esemény</label>
                            <select class="form-select" id="trigger" name="trigger">
                                <option value="">– Nincs (manuális / egyéb) –</option>
                                @foreach($triggerOptions as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">Az esemény, ami kiváltja a kérdőív kiküldését.</small>
                        </div>
                        <div class="mb-3">
                            <label for="active" class="form-label">Aktív</label>
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" id="active" name="active" value="1" checked>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary save-btn">Mentés</button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Mégse</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
    <script type="module">
        document.addEventListener('DOMContentLoaded', () => {
            const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            const table = $('#surveysTable').DataTable({
                language: {
                    url: '/lang/datatables/hu.json'
                },
                processing: true,
                serverSide: true,
                ajax: '{{ route('admin.satisfaction-surveys.data') }}',
                columns: [
                    { data: 'id' },
                    { data: 'title' },
                    { data: 'questions_count', orderable: false, searchable: false },
                    { data: 'responses_count', orderable: false, searchable: false },
                    { data: 'active' },
                    { data: 'created_at' },
                    { data: 'action', orderable: false, searchable: false }
                ],
                order: [[0, 'desc']]
            });

            document.querySelectorAll('.filter-input').forEach(function (input) {
                input.addEventListener('change', handleFilter);
                input.addEventListener('keyup', handleFilter);
            });

            function handleFilter(event) {
                const columnIndex = event.target.getAttribute('data-column');
                table.column(columnIndex).search(event.target.value).draw();
            }

            const modalDOM = document.getElementById('surveyModal');
            const modal = new bootstrap.Modal(modalDOM);
            const form = document.getElementById('surveyForm');

            const addButton = document.getElementById('addSurvey');
            if (addButton) {
                addButton.addEventListener('click', () => {
                    form.reset();
                    form.querySelector('[name="id"]').value = '';
                    modal.show();
                });
            }

            // Új kérdőív mentése → utána átirányítás a szerkesztő oldalra
            form.addEventListener('submit', function (e) {
                e.preventDefault();

                const formData = new FormData(form);

                fetch('{{ route('admin.satisfaction-surveys.store') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json'
                    },
                    body: formData
                })
                    .then(async response => {
                        const data = await response.json();
                        if (!response.ok) {
                            throw new Error(data.message || 'Hiba történt a mentés során.');
                        }
                        return data;
                    })
                    .then(data => {
                        modal.hide();
                        if (data.edit_url) {
                            window.location.href = data.edit_url;
                        } else {
                            table.ajax.reload(null, false);
                        }
                    })
                    .catch(error => {
                        showToast(error.message || 'Ismeretlen hiba történt.', 'error');
                    });
            });

            // Törlés
            $('#surveysTable').on('click', '.delete', function () {
                const id = $(this).data('id');

                if (!confirm('Biztosan törlöd a kérdőívet és az összes kérdését?')) {
                    return;
                }

                fetch(`{{ url('/admin/ugyvitel/elejedettsegi-kerdoivek') }}/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json'
                    }
                })
                    .then(async response => {
                        const data = await response.json();
                        if (!response.ok) {
                            throw new Error(data.message || 'Hiba történt a törlés során.');
                        }
                        return data;
                    })
                    .then(data => {
                        showToast(data.message, 'success');
                        table.ajax.reload(null, false);
                    })
                    .catch(error => {
                        showToast(error.message || 'Ismeretlen hiba történt.', 'error');
                    });
            });
        });
    </script>
@endsection
