@extends('layouts.admin')

@section('title', 'Kérdőív válaszok')

@section('content')
    <div class="container p-0">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 pb-2 gap-2">
            <div>
                <h2 class="color-dark-blue mb-1">Kérdőív válaszok</h2>
                <div class="text-muted">{{ $survey->title }}</div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.satisfaction-surveys.index') }}" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-1"></i> Vissza a kérdőívekhez
                </a>
                @if(auth('admin')->user()->can('edit-satisfaction-survey'))
                    <a href="{{ route('admin.satisfaction-surveys.edit', $survey) }}" class="btn btn-primary">
                        <i class="fas fa-edit me-1"></i> Kérdőív szerkesztése
                    </a>
                @endif
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="rounded-xl bg-white shadow-lg p-3 h-100">
                    <div class="text-muted small text-uppercase fw-bold">Összes kitöltés</div>
                    <div class="h3 mb-0">{{ $stats['total'] }}</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="rounded-xl bg-white shadow-lg p-3 h-100">
                    <div class="text-muted small text-uppercase fw-bold">Hozzárendelt kitöltés</div>
                    <div class="h3 mb-0">{{ $stats['linked'] }}</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="rounded-xl bg-white shadow-lg p-3 h-100">
                    <div class="text-muted small text-uppercase fw-bold">Hozzárendelés nélküli</div>
                    <div class="h3 mb-0">{{ $stats['unlinked'] }}</div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="rounded-xl bg-white shadow-lg p-3 h-100">
                    <div class="text-muted small text-uppercase fw-bold">Utolsó kitöltés</div>
                    <div class="h5 mb-0">
                        @if($stats['latest_submitted_at'])
                            {{ \Illuminate\Support\Carbon::parse($stats['latest_submitted_at'])->format('Y-m-d H:i') }}
                        @else
                            —
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="rounded-xl bg-white shadow-lg p-4">
            @if($responses->isEmpty())
                <div class="text-center py-5">
                    <i class="fas fa-comments fa-3x text-muted mb-3"></i>
                    <h4 class="text-muted">Még nem érkezett kitöltés ehhez a kérdőívhez.</h4>
                </div>
            @else
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-3 gap-2">
                    <h4 class="mb-0">Kitöltések</h4>
                    <div class="text-muted small">
                        {{ $responses->firstItem() }}–{{ $responses->lastItem() }} / {{ $responses->total() }} megjelenítve
                    </div>
                </div>

                <div class="accordion" id="responsesAccordion">
                    @foreach($responses as $response)
                        @php
                            $answersByQuestion = $response->answers->keyBy('satisfaction_survey_question_id');
                            $isFirst = $loop->first;
                        @endphp
                        <div class="accordion-item border rounded mb-3 overflow-hidden">
                            <h2 class="accordion-header" id="responseHeading{{ $response->id }}">
                                <button class="accordion-button {{ $isFirst ? '' : 'collapsed' }}" type="button"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#responseCollapse{{ $response->id }}"
                                        aria-expanded="{{ $isFirst ? 'true' : 'false' }}"
                                        aria-controls="responseCollapse{{ $response->id }}">
                                    <span class="d-flex flex-column flex-lg-row align-items-lg-center gap-lg-3 w-100 pe-3">
                                        <span class="fw-bold">#{{ $response->id }}</span>
                                        <span>
                                            <i class="far fa-clock me-1 text-muted"></i>
                                            {{ $response->submitted_at?->format('Y-m-d H:i') ?? $response->created_at?->format('Y-m-d H:i') ?? '—' }}
                                        </span>
                                        <span>
                                            @if($response->related)
                                                <span class="badge bg-primary me-1">{{ $response->relatedTypeLabel() }}</span>
                                                {{ $response->relatedDisplayName() }}
                                                @if($response->relatedContactItems())
                                                    <span class="text-muted">{{ implode(' · ', $response->relatedContactItems()) }}</span>
                                                @endif
                                            @elseif($response->related_type && $response->related_id)
                                                <span class="badge bg-warning text-dark me-1">{{ $response->relatedTypeLabel() }}</span>
                                                <span class="text-muted">Törölt vagy nem elérhető entitás (#{{ $response->related_id }})</span>
                                            @else
                                                <span class="badge bg-secondary me-1">Nincs hozzárendelve</span>
                                                <span class="text-muted">A kitöltés nem kapcsolódik entitáshoz</span>
                                            @endif
                                        </span>
                                    </span>
                                </button>
                            </h2>
                            <div id="responseCollapse{{ $response->id }}"
                                 class="accordion-collapse collapse {{ $isFirst ? 'show' : '' }}"
                                 aria-labelledby="responseHeading{{ $response->id }}"
                                 data-bs-parent="#responsesAccordion">
                                <div class="accordion-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-striped align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="width: 45%;">Kérdés</th>
                                                    <th>Válasz</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($survey->questions as $question)
                                                    @php
                                                        $answer = $answersByQuestion->get($question->id);
                                                        $displayAnswer = $answer?->answer_text;
                                                        if (($displayAnswer === null || $displayAnswer === '') && $answer) {
                                                            $displayAnswer = $answer->answer_value;
                                                        }
                                                    @endphp
                                                    <tr>
                                                        <td>
                                                            <div class="fw-bold">{{ $loop->iteration }}. {{ $question->question_text }}</div>
                                                            <small class="text-muted">
                                                                {{ \App\Models\SatisfactionSurveyQuestion::TYPES[$question->type] ?? $question->type }}
                                                                @if(!$question->required)
                                                                    · opcionális
                                                                @endif
                                                            </small>
                                                        </td>
                                                        <td>
                                                            @if($displayAnswer !== null && $displayAnswer !== '')
                                                                {!! nl2br(e($displayAnswer)) !!}
                                                            @else
                                                                <span class="text-muted fst-italic">Nem érkezett válasz</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4">
                    {{ $responses->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
