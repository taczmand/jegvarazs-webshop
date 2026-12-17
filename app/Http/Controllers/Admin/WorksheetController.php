<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SatisfactionSurveyTrigger;
use App\Http\Controllers\Controller;
use App\Mail\SatisfactionSurveyInvitation;
use App\Mail\WorksheetToCustomer;
use App\Models\Appointment;
use App\Models\SatisfactionSurvey;
use App\Models\AutomatedEmail;
use App\Models\Category;
use App\Models\Client;
use App\Models\ClientAddress;
use App\Models\Worksheet;
use App\Models\User;
use App\Models\Contract;
use App\Models\CashReceipt;
use App\Models\SalesInvoice;
use App\Models\WorksheetImage;
use App\Models\WorksheetProduct;
use App\Models\WorksheetWorker;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;

class WorksheetController extends Controller
{
    protected $user = null;
    public function __construct()
    {
        $this->user = Auth::guard('admin')->user();
    }

    /**
     * Elégedettségi kérdőív meghívó küldése, ha van aktív, worksheet_completed triggerű kérdőív
     * és a munkalaphoz tartozik érvényes e-mail cím.
     */
    private function sendSatisfactionSurveyInvitation(Worksheet $worksheet): void
    {
        $email = is_string($worksheet->email) ? trim($worksheet->email) : null;

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $survey = SatisfactionSurvey::query()
            ->where('active', true)
            ->where('trigger', SatisfactionSurveyTrigger::WorksheetCompleted->value)
            ->latest('id')
            ->first();

        if (!$survey) {
            return;
        }

        try {
            Mail::to($email)->send(new SatisfactionSurveyInvitation($survey, $worksheet));
        } catch (\Exception $e) {
            \Log::error('Elégedettségi kérdőív e-mail küldési hiba: ' . $e->getMessage());
        }
    }

    private function syncWorksheetCashReceipt(Worksheet $worksheet, ?string $receivedDateOverride = null, ?int $receivedByUserIdOverride = null): void
    {
        $isCash = $worksheet->payment_method === 'cash' && is_numeric($worksheet->payment_amount) && (int) $worksheet->payment_amount > 0;

        if (!$isCash) {
            return;
        }

        if ($worksheet->work_status !== 'Kész') {
            return;
        }

        $receivedByUserId = $receivedByUserIdOverride;
        if (!$receivedByUserId) {
            $workerIds = $worksheet->workers()->pluck('users.id')->all();
            if (count($workerIds) === 1) {
                $receivedByUserId = (int) $workerIds[0];
            }
        }

        $existingReceipt = CashReceipt::query()
            ->where('related_type', Worksheet::class)
            ->where('related_value', (string) $worksheet->id)
            ->first();

        if ($existingReceipt) {
            return;
        }

        $receivedDate = $receivedDateOverride ?: now()->toDateString();

        CashReceipt::create([
            'related_type' => Worksheet::class,
            'related_value' => (string) $worksheet->id,
            'received_by_user_id' => $receivedByUserId,
            'amount' => (int) $worksheet->payment_amount,
            'received_from_name' => $worksheet->name,
            'received_date' => $receivedDate,
            'status' => 'pending',
        ]);
    }

