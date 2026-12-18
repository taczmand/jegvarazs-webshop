@extends('layouts.shop')

@section('title', $survey->title . ' - Kérdőív')

@section('hero')
    @include('partials.hero', ['extra_class' => 'hero-normal'])
@endsection

@section('content')
    @include('partials.breadcrumbs', ['breadcrumbs' => [
        'page_title' => 'Kérdőív',
        'nav' => [
            ['title' => 'Főoldal', 'url' => route('index')],
            ['title' => 'Kérdőív', 'url' => route('satisfaction-surveys.show', $survey)],
        ],
    ]])

    <section class="satisfaction-survey py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-9 col-xl-8">
                    <div class="card border-0 shadow-sm rounded-lg">
                        <div class="card-body p-4 p-md-5">
                            <div class="mb-4 pb-3 border-bottom">
                                <h1 class="h2 mb-3">{{ $survey->title }}</h1>
                                @if($survey->description)
                                    <div class="text-muted">{!! nl2br(e($survey->description)) !!}</div>
                                @endif
                            </div>

                            @if(session('success'))
                                <div class="alert alert-success mb-4" role="alert">
                                    <strong>Köszönjük!</strong> A kérdőív kitöltését rögzítettük.
                                </div>
                                @if(config('services.google.review_url'))
                                    <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center mb-4" role="alert">
                                        <div class="flex-grow-1 mb-3 mb-md-0">
                                            <strong>Elégedett volt a szolgáltatásunkkal?</strong><br>
                                            Mondja el véleményét a Google felületén is – ez sokat segít nekünk!
                                        </div>
                                        <a href="{{ config('services.google.review_url') }}" target="_blank" rel="noopener noreferrer" class="site-btn ml-md-3">Értékelés a Google-on</a>
                                    </div>
                                @endif
                                <a href="{{ route('index') }}" class="site-btn">Vissza a főoldalra</a>
                            @elseif($survey->questions->isEmpty())
                                <div class="alert alert-warning mb-0" role="alert">
                                    Ehhez a kérdőívhez jelenleg nem tartoznak megjeleníthető kérdések.
                                </div>
                            @else
                                @if($errors->any())
                                    <div class="alert alert-danger" role="alert">
                                        <strong>Kérjük, ellenőrizze a megadott válaszokat.</strong>
                                        <ul class="mb-0 mt-2 pl-4">
                                            @foreach($errors->all() as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                <form action="{{ route('satisfaction-surveys.store', $survey) }}" method="POST" id="satisfaction-survey-form">
                                    @csrf
                                    @if(!empty($worksheet))
                                        <input type="hidden" name="worksheet_id" value="{{ $worksheet->id }}">
                                    @endif

                                    @foreach($survey->questions as $question)
                                        @php
                                            $errorKey = 'answers.' . $question->id;
                                            $oldAnswer = old($errorKey);
                                        @endphp

                                        <fieldset class="survey-question mb-4 p-3 p-md-4 border rounded">
                                            <legend class="h5 w-auto px-2 mb-3">
                                                {{ $loop->iteration }}. {{ $question->question_text }}
                                                @if($question->required)
                                                    <span class="text-danger" aria-label="kötelező">*</span>
                                                @endif
                                            </legend>

                                            @if($question->type === 'scale')
                                                <div class="d-flex flex-wrap survey-scale" role="radiogroup">
                                                    @for($value = 1; $value <= 5; $value++)
                                                        <div class="form-check form-check-inline mr-4 mb-2">
                                                            <input
                                                                class="form-check-input"
                                                                type="radio"
                                                                name="answers[{{ $question->id }}]"
                                                                id="question_{{ $question->id }}_{{ $value }}"
                                                                value="{{ $value }}"
                                                                {{ (string) $oldAnswer === (string) $value ? 'checked' : '' }}
                                                                {{ $question->required && $value === 1 ? 'required' : '' }}
                                                            >
                                                            <label class="form-check-label" for="question_{{ $question->id }}_{{ $value }}">
                                                                {{ $value }}
                                                            </label>
                                                        </div>
                                                    @endfor
                                                </div>
                                                <small class="form-text text-muted">1 – legrosszabb, 5 – legjobb</small>
                                            @elseif($question->type === 'yesno')
                                                <div role="radiogroup">
                                                    @foreach(['1' => 'Igen', '0' => 'Nem'] as $value => $label)
                                                        <div class="form-check form-check-inline mr-4">
                                                            <input
                                                                class="form-check-input"
                                                                type="radio"
                                                                name="answers[{{ $question->id }}]"
                                                                id="question_{{ $question->id }}_{{ $value }}"
                                                                value="{{ $value }}"
                                                                {{ (string) $oldAnswer === (string) $value ? 'checked' : '' }}
                                                                {{ $question->required && $value === '1' ? 'required' : '' }}
                                                            >
                                                            <label class="form-check-label" for="question_{{ $question->id }}_{{ $value }}">
                                                                {{ $label }}
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @elseif($question->type === 'choice')
                                                <div role="radiogroup">
                                                    @foreach($question->options ?? [] as $index => $option)
                                                        <div class="form-check mb-2">
                                                            <input
                                                                class="form-check-input"
                                                                type="radio"
                                                                name="answers[{{ $question->id }}]"
                                                                id="question_{{ $question->id }}_choice_{{ $index }}"
                                                                value="{{ $option }}"
                                                                {{ (string) $oldAnswer === (string) $option ? 'checked' : '' }}
                                                                {{ $question->required && $index === 0 ? 'required' : '' }}
                                                            >
                                                            <label class="form-check-label" for="question_{{ $question->id }}_choice_{{ $index }}">
                                                                {{ $option }}
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @else
                                                <textarea
                                                    class="form-control"
                                                    name="answers[{{ $question->id }}]"
                                                    rows="4"
                                                    maxlength="2000"
                                                    {{ $question->required ? 'required' : '' }}
                                                    placeholder="Írja ide a válaszát..."
>{{ $oldAnswer }}</textarea>
                                            @endif

                                            @error($errorKey)
                                                <div class="text-danger small mt-2">{{ $message }}</div>
                                            @enderror
                                        </fieldset>
                                    @endforeach

                                    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between mt-4">
                                        <small class="text-muted mb-3 mb-md-0">
                                            A <span class="text-danger">*</span> jelölt kérdések megválaszolása kötelező.
                                        </small>
                                        <button
                                            type="submit"
                                            class="g-recaptcha site-btn"
                                            data-sitekey="{{ config('services.recaptcha.site_key') }}"
                                            data-callback="onSatisfactionSurveySubmit"
                                            data-action="satisfaction_survey"
                                        >
                                            Kérdőív elküldése
                                        </button>
                                    </div>

                                    @error('recaptcha')
                                        <div class="text-danger small mt-2">{{ $message }}</div>
                                    @enderror
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script>
        function onSatisfactionSurveySubmit() {
            const form = document.getElementById('satisfaction-survey-form');

            if (!form) {
                return;
            }

            if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
                return;
            }

            form.submit();
        }
    </script>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
@endsection
