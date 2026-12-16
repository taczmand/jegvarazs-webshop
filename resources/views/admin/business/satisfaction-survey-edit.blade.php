@extends('layouts.admin')

@section('content')

    <div class="container p-0">

        <div class="d-flex justify-content-between align-items-center mb-3 pb-2">
            <h2 class="color-dark-blue mb-0">Ügyvitel / Elégedettségi kérdőív szerkesztése</h2>
            <a href="{{ route('admin.satisfaction-surveys.index') }}" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-1"></i> Vissza a listához
            </a>
        </div>

        {{-- Kérdőív alapadatok --}}
        <div class="rounded-xl bg-white shadow-lg p-4 mb-4">
            <h4 class="mb-3">Alapadatok</h4>

            @if(auth('admin')->user()->can('edit-satisfaction-survey'))
                <form id="surveyEditForm">
                    <div class="mb-3">
                        <label for="title" class="form-label">Cím</label>
                        <input type="text" class="form-control" id="title" name="title" value="{{ $survey->title }}" required>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Leírás / bevezető szöveg</label>
                        <textarea class="form-control" id="description" name="description" rows="3">{{ $survey->description }}</textarea>
                    </div>
                    <div class="mb-3">
                        <label for="trigger" class="form-label">Trigger esemény</label>
                        <select class="form-select" id="trigger" name="trigger">
                            <option value="">– Nincs (manuális / egyéb) –</option>
                            @foreach($triggerOptions as $value => $label)
                                <option value="{{ $value }}" {{ $survey->trigger?->value === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">Az esemény, ami kiváltja a kérdőív kiküldését.</small>
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="active" name="active" value="1" {{ $survey->active ? 'checked' : '' }}>
                        <label class="form-check-label" for="active">Aktív</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Mentés</button>
                </form>
            @else
                <div class="alert alert-warning" role="alert">
                    <i class="fa-solid fa-exclamation-triangle me-2"></i> Nincs jogosultságod a kérdőív szerkesztéséhez.
                </div>
            @endif
        </div>

        {{-- Kérdések --}}
        <div class="rounded-xl bg-white shadow-lg p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0">Kérdések</h4>
                @if(auth('admin')->user()->can('edit-satisfaction-survey'))
                    <button class="btn btn-success" id="addQuestion"><i class="fas fa-plus me-1"></i> Új kérdés</button>
                @endif
            </div>

            <div id="questionsList">
                @forelse($survey->questions as $question)
                    <div class="card mb-2 question-item" data-id="{{ $question->id }}">
                        <div class="card-body d-flex align-items-center gap-2 py-2">
                            @if(auth('admin')->user()->can('edit-satisfaction-survey'))
                                <span class="drag-handle text-gray-500" style="cursor: grab;" title="Húzd a sorrendezéshez">
                                    <i class="fas fa-grip-vertical"></i>
                                </span>
                            @endif
                            <div class="flex-grow-1">
                                <div class="fw-bold">{{ $loop->iteration }}. {{ $question->question_text }}</div>
                                <small class="text-muted">
                                    {{ $question->type_label }}
                                    @if($question->required)
                                        · Kötelező
                                    @endif
                                    @if($question->type === 'choice' && is_array($question->options))
                                        · Opciók: {{ implode(', ', $question->options) }}
                                    @endif
                                </small>
                            </div>
                            @if(auth('admin')->user()->can('edit-satisfaction-survey'))
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-primary edit-question"
                                            data-id="{{ $question->id }}"
                                            data-text="{{ $question->question_text }}"
                                            data-type="{{ $question->type }}"
                                            data-options="{{ $question->type === 'choice' && is_array($question->options) ? implode("\n", $question->options) : '' }}"
                                            data-required="{{ $question->required ? 1 : 0 }}"
                                            title="Szerkesztés">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-sm btn-danger delete-question" data-id="{{ $question->id }}" title="Törlés">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="alert alert-info mb-0" id="noQuestionsAlert">
                        Még nincs kérdés hozzáadva ehhez a kérdőívhez.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Kérdés modal --}}
    <div class="modal fade" id="questionModal" tabindex="-1" aria-labelledby="questionModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="questionForm">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="questionModalLabel">Kérdés szerkesztése</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Bezárás"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="question_id" name="question_id">
                        <div class="mb-3">
                            <label for="question_text" class="form-label">Kérdés szövege</label>
                            <textarea class="form-control" id="question_text" name="question_text" rows="2" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="type" class="form-label">Típus</label>
                            <select class="form-select" id="type" name="type" required>
                                @foreach($questionTypes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3" id="optionsWrapper" style="display: none;">
                            <label for="options_text" class="form-label">Válaszlehetőségek (soronként egy)</label>
                            <textarea class="form-control" id="options_text" name="options_text" rows="4" placeholder="pl.&#10;Nagyon elégedett&#10;Elégedett&#10;Semleges&#10;Elégedetlen"></textarea>
                        </div>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="required" name="required" value="1" checked>
                            <label class="form-check-label" for="required">Kötelező megválaszolni</label>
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
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <script type="module">
        document.addEventListener('DOMContentLoaded', () => {
            const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const surveyId = {{ $survey->id }};
            const baseUrl = `{{ url('/admin/ugyvitel/elejedettsegi-kerdoivek') }}/${surveyId}`;

            async function apiFetch(url, method, body) {
                const options = {
                    method,
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    }
                };

                if (body instanceof FormData) {
                    if (method !== 'POST') {
                        body.append('_method', method);
                        options.method = 'POST';
                    }
                    options.body = body;
                } else if (body) {
                    options.headers['Content-Type'] = 'application/json';
                    if (method !== 'POST' && method !== 'GET') {
                        // Laravel támogatja a natív PUT/DELETE-t is JSON-nal
                    }
                    options.body = JSON.stringify(body);
                }

                const response = await fetch(url, options);
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.message || 'Hiba történt a művelet során.');
                }
                return data;
            }

            // --- Kérdőív alapadatok mentése ---
            const editForm = document.getElementById('surveyEditForm');
            if (editForm) {
                editForm.addEventListener('submit', function (e) {
                    e.preventDefault();

                    apiFetch(baseUrl, 'PUT', {
                        title: document.getElementById('title').value,
                        description: document.getElementById('description').value,
                        active: document.getElementById('active').checked ? 1 : 0,
                        trigger: document.getElementById('trigger').value || null,
                    })
                        .then(data => showToast(data.message, 'success'))
                        .catch(error => showToast(error.message, 'error'));
                });
            }

            // --- Kérdés modal ---
            const questionModal = new bootstrap.Modal(document.getElementById('questionModal'));
            const questionForm = document.getElementById('questionForm');
            const typeSelect = document.getElementById('type');
            const optionsWrapper = document.getElementById('optionsWrapper');

            function toggleOptions() {
                optionsWrapper.style.display = typeSelect.value === 'choice' ? '' : 'none';
            }

            typeSelect.addEventListener('change', toggleOptions);

            const addButton = document.getElementById('addQuestion');
            if (addButton) {
                addButton.addEventListener('click', () => {
                    questionForm.reset();
                    document.getElementById('question_id').value = '';
                    document.getElementById('questionModalLabel').textContent = 'Új kérdés hozzáadása';
                    toggleOptions();
                    questionModal.show();
                });
            }

            // Kérdés szerkesztése gombok
            document.querySelectorAll('.edit-question').forEach(button => {
                button.addEventListener('click', () => {
                    questionForm.reset();
                    document.getElementById('question_id').value = button.dataset.id;
                    document.getElementById('question_text').value = button.dataset.text;
                    typeSelect.value = button.dataset.type;
                    document.getElementById('options_text').value = button.dataset.options;
                    document.getElementById('required').checked = button.dataset.required === '1';
                    document.getElementById('questionModalLabel').textContent = 'Kérdés szerkesztése';
                    toggleOptions();
                    questionModal.show();
                });
            });

            // Kérdés mentése (új vagy szerkesztés)
            questionForm.addEventListener('submit', function (e) {
                e.preventDefault();

                const questionId = document.getElementById('question_id').value;
                const isEdit = questionId !== '';

                const formData = new FormData();
                formData.append('question_text', document.getElementById('question_text').value);
                formData.append('type', typeSelect.value);
                formData.append('options_text', document.getElementById('options_text').value);
                formData.append('required', document.getElementById('required').checked ? 1 : 0);

                const url = isEdit ? `${baseUrl}/kerdesek/${questionId}` : `${baseUrl}/kerdesek`;
                const method = isEdit ? 'PUT' : 'POST';

                apiFetch(url, method, formData)
                    .then(() => {
                        questionModal.hide();
                        window.location.reload();
                    })
                    .catch(error => showToast(error.message, 'error'));
            });

            // Kérdés törlése
            document.querySelectorAll('.delete-question').forEach(button => {
                button.addEventListener('click', () => {
                    if (!confirm('Biztosan törlöd ezt a kérdést?')) {
                        return;
                    }

                    apiFetch(`${baseUrl}/kerdesek/${button.dataset.id}`, 'DELETE')
                        .then(data => {
                            showToast(data.message, 'success');
                            window.location.reload();
                        })
                        .catch(error => showToast(error.message, 'error'));
                });
            });

            // --- Drag & drop sorrend ---
            const questionsList = document.getElementById('questionsList');
            if (questionsList && typeof Sortable !== 'undefined') {
                new Sortable(questionsList, {
                    handle: '.drag-handle',
                    animation: 150,
                    onEnd: function () {
                        const order = Array.from(questionsList.querySelectorAll('.question-item'))
                            .map(el => parseInt(el.dataset.id));

                        apiFetch(`${baseUrl}/kerdesek/sorrend`, 'POST', { order })
                            .then(() => {
                                // Sorszámok frissítése a felületen
                                questionsList.querySelectorAll('.question-item').forEach((el, index) => {
                                    const titleDiv = el.querySelector('.fw-bold');
                                    if (titleDiv) {
                                        titleDiv.textContent = titleDiv.textContent.replace(/^\d+\./, (index + 1) + '.');
                                    }
                                });
                                showToast('Sorrend mentve.', 'success');
                            })
                            .catch(error => showToast(error.message, 'error'));
                    }
                });
            }
        });
    </script>
@endsection
