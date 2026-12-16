<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SatisfactionSurveyTrigger;
use App\Http\Controllers\Controller;
use App\Models\SatisfactionSurvey;
use App\Models\SatisfactionSurveyQuestion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class SatisfactionSurveyController extends Controller
{
    public function index()
    {
        return view('admin.business.satisfaction-surveys', [
            'triggerOptions' => SatisfactionSurveyTrigger::options(),
        ]);
    }

    public function data()
    {
        $surveys = SatisfactionSurvey::query()
            ->select(['id', 'title', 'description', 'active', 'created_at'])
            ->withCount(['questions', 'responses']);

        return DataTables::of($surveys)
            ->editColumn('active', function ($survey) {
                return $survey->active ? 'Aktív' : 'Inaktív';
            })
            ->editColumn('created_at', function ($survey) {
                return $survey->created_at?->format('Y-m-d H:i');
            })
            ->addColumn('action', function ($survey) {
                $user = auth('admin')->user();
                $buttons = '';

                if ($user && $user->can('view-satisfaction-surveys')) {
                    $buttons .= '
                        <a class="btn btn-sm btn-info view" href="' . route('admin.satisfaction-surveys.responses', $survey->id) . '" title="Válaszok megtekintése">
                            <i class="fas fa-comments"></i>
                        </a>
                    ';
                }

                if ($user && $user->can('edit-satisfaction-survey')) {
                    $buttons .= '
                        <a class="btn btn-sm btn-primary" href="' . route('admin.satisfaction-surveys.edit', $survey->id) . '" title="Szerkesztés / kérdések">
                            <i class="fas fa-edit"></i>
                        </a>
                    ';
                }

                if ($user && $user->can('delete-satisfaction-survey')) {
                    $buttons .= '
                        <button class="btn btn-sm btn-danger delete" data-id="' . $survey->id . '" title="Törlés">
                            <i class="fas fa-trash"></i>
                        </button>
                    ';
                }

                return $buttons;
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function store(Request $request)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('create-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod kérdőív létrehozásához.'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'active' => 'nullable|boolean',
            'trigger' => ['nullable', 'string', Rule::enum(SatisfactionSurveyTrigger::class)],
        ]);

        $survey = SatisfactionSurvey::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'active' => (bool) ($validated['active'] ?? true),
            'trigger' => $validated['trigger'] ?? null,
        ]);

        return response()->json([
            'message' => 'Kérdőív létrehozva.',
            'survey' => $survey,
            'edit_url' => route('admin.satisfaction-surveys.edit', $survey->id),
        ]);
    }

    public function edit(SatisfactionSurvey $satisfactionSurvey)
    {
        $satisfactionSurvey->load('questions');

        return view('admin.business.satisfaction-survey-edit', [
            'survey' => $satisfactionSurvey,
            'questionTypes' => SatisfactionSurveyQuestion::TYPES,
            'triggerOptions' => SatisfactionSurveyTrigger::options(),
        ]);
    }

    public function responses(SatisfactionSurvey $satisfactionSurvey)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('view-satisfaction-surveys')) {
            abort(403);
        }

        $satisfactionSurvey->load('questions');

        $responses = $satisfactionSurvey->responses()
            ->with(['related', 'answers'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $totalResponses = $satisfactionSurvey->responses()->count();
        $linkedResponses = $satisfactionSurvey->responses()
            ->whereNotNull('related_type')
            ->whereNotNull('related_id')
            ->count();

        $stats = [
            'total' => $totalResponses,
            'linked' => $linkedResponses,
            'unlinked' => $totalResponses - $linkedResponses,
            'latest_submitted_at' => $satisfactionSurvey->responses()->max('submitted_at'),
        ];

        return view('admin.business.satisfaction-survey-responses', [
            'survey' => $satisfactionSurvey,
            'responses' => $responses,
            'stats' => $stats,
        ]);
    }

    public function update(Request $request, SatisfactionSurvey $satisfactionSurvey)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod a kérdőív szerkesztéséhez.'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'active' => 'nullable|boolean',
            'trigger' => ['nullable', 'string', Rule::enum(SatisfactionSurveyTrigger::class)],
        ]);

        $satisfactionSurvey->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'active' => (bool) ($validated['active'] ?? false),
            'trigger' => $validated['trigger'] ?? null,
        ]);

        return response()->json(['message' => 'Mentés sikeres.']);
    }

    public function destroy(SatisfactionSurvey $satisfactionSurvey)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('delete-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod a kérdőív törléséhez.'], 403);
        }

        $satisfactionSurvey->delete();

        return response()->json(['message' => 'Sikeres törlés.']);
    }

    // --- Kérdések kezelése ---

    public function storeQuestion(Request $request, SatisfactionSurvey $satisfactionSurvey)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod kérdés létrehozásához.'], 403);
        }

        $validated = $this->validateQuestion($request);

        $validated['options'] = $this->parseOptions($validated['type'] ?? 'scale', $validated['options_text'] ?? null);

        $maxSort = (int) $satisfactionSurvey->questions()->max('sort_order');

        $question = $satisfactionSurvey->questions()->create([
            'question_text' => $validated['question_text'],
            'type' => $validated['type'],
            'options' => $validated['options'],
            'sort_order' => $maxSort + 1,
            'required' => (bool) ($validated['required'] ?? true),
        ]);

        return response()->json([
            'message' => 'Kérdés hozzáadva.',
            'question' => $question,
        ]);
    }

    public function updateQuestion(Request $request, SatisfactionSurvey $satisfactionSurvey, SatisfactionSurveyQuestion $question)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod a kérdés szerkesztéséhez.'], 403);
        }

        if ((int) $question->satisfaction_survey_id !== (int) $satisfactionSurvey->id) {
            abort(404);
        }

        $validated = $this->validateQuestion($request);

        $question->update([
            'question_text' => $validated['question_text'],
            'type' => $validated['type'],
            'options' => $this->parseOptions($validated['type'], $validated['options_text'] ?? null),
            'required' => (bool) ($validated['required'] ?? false),
        ]);

        return response()->json(['message' => 'Kérdés mentve.']);
    }

    public function destroyQuestion(SatisfactionSurvey $satisfactionSurvey, SatisfactionSurveyQuestion $question)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod a kérdés törléséhez.'], 403);
        }

        if ((int) $question->satisfaction_survey_id !== (int) $satisfactionSurvey->id) {
            abort(404);
        }

        $question->delete();

        return response()->json(['message' => 'Kérdés törölve.']);
    }

    public function reorderQuestions(Request $request, SatisfactionSurvey $satisfactionSurvey)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-satisfaction-survey')) {
            return response()->json(['message' => 'Nincs jogosultságod a sorrend módosításához.'], 403);
        }

        $validated = $request->validate([
            'order' => 'required|array',
            'order.*' => 'integer|exists:satisfaction_survey_questions,id',
        ]);

        foreach ($validated['order'] as $index => $questionId) {
            SatisfactionSurveyQuestion::query()
                ->where('id', (int) $questionId)
                ->where('satisfaction_survey_id', $satisfactionSurvey->id)
                ->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Sorrend mentve.']);
    }

    protected function validateQuestion(Request $request): array
    {
        return $request->validate([
            'question_text' => 'required|string|max:1000',
            'type' => 'required|string|in:' . implode(',', array_keys(SatisfactionSurveyQuestion::TYPES)),
            'options_text' => 'nullable|string|max:2000',
            'required' => 'nullable|boolean',
        ]);
    }

    protected function parseOptions(string $type, ?string $optionsText): ?array
    {
        if ($type !== 'choice') {
            return null;
        }

        $options = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $optionsText))));

        return count($options) > 0 ? $options : null;
    }
}