    public function clientIdFix(Request $request)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-worksheet')) {
            abort(403);
        }

        $limit = (int) ($request->query('limit') ?? 200);
        if ($limit < 1) {
            $limit = 1;
        }
        if ($limit > 2000) {
            $limit = 2000;
        }

        $worksheets = Worksheet::query()
            ->whereNull('client_id')
            ->select([
                'id',
                'installation_date',
                'name',
                'email',
                'phone',
                'country',
                'zip_code',
                'city',
                'address_line',
                'created_at',
            ])
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $rows = [];
        $sqlLines = [];

        foreach ($worksheets as $w) {
            $email = is_string($w->email) ? trim(mb_strtolower($w->email)) : null;
            $phone = is_string($w->phone) ? preg_replace('/\s+/', '', trim($w->phone)) : null;
            $name = is_string($w->name) ? trim($w->name) : null;

            $client = null;
            $reason = '';
            $confidence = 0;

            if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $client = Client::query()->where('email', $email)->first();
                if ($client) {
                    $reason = 'email';
                    $confidence = 100;
                }
            }

            if (!$client && $phone) {
                $q = Client::query()->where('phone', $w->phone);
                if ($name) {
                    $q->where('name', $name);
                }
                $client = $q->first();
                if ($client) {
                    $reason = $name ? 'phone+name' : 'phone';
                    $confidence = $name ? 85 : 70;
                }
            }

            if (!$client && $name) {
                $q = Client::query()->where('name', $name);

                if ($w->zip_code) {
                    $q->whereHas('addresses', function ($q2) use ($w) {
                        $q2->where('zip_code', $w->zip_code);
                        if ($w->city) {
                            $q2->where('city', $w->city);
                        }
                        if ($w->address_line) {
                            $q2->where('address_line', $w->address_line);
                        }
                    });
                }

                $client = $q->first();
                if ($client) {
                    $reason = 'name+address';
                    $confidence = 60;
                }
            }

            $sql = null;
            if ($client) {
                $sql = 'UPDATE worksheets SET client_id = ' . (int) $client->id . ' WHERE id = ' . (int) $w->id . ' AND client_id IS NULL;';
                $sqlLines[] = $sql;
            }

            $rows[] = [
                'worksheet' => $w,
                'client' => $client,
                'reason' => $reason,
                'confidence' => $confidence,
                'sql' => $sql,
            ];
        }

        return view('admin.business.worksheets_clientid_fix', [
            'limit' => $limit,
            'rows' => $rows,
            'sql' => implode("\n", $sqlLines),
        ]);
    }

    public function clientIdFixApply(Request $request)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-worksheet')) {
            abort(403);
        }

        $request->validate([
            'worksheet_id' => 'required|integer|exists:worksheets,id',
            'client_id' => 'required|integer|exists:clients,id',
        ]);

        $worksheetId = (int) $request->input('worksheet_id');
        $clientId = (int) $request->input('client_id');

        $updated = Worksheet::query()
            ->where('id', $worksheetId)
            ->whereNull('client_id')
            ->update(['client_id' => $clientId]);

        if ($updated < 1) {
            return response()->json([
                'message' => 'Nem történt frissítés (lehet, hogy már ki van töltve a client_id).',
            ], 422);
        }

        return response()->json([
            'message' => 'Sikeres frissítés!',
        ], 200);
    }

    public function index()
    {
        $contracts = Contract::query()
            ->with(['createdBy:id,name'])
            ->orderBy('name')
            ->get();
        $users = User::orderBy('name')->get();
        return view('admin.business.worksheets', [
            'contracts' => $contracts,
            'users' => $users
        ]);
    }

    public function getDataToCalendarByWeek(Request $request)
    {
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $type = $request->query('type') ?? 'all';

        if (!$startDate || !$endDate) {
            return response()->json(['error' => 'Missing date range'], 400);
        }

        $user = auth('admin')->user();
        $result = collect();

        /*
        |----------------------------------------------------------------------
        | WORKSHEETS
        |----------------------------------------------------------------------
        */
        $worksheetTypes = ['worksheets', 'worksheets_szereles', 'worksheets_karbantartas', 'worksheets_felmeres', 'worksheets_javitas'];

        if (in_array($type, $worksheetTypes) || $type === 'all') {

            if (!$user->can('view-worksheets') && in_array($type, $worksheetTypes)) {
                return response()->json(['error' => 'Nincs jogosultság munkalapokhoz'], 403);
            }

            $worksheetQuery = Worksheet::with(['workers:id,name'])
                ->when(!$user->can('view-worksheets') && $user->can('view-own-worksheets'), function($q) use ($user) {
                    $currentWeekStart = now()->startOfWeek()->toDateString();
                    $nextWeekEnd = now()->addWeek()->endOfWeek()->toDateString();
                    $q->whereHas('workers', fn($q2) => $q2->where('users.id', $user->id))
                        ->whereBetween('installation_date', [$currentWeekStart, $nextWeekEnd]);
                })
                ->when($type !== 'all' && $type !== 'worksheets', function($q) use ($type) {
                    // altípus szerinti szűrés: csak a megfelelő work_type-ok
                    $mapping = [
                        'worksheets_szereles' => 'szereles',
                        'worksheets_karbantartas' => 'karbantartas',
                        'worksheets_felmeres' => 'felmeres',
                        'worksheets_javitas' => 'javitas',
                    ];
                    if (isset($mapping[$type])) {
                        $q->where('work_type', $mapping[$type]);
                    }
                })
                ->when($type === 'worksheets' || $type === 'all', fn($q) => $q->orderBy('sort_order', 'ASC'))
                ->get();

            $result = $result->merge(
                $worksheetQuery->map(fn($worksheet) => [
                    'id' => $worksheet->id,
                    'name' => $worksheet->name,
                    'city' => $worksheet->city,
                    'work_name' => $worksheet->work_name,
                    'work_status' => $worksheet->work_status,
                    'installation_date' => $worksheet->installation_date,
                    'worker_name' => $worksheet->workers->pluck('name')->implode(', '),
                    'model' => 'worksheet',
                    'type' => $worksheet->work_type,
                    'sort_order' => $worksheet->sort_order,
                    'description' => $worksheet->description,
                    'created_by' => null
                ])
            );
        }

        /*
        |----------------------------------------------------------------------
        | APPOINTMENTS
        |----------------------------------------------------------------------
        */
        if (in_array($type, ['appointments', 'all'])) {

            if (!$user->can('view-appointments') && $type === 'appointments') {
                return response()->json(['error' => 'Nincs jogosultság időpontokhoz'], 403);
            }

            if ($user->can('view-appointments')) {
                $appointments = Appointment::whereBetween('appointment_date', [$startDate, $endDate])
                    ->leftJoin('users', 'appointments.created_by', 'users.id')
                    ->select(
                        'appointments.*',
                        'users.name as created_by_name'
                    )
                    ->orderBy('sort_order', 'ASC')
                    ->get();

                $result = $result->merge(
                    $appointments->map(fn($appointment) => [
                        'id' => $appointment->id,
                        'name' => $appointment->name,
                        'city' => $appointment->city,
                        'work_name' => null,
                        'work_status' => $appointment->status,
                        'installation_date' => $appointment->appointment_date,
                        'appointment_time' => $appointment->appointment_time,
                        'worker_name' => null,
                        'model' => 'appointment',
                        'type' => $appointment->appointment_type,
                        'message' => $appointment->message,
                        'sort_order' => $appointment->sort_order,
                        'created_by' => $appointment->created_by_name ?? null,
                    ])
                );
            }
        }

        return response()->json($result->sortBy('sort_order')->values());
    }




    public function data()
    {
        $user = $this->user;

        $worksheetsQuery = Worksheet::select([
            'worksheets.id',
            'worksheets.installation_date',
            'worksheets.name',
            'worksheets.city',
            'worksheets.work_type',
            'worksheets.work_status',
            'worksheets.data',
            'worksheets.contract_id',
            'worksheets.created_at as created',
            'worksheets.viewed_by',
            'worksheets.viewed_at',
            'creator.name as creator_name',
            DB::raw('GROUP_CONCAT(DISTINCT worker.name ORDER BY worker.name SEPARATOR ", ") as worker_name')
        ])
            ->leftJoin('users as creator', 'worksheets.created_by', '=', 'creator.id')
            ->leftJoin('worksheet_workers', 'worksheets.id', '=', 'worksheet_workers.worksheet_id')
            ->leftJoin('users as worker', 'worksheet_workers.worker_id', '=', 'worker.id');

        if ($user->can('view-own-worksheets') && !$user->can('view-worksheets')) {
            $worksheetsQuery->where('worksheet_workers.worker_id', $user->id);
        }

        $worksheetsQuery->groupBy(
            'worksheets.id',
            'worksheets.installation_date',
            'worksheets.name',
            'worksheets.city',
            'worksheets.work_type',
            'worksheets.work_status',
            'worksheets.data',
            'worksheets.contract_id',
            'worksheets.created_at',
            'worksheets.viewed_by',
            'worksheets.viewed_at',
            'creator.name'
        );

        return DataTables::of($worksheetsQuery)
            ->editColumn('created_at', fn($worksheet) => $worksheet->created_at ? \Carbon\Carbon::parse($worksheet->created_at)->format('Y-m-d H:i:s') : '')
            ->editColumn('installation_date', fn($worksheet) => $worksheet->installation_date ? \Carbon\Carbon::parse($worksheet->installation_date)->format('Y-m-d') : '')
            ->addColumn('data', function ($worksheet) {
                $data = $worksheet->data;
                $json = is_string($data) ? json_decode($data, true) : (is_array($data) ? $data : []);

                if (empty($json)) {
                    return '-';
                }

                $html = '';
                foreach ($json as $key => $value) {
                    [$label, $translatedValue] = $this->translateDataEntry($key, $value);
                    $html .= "<div><strong>{$label}:</strong> {$translatedValue}</div>";
                }

                return $html;
            })
            ->addColumn('contract_id', function ($worksheet) {
                if ($worksheet->contract_id) {
                    return '<a class="btn btn-sm btn-info" target="_blank" href="' .
                        route('admin.contracts.index', ['modal' => true, 'id' => $worksheet->contract_id]) .
                        '"><i class="fa-solid fa-link"></i></a>';
                }
                return "-";
            })
            ->addColumn('creator_name', fn($worksheet) => $worksheet->creator_name ?? '-')
            ->addColumn('worker_name', fn($worksheet) => $worksheet->worker_name ?? '-')
            ->addColumn('viewed_by', function ($worksheet) {
                if ($worksheet->viewed_by) {
                    return '<span title="Megtekintve: '
                        . ($worksheet->viewed_at ? \Carbon\Carbon::parse($worksheet->viewed_at)->format('Y-m-d H:i:s') : '-')
                        . '">' . e($worksheet->viewed_by) . '</span>';
                }
                return '<span class="text-warning"><i class="fa-solid fa-eye-slash"></i></span>';
            })
            ->addColumn('action', function ($worksheet) {
                $user = auth('admin')->user();
                $buttons = '';

                if ($user && $user->can('edit-worksheet')) {
                    $buttons .= '<button class="btn btn-sm btn-primary edit" data-id="' . $worksheet->id . '" title="Szerkesztés"><i class="fas fa-edit"></i></button>';
                }
                if ($user && $user->can('delete-worksheet')) {
                    $buttons .= '<button class="btn btn-sm btn-danger delete" data-id="' . $worksheet->id . '" title="Törlés"><i class="fas fa-trash"></i></button>';
                }

                return $buttons;
            })
            ->setRowClass(fn($worksheet) => $worksheet->viewed_by ? '' : 'fw-bold')
            ->rawColumns(['contract_id', 'action', 'data', 'viewed_by'])
            ->make(true);
    }



    protected function translateDataEntry(string $key, $value): array
    {
        $keyTranslations = [
            'pipe' => 'Plusz cső',
            'console' => 'Konzol',
            'device_qty' => 'Készülékek',
            'exist_contract' => 'Szerződéskötés',
            'cleaning_type' => 'Tisztítás',
            'self_installation' => 'Saját telepítés'
        ];

        $valueTranslations = [
            'exist_contract' => [
                'hitel' => 'Hitelre lesz',
                'igen' => 'Igen',
                'nem' => 'Nem',
            ],
            'cleaning_type' => [
                'basic_clean' => 'Alaptisztítás',
                'full_clean' => 'Teljes mosás',
            ],
            'self_installation' => [
                'igen' => 'Igen',
                'nem' => 'Nem',
            ]
        ];

        $translatedKey = $keyTranslations[$key] ?? ucfirst(str_replace('_', ' ', $key));

        $translatedValue = $value;
        if (isset($valueTranslations[$key]) && isset($valueTranslations[$key][$value])) {
            $translatedValue = $valueTranslations[$key][$value];
        } elseif (is_null($value) || $value === '') {
            $translatedValue = '-';
        }

        return [$translatedKey, $translatedValue];
    }


    public function store(Request $request)
    {
        // Validáció
        $request->validate([
            'work_name' => 'required|string',
            'installation_date' => 'required|date',
            'client_id' => 'nullable|integer|exists:clients,id',
            'create_client' => 'nullable|boolean',
            'client_address_id' => 'nullable|integer',
            'use_custom_address' => 'nullable|boolean',

            'contact_name' => 'required|string|max:255',
            'contact_country' => 'required|string|max:100',
            'contact_zip_code' => 'required|string|max:20',
            'contact_city' => 'required|string|max:100',
            'contact_address_line' => 'required|string|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            'work_status' => 'required',
            'work_type' => 'required'
        ], [
            'work_name.required' => 'A munkalap megnevezése kötelező.',
            'installation_date.required' => 'A telepítés dátuma kötelező.',
            'contact_name.required' => 'A kapcsolattartó neve kötelező.',
            'contact_country.required' => 'A kapcsolattartó országa kötelező.',
            'contact_zip_code.required' => 'A kapcsolattartó irányítószáma kötelező.',
            'contact_city.required' => 'A kapcsolattartó városa kötelező.',
            'contact_address_line.required' => 'A kapcsolattartó címe kötelező.',
        ]);

        DB::beginTransaction();

        try {
            $worksheetId = $request->input('worksheet_id');

            $warnings = [];

            $clientId = $request->input('client_id');
            $shouldCreateClient = (bool) $request->input('create_client');
            $clientAddressId = $request->input('client_address_id');
            $useCustomAddress = (bool) $request->input('use_custom_address');

            $snapshot = [
                'name' => $request->input('contact_name'),
                'email' => $request->input('contact_email'),
                'phone' => $request->input('contact_phone'),
                'country' => $request->input('contact_country'),
                'zip_code' => $request->input('contact_zip_code'),
                'city' => $request->input('contact_city'),
                'address_line' => $request->input('contact_address_line'),
            ];

            if ($clientId) {
                $client = Client::findOrFail($clientId);

                $contactEmail = $request->input('contact_email');
                $contactEmail = is_string($contactEmail) ? trim($contactEmail) : null;
                $contactEmail = $contactEmail !== '' ? mb_strtolower($contactEmail) : null;

                $emailToSaveOnClient = $client->email;
                if (!is_null($contactEmail) && filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
                    $conflictingClient = Client::query()
                        ->select(['id'])
                        ->where('email', $contactEmail)
                        ->where('id', '!=', $client->id)
                        ->first();

                    if ($conflictingClient) {
                        $warnings[] = 'Ez az e-mail cím már másik ügyfélhez tartozik, ezért az ügyfél e-mail címét nem frissítettük. A munkalaphoz ettől még elmentjük.';
                    } else {
                        $emailToSaveOnClient = $contactEmail;
                    }
                }

                $client->update([
                    'name' => $request->input('contact_name') ?: $client->name,
                    'email' => $emailToSaveOnClient,
                    'phone' => $request->input('contact_phone') ?: $client->phone,
                ]);

                $snapshot = [
                    'name' => $client->name,
                    'email' => $contactEmail ?: $client->email,
                    'phone' => $client->phone,
                    'country' => $snapshot['country'],
                    'zip_code' => $snapshot['zip_code'],
                    'city' => $snapshot['city'],
                    'address_line' => $snapshot['address_line'],
                ];

                $address = null;
                if ($clientAddressId) {
                    $address = ClientAddress::query()
                        ->where('client_id', $client->id)
                        ->where('id', $clientAddressId)
                        ->first();
                }

                if (!$address && !$useCustomAddress) {
                    $address = ClientAddress::query()
                        ->where('client_id', $client->id)
                        ->orderByDesc('is_default')
                        ->orderByDesc('id')
                        ->first();
                }

                if ($address) {
                    if (!$useCustomAddress) {
                        $address->update([
                            'country' => $request->input('contact_country') ?: $address->country,
                            'zip_code' => $request->input('contact_zip_code') ?: $address->zip_code,
                            'city' => $request->input('contact_city') ?: $address->city,
                            'address_line' => $request->input('contact_address_line') ?: $address->address_line,
                        ]);
                    }

                    $snapshot['country'] = $address->country;
                    $snapshot['zip_code'] = $address->zip_code;
                    $snapshot['city'] = $address->city;
                    $snapshot['address_line'] = $address->address_line;
                } elseif ($useCustomAddress) {
                    $existingAddress = ClientAddress::query()
                        ->where('client_id', $client->id)
                        ->where('country', $request->input('contact_country') ?: 'HU')
                        ->where('zip_code', $request->input('contact_zip_code') ?: null)
                        ->where('city', $request->input('contact_city') ?: null)
                        ->where('address_line', $request->input('contact_address_line') ?: null)
                        ->first();

                    if (!$existingAddress) {
                        $hasDefault = ClientAddress::where('client_id', $client->id)->where('is_default', true)->exists();

                        $existingAddress = ClientAddress::create([
                            'client_id' => $client->id,
                            'country' => $request->input('contact_country') ?: 'HU',
                            'zip_code' => $request->input('contact_zip_code') ?: null,
                            'city' => $request->input('contact_city') ?: null,
                            'address_line' => $request->input('contact_address_line') ?: null,
                            'comment' => null,
                            'is_default' => !$hasDefault,
                        ]);
                    }

                    $snapshot['country'] = $existingAddress->country;
                    $snapshot['zip_code'] = $existingAddress->zip_code;
                    $snapshot['city'] = $existingAddress->city;
                    $snapshot['address_line'] = $existingAddress->address_line;
                }

                if (!$snapshot['country'] || !$snapshot['zip_code'] || !$snapshot['city'] || !$snapshot['address_line']) {
                    return response()->json([
                        'message' => 'A kiválasztott ügyfélhez nincs kiválasztva cím, és nem adtál meg új címet. Válassz címet, vagy vedd fel újként.',
                    ], 422);
                }
            } elseif ($shouldCreateClient) {
                $email = $request->input('contact_email');
                $email = is_string($email) ? trim($email) : null;
                $hasValidEmail = $email && filter_var($email, FILTER_VALIDATE_EMAIL);

                $contactEmailConflicts = false;

                if ($hasValidEmail) {
                    $email = mb_strtolower($email);

                    $existingClient = Client::query()
                        ->select(['id', 'name', 'email', 'phone', 'id_number'])
                        ->where('email', $email)
                        ->first();

                    if ($existingClient) {
                        $contactEmailConflicts = true;
                        $warnings[] = 'Ez az e-mail cím már másik ügyfélhez tartozik, ezért az új ügyfélhez nem mentettük el, csak a munkalaphoz fogjuk használni.';
                    }

                    $client = Client::create([
                        'name' => $request->input('contact_name') ?: null,
                        'email' => $contactEmailConflicts ? null : $email,
                        'phone' => $request->input('contact_phone') ?: null,
                        'comment' => null,
                    ]);
                } else {
                    $client = Client::create([
                        'name' => $request->input('contact_name') ?: null,
                        'email' => null,
                        'phone' => $request->input('contact_phone') ?: null,
                        'comment' => null,
                    ]);
                }

                $existingAddress = ClientAddress::query()
                    ->where('client_id', $client->id)
                    ->where('country', $request->input('contact_country') ?: 'HU')
                    ->where('zip_code', $request->input('contact_zip_code') ?: null)
                    ->where('city', $request->input('contact_city') ?: null)
                    ->where('address_line', $request->input('contact_address_line') ?: null)
                    ->first();

                if (!$existingAddress) {
                    $hasDefault = ClientAddress::where('client_id', $client->id)->where('is_default', true)->exists();

                    ClientAddress::create([
                        'client_id' => $client->id,
                        'country' => $request->input('contact_country') ?: 'HU',
                        'zip_code' => $request->input('contact_zip_code') ?: null,
                        'city' => $request->input('contact_city') ?: null,
                        'address_line' => $request->input('contact_address_line') ?: null,
                        'comment' => null,
                        'is_default' => !$hasDefault,
                    ]);
                }

                $clientId = $client->id;
            }

            $data = [
                'work_name'         => $request->input('work_name'),
                'work_type'         => $request->input('work_type'),
                'client_id'         => $clientId,
                'name'              => $snapshot['name'],
                'email'             => $snapshot['email'],
                'phone'             => $snapshot['phone'],
                'country'           => $snapshot['country'],
                'zip_code'          => $snapshot['zip_code'],
                'city'              => $snapshot['city'],
                'address_line'      => $snapshot['address_line'],
                'description'       => $request->input('contact_description') ?? null,
                'worker_report'     => $request->input('worker_report') ?? null,
                'installation_date' => $request->input('installation_date'),
                'data'              => array_filter($request->input('extra_data') ?? [], fn($value) => !is_null($value)),
                'payment_method'    => $request->input('payment_method') ?? null,
                'payment_amount'    => $request->input('payment_amount') ?? 0,
                'work_status'       => $request->input('work_status'),
                'contract_id'       => $request->input('contract_id') ?? null
            ];

            // Ha "Kész" státuszba mentik
            if ($request->input('work_status') === 'Kész') {

                $paymentMethod = $request->input('payment_method');
                $paymentAmount = $request->input('payment_amount');
                $workType = $request->input('work_type');

                if ("Szerelés" === $workType) {

                    // Ha fizetés típusa készpénz, akkor ki kell tölteni az összeget:
                    if ($paymentMethod === 'cash' && (empty($paymentAmount) || $paymentAmount == 0)) {
                        return response()->json([
                            'message' => 'Készpénzes fizetés esetén a fizetett összeg megadása kötelező.',
                        ], 422);
                    }

                    // Extra adatok közül ezek a kötelezők:

                    $extraData = $request->input('extra_data', []);
                    $requiredExtraFields = [
                        'pipe' => 'Mennyi plusz csövet használtál?',
                        'console'   => 'Milyen konzolt használtál?',
                    ];

                    $missingFields = [];

                    foreach ($requiredExtraFields as $field => $label) {
                        if (empty($extraData[$field]) && $extraData[$field] !== '0') {
                            $missingFields[] = $label;
                        }
                    }

                    if (!empty($missingFields)) {
                        return response()->json([
                            'message' => 'A "Kész" státuszhoz az alábbi extra mezők is szükségesek: ' . implode(', ', $missingFields)
                        ], 422);
                    }

                    // Ellenőrizni kell a képeket
                    $existingPhotos = collect();
                    $worksheet = $worksheetId ? Worksheet::with('photos')->find($worksheetId) : null;

                    if ($worksheet) {
                        $existingPhotos = $worksheet->photos->groupBy('image_type');
                    }

                    $hasDatatable = $request->hasFile('new_photos_to_datatable') || ($existingPhotos->has('Adattábla') && $existingPhotos['Adattábla']->isNotEmpty());
                    $hasCertificate = $request->hasFile('new_photos_to_certificate') || ($existingPhotos->has('Telepítési tanúsítvány') && $existingPhotos['Telepítési tanúsítvány']->isNotEmpty());
                    $hasInstall = $request->hasFile('new_photos_to_install') || ($existingPhotos->has('Szerelés') && $existingPhotos['Szerelés']->isNotEmpty());

                    if (!$hasDatatable || !$hasCertificate || !$hasInstall) {
                        return response()->json([
                            'message' => 'A "Kész" státuszhoz minden képtípusból legalább 1 kép szükséges (Adattábla, Tanúsítvány, Szerelés).'
                        ], 422);
                    }
                }
                if ("Karbantartás" === $workType) {

                    // Ha fizetés típusa készpénz, akkor ki kell tölteni az összeget:
                    if ($paymentMethod === 'cash' && (empty($paymentAmount) || $paymentAmount == 0)) {
                        return response()->json([
                            'message' => 'Készpénzes fizetés esetén a fizetett összeg megadása kötelező.',
                        ], 422);
                    }

                    // Extra adatok közül ezek a kötelezők:

                    $extraData = $request->input('extra_data', []);
                    $requiredExtraFields = [
                        'cleaning_type' => 'Tisztítás típusa'
                    ];

                    $missingFields = [];

                    foreach ($requiredExtraFields as $field => $label) {
                        if (empty($extraData[$field])) {
                            $missingFields[] = $label;
                        }
                    }

                    if (!empty($missingFields)) {
                        return response()->json([
                            'message' => 'A "Kész" státuszhoz az alábbi extra mezők is szükségesek: ' . implode(', ', $missingFields)
                        ], 422);
                    }
                }

                if ("Felmérés" === $workType) {
                    // Extra adatok közül ezek a kötelezők:

                    $extraData = $request->input('extra_data', []);
                    $requiredExtraFields = [
                        'exist_contract' => 'Szerződéskötés történt?'
                    ];

                    $missingFields = [];

                    foreach ($requiredExtraFields as $field => $label) {
                        if (empty($extraData[$field])) {
                            $missingFields[] = $label;
                        }
                    }

                    if (!empty($missingFields)) {
                        return response()->json([
                            'message' => 'A "Kész" státuszhoz az alábbi extra mezők is szükségesek: ' . implode(', ', $missingFields)
                        ], 422);
                    }
                }

            }


            if ($worksheetId) {
                $worksheet = Worksheet::findOrFail($worksheetId);

                $previousWorkStatus = $worksheet->work_status;

                // Ha "Lezárva" státuszba mentik (csak akkor, ha már "Kész" állapotban van)
                if ($request->input('work_status') === 'Lezárva' && $worksheet->work_status == "Folyamatban") {
                    return response()->json([
                        'message' => 'Csak "Kész" állapotban lévő munkalap zárható le',
                    ], 422);
                }

                // További kritériumok, hogy lezárva állapotba kerüljön
                if ($request->input('work_status') === 'Lezárva' && $worksheet->work_status == "Kész") {
                    if ("Szerelés" === $request->input('work_type')) {

                        // Ellenőrizni kell a számlát
                        $existingBilling = collect();
                        $worksheet = $worksheetId ? Worksheet::with('photos')->find($worksheetId) : null;

                        if ($worksheet) {
                            $existingBilling = $worksheet->photos->groupBy('image_type');
                        }

                        $hasBilling = $request->hasFile('new_billings') || ($existingBilling->has('Számla') && $existingBilling['Számla']->isNotEmpty());
                        $hasSalesInvoice = $worksheet && $worksheet->salesInvoices()->exists();

                        if (!$hasBilling && !$hasSalesInvoice) {
                            return response()->json([
                                'message' => 'A "Lezárva" státuszhoz fel kell tölteni számlát vagy számlát kell hozzárendelni a munkalaphoz.'
                            ], 422);
                        }
                    }

                    // Lezárva állapotra helyezés létrehoz vagy frissít egy automatikus e-mail küldési eseményt
                    if ($worksheet->email) {
                        if ("Szerelés" === $request->input('work_type') || "Karbantartás" === $request->input('work_type')) {
                            AutomatedEmail::updateOrCreate([
                                'email_template' => 'Karbantartás',
                                'email_address' => $worksheet->email,
                            ], [
                                'frequency_unit' => 'havonta',
                                'frequency_interval' => 6,
                                'last_sent_at' => Carbon::parse($worksheet->installation_date)->format('Y-m-d H:i:s'),
                            ]);
                        }
                    }
                }

                $worksheet->update($data);

                $worksheet->workers()->detach(); // előző dolgozók törlése
                // Előző termékek törlése csak akkor, ha ténylegesen kaptunk termék adatokat.
                // Különben (pl. disabled inputok/readonly mód) a mentés véletlenül lenullázná a munkalap termékeit.
                if ($request->has('products')) {
                    $worksheet->products()->detach(); // előző termékek törlése
                }

            } else {
                if ($request->input('work_status') === "Folyamatban") {
                    $worksheet = Worksheet::create($data + [
                            'created_by' => auth('admin')->id()
                        ]);
                    if (isset($data['email']) && filter_var($data['email'], FILTER_VALIDATE_EMAIL) && "Karbantartás" === $request->input('work_type')) {
                        try {
                            Mail::to($data['email'])->send(new WorksheetToCustomer($worksheet));
                        } catch (Exception $e) {
                            \Log::error('E-mail küldési hiba: ' . $e->getMessage());
                        }
                    }
                } else {
                    return response()->json([
                        'message' => 'Csak "Folyamatban" állapottal hozható létre munkalap',
                    ], 422);
                }
            }

            // Munkalap munkások hozzárendelése
            $selectedWorkerIds = collect($request->input('workers', []))
                ->filter(fn($data) => isset($data['selected']))
                ->keys()
                ->toArray();

            $worksheet->workers()->sync($selectedWorkerIds);

            $worksheet->load('workers:id');
            $receivedDateOverride = null;
            $receivedByUserIdOverride = null;
            $becameCompleted = isset($previousWorkStatus) && $previousWorkStatus !== 'Kész' && $worksheet->work_status === 'Kész';
            if ($becameCompleted) {
                $receivedDateOverride = now()->toDateString();
                $receivedByUserIdOverride = (int) auth('admin')->id();
            }
            $this->syncWorksheetCashReceipt($worksheet, $receivedDateOverride, $receivedByUserIdOverride);


            // Termékek mentése
            if ($request->has('products')) {
                foreach ($request->input('products', []) as $productId => $data) {
                    if (!isset($data['selected'])) continue;

                    WorksheetProduct::create([
                        'worksheet_id' => $worksheet->id,
                        'product_id'   => $productId,
                        'quantity'     => $data['qty'],
                    ]);
                }
            }

            // Képek és fájlok mentése
            $imageGroups = [
                'new_photos_to_local' => 'Helyszíni felmérés',
                'new_photos_to_datatable' => 'Adattábla',
                'new_photos_to_certificate' => 'Telepítési tanúsítvány',
                'new_photos_to_install' => 'Szerelés',
                'new_billings' => 'Számla',
            ];

            foreach ($imageGroups as $inputName => $imageType) {
                if ($request->hasFile($inputName)) {
                    $photos = [];

                    foreach ($request->file($inputName) as $file) {
                        $extension = strtolower($file->getClientOriginalExtension());
                        $filename = Str::random(40) . '.' . $extension;
                        $monthDir = now()->format('Y-m');
                        $storagePath = 'worksheet_images/' . $monthDir . '/' . $filename;

                        if (!Storage::disk('local')->exists($storagePath)) {
                            // Mentés a storage/app/worksheet_images alá
                            Storage::disk('local')->makeDirectory('worksheet_images/' . $monthDir);
                            $file->storeAs('worksheet_images/' . $monthDir, $filename, 'local');

                            // Teljes fájlút
                            $fullPath = Storage::disk('local')->path($storagePath);

                            // Csak JPG/PNG → JPEG (pdf/doc/docx marad változatlan)
                            if (in_array($extension, ['jpg', 'jpeg', 'png'])) {
                                try {
                                    $beforeBytes = @filesize($fullPath) ?: null;
                                    $imagick = new \Imagick($fullPath);

                                    // Kép orientáció javítása (telefonos fotóknál gyakori)
                                    if (method_exists($imagick, 'autoOrient')) {
                                        $imagick->autoOrient();
                                    }

                                    // Méretkorlátozás: max 1600px a hosszabbik oldalon (csak kicsinyítés)
                                    // (Prod Imagick buildnél a 0-s width/height "Invalid image geometry" hibát okozhat,
                                    // ezért mindig konkrét, kiszámolt méretet adunk meg.)
                                    $maxSide = 1600;
                                    $w = (int) $imagick->getImageWidth();
                                    $h = (int) $imagick->getImageHeight();
                                    if ($w > 0 && $h > 0 && ($w > $maxSide || $h > $maxSide)) {
                                        $scale = $maxSide / max($w, $h);
                                        $newW = max(1, (int) round($w * $scale));
                                        $newH = max(1, (int) round($h * $scale));
                                        $imagick->resizeImage($newW, $newH, \Imagick::FILTER_LANCZOS, 1, true);
                                    }

                                    // PNG áttetszőség kezelése: fehér háttérre lapítás JPEG-hez
                                    if ($extension === 'png') {
                                        $imagick->setImageBackgroundColor('white');
                                        $imagick = $imagick->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                                    }

                                    // JPEG beállítások
                                    $imagick->setImageFormat('jpeg');
                                    $imagick->setInterlaceScheme(\Imagick::INTERLACE_JPEG);
                                    $imagick->setImageCompression(\Imagick::COMPRESSION_JPEG);
                                    $imagick->setImageProperty('jpeg:sampling-factor', '4:2:0');
                                    $imagick->setOption('jpeg:optimize-coding', 'true');
                                    $imagick->setImageCompressionQuality(80);
                                    $imagick->stripImage();

                                    $filenameWithoutExt = pathinfo($filename, PATHINFO_FILENAME);
                                    $jpegFilename = $filenameWithoutExt . '_converted.jpeg';
                                    $jpegStoragePath = 'worksheet_images/' . $monthDir . '/' . $jpegFilename;
                                    $fullJpegPath = Storage::disk('local')->path($jpegStoragePath);

                                    // Mentés új jpeg fájlba
                                    $imagick->writeImage($fullJpegPath);

                                    $afterBytes = @filesize($fullJpegPath) ?: null;
                                    \Log::info('Worksheet image converted to JPEG', [
                                        'original_extension' => $extension,
                                        'before_bytes' => $beforeBytes,
                                        'after_bytes' => $afterBytes,
                                        'width' => $imagick->getImageWidth(),
                                        'height' => $imagick->getImageHeight(),
                                        'output' => $jpegFilename,
                                    ]);

                                    $imagick->clear();
                                    $imagick->destroy();

                                    // Eredeti törlése
                                    if ($jpegStoragePath !== $storagePath) {
                                        Storage::disk('local')->delete($storagePath);
                                    }

                                    // DB-ben már a jpeg-et tároljuk
                                    $filename = $jpegFilename;
                                    $storagePath = $jpegStoragePath;

                                } catch (\Exception $e) {
                                    \Log::error("JPEG konverzió sikertelen: {$fullPath} - {$e->getMessage()}");
                                }
                            }

                            $photos[] = [
                                'image_path' => ($monthDir . '/' . $filename),
                                'image_type' => $imageType,
                            ];
                        }
                    }

                    if (!empty($photos)) {
                        $worksheet->photos()->createMany($photos);
                    }
                }
            }



            DB::commit();

            // Csak sikeres commit után küldjük ki a kérdőív meghívót,
            // hogy rollback esetén ne menjen el feleslegesen az e-mail.
            if (!empty($becameCompleted)) {
                $this->sendSatisfactionSurveyInvitation($worksheet);
            }

            return response()->json([
                'message' => $worksheetId ? 'Sikeres frissítés!' : 'Sikeres mentés!',
                'warnings' => $warnings,
                'id' => $worksheet->id,
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('Munkalap mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function fetchWithCategories() {
        $categories = Category::whereHas('products', function($query) {
            $query->where('is_selectable_by_installer', 1);
        })
            ->with(['products' => function($query) {
                $query->where('is_selectable_by_installer', 1);
            }])
            ->orderBy('title')
            ->get();

        return response()->json($categories);
    }

    public function showDataToWorksheet($id)
    {
        $worksheet = Worksheet::with(['products', 'photos', 'workers', 'createdBy:id,name', 'salesInvoices'])->findOrFail($id);

        // Átalakítjuk a kapcsolódó product adatokat, hogy pivot helyett a quantity direktben legyen benne
        $worksheet->products = $worksheet->products->map(function ($product) {
            $product->quantity = $product->pivot->quantity;
            unset($product->pivot); // opcionális: eltüntetjük a pivotot teljesen
            return $product;
        });

        $payload = $worksheet->toArray();
        $payload['creator_name'] = $worksheet->createdBy?->name;
        $payload['sales_invoices'] = $worksheet->salesInvoices->map(function ($invoice) {
            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'partner_name' => $invoice->partner_name,
                'gross_total' => $invoice->gross_total,
                'issued_at' => $invoice->issued_at?->format('Y-m-d'),
                'has_pdf' => !empty($invoice->pdf_path),
                'pdf_url' => !empty($invoice->pdf_path)
                    ? url('/admin/bizonylatok/kimeno-szamlak/' . $invoice->id . '/pdf')
                    : null,
            ];
        })->values();

        return response()->json($payload);
    }

    /**
     * A munkalap ügyfeléhez tartozó, még munkalaphoz nem rendelt kimenő számlák.
     */
    public function availableInvoices($id)
    {
        $worksheet = Worksheet::findOrFail($id);

        $search = trim((string) request()->input('q', ''));

        $query = SalesInvoice::query()
            ->whereNull('worksheet_id')
            ->where('status', '!=', 'cancelled')
            ->orderByDesc('issued_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('invoice_number', 'like', $like)
                    ->orWhere('partner_name', 'like', $like);
            });
        } else {
            // Ügyfélhez tartozónak tekintjük, ha a partner adatai egyeznek a munkalap ügyfél adataival
            $query->where(function ($q) use ($worksheet) {
                $hasCondition = false;

                if (!empty($worksheet->email)) {
                    $q->orWhere('partner_email', $worksheet->email);
                    $hasCondition = true;
                }
                if (!empty($worksheet->phone)) {
                    $phone = preg_replace('/\s+/', '', (string) $worksheet->phone);
                    if ($phone !== '') {
                        $q->orWhereRaw("REPLACE(partner_phone, ' ', '') = ?", [$phone]);
                        $hasCondition = true;
                    }
                }
                if (!empty($worksheet->name)) {
                    $q->orWhere('partner_name', $worksheet->name);
                    $hasCondition = true;
                }

                if (!$hasCondition) {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        $invoices = $query->limit(50)->get([
            'id',
            'invoice_number',
            'partner_name',
            'gross_total',
            'issued_at',
            'pdf_path',
        ])->map(function ($invoice) {
            return [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'partner_name' => $invoice->partner_name,
                'gross_total' => $invoice->gross_total,
                'issued_at' => $invoice->issued_at?->format('Y-m-d'),
                'has_pdf' => !empty($invoice->pdf_path),
                'pdf_url' => !empty($invoice->pdf_path)
                    ? url('/admin/bizonylatok/kimeno-szamlak/' . $invoice->id . '/pdf')
                    : null,
            ];
        })->values();

        return response()->json(['invoices' => $invoices]);
    }

    public function attachInvoice(Request $request, $id)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-worksheet')) {
            return response()->json(['message' => 'Nincs jogosultságod módosítani'], 403);
        }

        $worksheet = Worksheet::findOrFail($id);

        $validated = $request->validate([
            'invoice_id' => 'required|integer|exists:sales_invoices,id',
        ]);

        $invoice = SalesInvoice::findOrFail($validated['invoice_id']);

        if ($invoice->worksheet_id && (int) $invoice->worksheet_id !== (int) $worksheet->id) {
            return response()->json([
                'message' => 'Ez a számla már egy másik munkalaphoz van rendelve.',
            ], 422);
        }

        $invoice->worksheet_id = $worksheet->id;
        $invoice->save();

        return response()->json([
            'message' => 'Számla hozzárendelve a munkalaphoz.',
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'partner_name' => $invoice->partner_name,
                'gross_total' => $invoice->gross_total,
                'issued_at' => $invoice->issued_at?->format('Y-m-d'),
                'has_pdf' => !empty($invoice->pdf_path),
                'pdf_url' => !empty($invoice->pdf_path)
                    ? url('/admin/bizonylatok/kimeno-szamlak/' . $invoice->id . '/pdf')
                    : null,
            ],
        ]);
    }

    public function detachInvoice($id, $invoiceId)
    {
        $user = auth('admin')->user();
        if (!$user || !$user->can('edit-worksheet')) {
            return response()->json(['message' => 'Nincs jogosultságod módosítani'], 403);
        }

        $invoice = SalesInvoice::query()
            ->where('id', (int) $invoiceId)
            ->where('worksheet_id', (int) $id)
            ->firstOrFail();

        $invoice->worksheet_id = null;
        $invoice->save();

        return response()->json(['message' => 'A számla összerendelése törölve.']);
    }

    public function deleteWorksheetPhoto(Request $request) {
        try {
            $worksheet_photo = WorksheetImage::findOrFail($request->id);

            Storage::disk('local')->delete('worksheet_images/' . $worksheet_photo->image_path);
            $worksheet_photo->delete();


            return response()->json([
                'message' => 'Sikeres törlés!',
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Munkalap kép törlési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a törlés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request) {

        $worksheet = Worksheet::findOrFail($request->id);

        try {
            // Először töröljük a munkalaphoz tartozó képeket
            foreach ($worksheet->photos as $photo) {
                Storage::disk('local')->delete('worksheet_images/' . $photo->image_path);
                $photo->delete();
            }

            // Majd töröljük magát a munkalapot
            $worksheet->delete();

            return response()->json([
                'message' => 'Sikeres törlés!',
            ], 200);

        } catch (\Exception $e) {

            \Log::error('Munkalap törlési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a törlés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }

    }

    public function updateItemDateAndOrder(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.model' => 'required|in:worksheet,appointment',
            'items.*.date' => 'required|date',
            'items.*.sort_order' => 'required|integer',
        ], [
            'items.required' => 'Nincsenek módosítandó elemek megadva.',
            'items.array' => 'Az elemek formátuma nem megfelelő.',
            'items.*.id.required' => 'Az elem azonosítója hiányzik.',
            'items.*.id.integer' => 'Az elem azonosítójának egész számnak kell lennie.',
            'items.*.model.required' => 'Az elem típusa hiányzik.',
            'items.*.model.in' => 'Az elem típusa csak "worksheet" vagy "appointment" lehet.',
            'items.*.date.required' => 'A dátum mező hiányzik.',
            'items.*.date.date' => 'A dátum mezőnek érvényes dátumnak kell lennie.',
            'items.*.sort_order.required' => 'A sorrend mező hiányzik.',
            'items.*.sort_order.integer' => 'A sorrend mezőnek egész számnak kell lennie.',
        ]);

        // legyen még itt jogosultság ellenőrzés
        $user = auth('admin')->user();
        if (!$user || (!$user->can('edit-worksheet') && !$user->can('edit-appointment'))) {
            return response()->json(['message' => 'Nincs jogosultságod módosítani'], 403);
        }


        try {
            $map = [
                'worksheet' => \App\Models\Worksheet::class,
                'appointment' => \App\Models\Appointment::class,
            ];

            foreach ($request->input('items') as $item) {
                $modelClass = $map[$item['model']] ?? null;
                if (!$modelClass) {
                    continue; // vagy dobj hibát
                }

                $row = $modelClass::findOrFail($item['id']);

                // dátum frissítése
                if ($item['model'] === 'worksheet') {
                    $row->installation_date = $item['date'];
                } else { // appointment
                    $row->appointment_date = $item['date'];
                }

                // sorrend frissítése
                $row->sort_order = $item['sort_order'];

                $row->save();
            }

            return response()->json([
                'message' => 'Sikeres mentés!',
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Dátum/sorrend mentési hiba: ' . $e->getMessage());

            return response()->json([
                'message' => 'Hiba történt a mentés során.',
                'errors' => $e->getMessage(),
            ], 500);
        }
    }


}
