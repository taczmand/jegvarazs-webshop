<?php

namespace App\Http\Controllers;

use App\Models\SatisfactionSurvey;
use App\Models\SatisfactionSurveyAnswer;
use App\Models\SatisfactionSurveyQuestion;
use App\Models\SatisfactionSurveyResponse;
use App\Models\Worksheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SatisfactionSurveyController extends Controller
{
    public function index(): RedirectResponse
    {
        $survey = SatisfactionSurvey::query()
            ->where('active', true)
            ->latest('id')
            ->firstOrFail();

        return redirect()->route('satisfaction-surveys.show', $survey);
    }

    public function show(Request $request, SatisfactionSurvey $satisfactionSurvey): View
    {
        abort_unless($satisfactionSurvey->active, 404);

        $satisfactionSurvey->load('questions');

        $worksheetId = $request->query('worksheet_id');
        $worksheet = is_numeric($worksheetId) ? Worksheet::find((int) $worksheetId) : null;

        return view('pages.satisfaction-survey', [
            'survey' => $satisfactionSurvey,
            'worksheet' => $worksheet,
        ]);
    }

    public function store(Request $request, SatisfactionSurvey $satisfactionSurvey): RedirectResponse
    {
        abort_unless($satisfactionSurvey->active, 404);

        if (!$this->passesRecaptcha($request)) {
            throw ValidationException::withMessages([
                'recaptcha' => 'A robotellenőrzés sikertelen. Kérjük, próbálja meg újra.',
            ]);
        }

        $questions = $satisfactionSurvey->questions()->get();
        abort_if($questions->isEmpty(), 404);

        $rules = [
            'answers' => ['required', 'array'],
        ];
        $attributes = [
            'answers' => 'válaszok',
        ];

        foreach ($questions as $question) {
            $field = 'answers.' . $question->id;
            $required = $question->required ? 'required' : 'nullable';

            $rules[$field] = match ($question->type) {
                'scale' => [$required, 'integer', 'min:1', 'max:5'],
                'yesno' => [$required, Rule::in(['1', '0'])],
                'text' => [$required, 'string', 'max:2000'],
                'choice' => [$required, 'string', Rule::in($question->options ?? [])],
                default => [$required, 'string', 'max:2000'],
            };

            $attributes[$field] = '„' . $question->question_text . '” kérdés';
        }

        $validated = Validator::make($request->all(), $rules, [
            'required' => 'A(z) :attribute megválaszolása kötelező.',
            'in' => 'A(z) :attribute mező értéke érvénytelen.',
            'integer' => 'A(z) :attribute mező értéke érvénytelen.',
            'min' => 'A(z) :attribute mező értéke érvénytelen.',
            'max' => 'A(z) :attribute mező túl hosszú vagy érvénytelen.',
        ], $attributes)->validate();

        $submittedAnswers = array_filter(
            $validated['answers'] ?? [],
            fn ($answer) => $answer !== null && $answer !== ''
        );

        if (count($submittedAnswers) === 0) {
            throw ValidationException::withMessages([
                'answers' => 'Legalább egy kérdést meg kell válaszolni a kérdőív elküldéséhez.',
            ]);
        }

        $worksheetId = $request->input('worksheet_id');
        $worksheet = is_numeric($worksheetId) ? Worksheet::find((int) $worksheetId) : null;

        DB::transaction(function () use ($validated, $questions, $satisfactionSurvey, $worksheet) {
            $customer = Auth::guard('customer')->user();

            // Munkalap erősebb kapcsolat: ha az e-mailben kapott linkről érkezett, ahhoz kötjük
            $related = $worksheet ?? $customer;

            $response = SatisfactionSurveyResponse::create([
                'satisfaction_survey_id' => $satisfactionSurvey->id,
                'related_type' => $related?->getMorphClass(),
                'related_id' => $related?->getKey(),
                'submitted_at' => now(),
            ]);

            foreach ($questions as $question) {
                $answer = $validated['answers'][$question->id] ?? null;

                if ($answer === null || $answer === '') {
                    continue;
                }

                [$answerValue, $answerText] = $this->normalizeAnswer($question, $answer);

                SatisfactionSurveyAnswer::create([
                    'satisfaction_survey_response_id' => $response->id,
                    'satisfaction_survey_question_id' => $question->id,
                    'answer_value' => $answerValue,
                    'answer_text' => $answerText,
                ]);
            }
        });

        return redirect()
            ->route('satisfaction-surveys.show', $satisfactionSurvey)
            ->with('success', 'Köszönjük, a kérdőív kitöltését rögzítettük.');
    }

    protected function passesRecaptcha(Request $request): bool
    {
        $token = $request->input('g-recaptcha-response');
        $secret = (string) config('services.recaptcha.secret', '');

        if (!is_string($token) || $token === '' || $secret === '') {
            return false;
        }

        try {
            $data = Http::timeout(10)
                ->asForm()
                ->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ])
                ->json();
        } catch (\Throwable) {
            return false;
        }

        return ($data['success'] ?? false) === true
            && ($data['action'] ?? null) === 'satisfaction_survey'
            && (float) ($data['score'] ?? 0) >= (float) config('services.recaptcha.minimum_score', 0.5);
    }

    protected function normalizeAnswer(SatisfactionSurveyQuestion $question, mixed $answer): array
    {
        return match ($question->type) {
            'scale' => [(string) $answer, (string) $answer],
            'yesno' => [(string) $answer, (string) $answer === '1' ? 'Igen' : 'Nem'],
            'choice' => [(string) $answer, (string) $answer],
            default => [null, (string) $answer],
        };
    }
}
