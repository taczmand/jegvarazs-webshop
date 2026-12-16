<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessage;
use App\Mail\NewAppointment;
use App\Mail\PromotionApplication;
use App\Models\Appointment;
use App\Models\BasicData;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CompanySite;
use App\Models\Download;
use App\Models\Employee;
use App\Models\Lead;
use App\Models\NewsletterSubscription;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\PromotionCoupon;
use App\Models\PromotionCouponUsage;
use App\Models\Regulation;
use App\Models\Searched;
use App\Models\Tag;
use App\Models\WatchedProduct;
use App\Services\Ai\SearchQueryAssistant;
use App\Services\Search\ProductSearchService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PagesController extends Controller
{
    public function index() {
        $all_categories = Category::with([
            'products' => function ($q) {
                $q->with(['photos' => function ($q2) {
                    $q2->where('is_main', true);
                }]);
            }
        ])
            ->active()
            ->orderBy('title', 'asc')
            ->get();

        // Akciós termékek a slider-hez
        $sale_products = Product::where('status', 'active')
            ->whereHas('tags', function($q) {
                $q->where('name', 'Akciós');
            })
            ->inRandomOrder()
            ->with(['photos' => function($q) {
                $q->orderBy('id', 'asc');
            }])
            ->get();

        $last_blogs = BlogPost::latest()
            ->where('status', 'published')
            ->take(3)
            ->get();

        $brands = Brand::all();

        return view('pages.index', [
            'all_categories' => $all_categories,
            'sale_products' => $sale_products,
            'last_blogs' => $last_blogs,
            'brands' => $brands
        ]);

    }

    public function blog() {
        $blogs = BlogPost::where('status', 'published')->latest()->paginate(10);

        return view('pages.blog.index', compact('blogs'));
    }

    public function blogPost($slug) {
        $blog = BlogPost::where('slug', $slug)->firstOrFail();

        return view('pages.blog.show', compact('blog'));
    }

    public function about() {

        return view('pages.about');
    }

    public function ginopplusz() {
        return view('pages.ginopplusz');
    }

    public function contact() {
        $employees = Employee::all();
        $company_sites = CompanySite::all();
        return view('pages.contact', compact('employees', 'company_sites'));
    }

    public function downloads() {
        $downloads = Download::where('status', 'active')->get();
        return view('pages.downloads', compact('downloads'));
    }

    public function appointment() {

        return view('pages.appointment');
    }

    public function offer() {

        return view('pages.offer');
    }

    public function promotion($slug = 'karacsonyi-klima-promocio') {
        $promotion = Promotion::where('slug', $slug)->firstOrFail();

        $today = now()->toDateString();
        $startsAt = $promotion->starts_at?->toDateString();
        $endsAt = $promotion->ends_at?->toDateString();

        if (($startsAt && $today < $startsAt) || ($endsAt && $today > $endsAt)) {
            return redirect()->route('index');
        }

        $promotions = Promotion::where('active', true)->orderBy('name')->get();
        $regulation = Regulation::find(5);

        return view('pages.promotion', compact('promotion', 'promotions', 'regulation'));
    }

    public function promotionApply(Request $request) {
        $token = $request->input('g-recaptcha-response');

        $response = Http::asForm()->post(
            'https://www.google.com/recaptcha/api/siteverify',
            [
                'secret'   => config('services.recaptcha.secret'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ]
        );

        $data = $response->json();

        if (!($data['success'] ?? false) || ($data['score'] ?? 0) < 0.5) {
            return redirect()->back()->withErrors([
                'promotion' => "Nem sikerült az űrlap elküldése, kérem próbálja újra. (reCAPTCHA hiba vagy BOT)"
            ])->withInput();
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^(?!.*\d).+$/u'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9+\s().-]+$/',
                function ($attribute, $value, $fail) {
                    $digitsOnly = preg_replace('/\D+/', '', (string) $value);
                    $length = strlen($digitsOnly);

                    if ($length < 9 || $length > 15) {
                        $fail('A telefonszám nem megfelelő.');
                    }
                },
            ],
            'email' => 'required|email|max:255',
            'promotion_id' => 'required|string|max:255',
            'terms' => 'required|accepted',
        ], [
            'name.regex' => 'A név nem tartalmazhat számot.',
            'phone.regex' => 'A telefonszám formátuma nem megfelelő.',
        ]);

        $promotion = Promotion::where('name', $request->promotion_id)->first()
            ?? Promotion::where('active', true)->orderBy('id')->firstOrFail();

        $coupon = PromotionCoupon::where('promotion_id', $promotion->id)
            ->whereDoesntHave('usages')
            ->inRandomOrder()
            ->first();

        $couponCode = null;
        $usage = null;
        if ($coupon) {
            $couponCode = $coupon->code;
            $usage = PromotionCouponUsage::create([
                'promotion_coupon_id' => $coupon->id,
                'email' => $request->email,
            ]);
        }

        $couponImage = null;
        $giftName = null;
        $giftSets = null;
        if (stripos($request->promotion_id, 'Air Fryer') !== false) {
            $couponImage = 'airfryer_kupon.png';
            $giftName = 'DUAL ZONE AIR FRYER';
            $giftSets = '2 szett klímaberendezés';
        } elseif (stripos($request->promotion_id, 'TV') !== false) {
            $couponImage = 'tv_kupon.png';
            $giftName = '40" SMART LED TV';
            $giftSets = '3 szett klímaberendezés';
        }

        try {
            Lead::create([
                'lead_id' => Str::uuid(),
                'form_id' => '1',
                'form_name' => 'Weboldalról promóció jelentkezés',
                'full_name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'status' => 'Új',
                'comment' => 'Promóció: ' . $request->promotion_id
                    . ($couponCode ? ' | Kuponkód: ' . $couponCode : '')
                    . ' | Cím: ' . $request->address,
                'data' => json_encode([
                    'promotion_id' => $promotion->id,
                    'promotion_name' => $promotion->name,
                    'address' => $request->address,
                    'coupon_code' => $couponCode,
                ]),
            ]);
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['promotion' => $e->getMessage()])->withInput();
        }

        try {
            $mail = Mail::to($request->email);
            $mail->send(new PromotionApplication([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'address' => $request->address,
                'promotion_name' => $promotion->name,
                'coupon_code' => $couponCode,
                'coupon_image' => $couponImage,
                'gift_name' => $giftName,
                'gift_sets' => $giftSets,
            ]));

            // For debug
            /*return (new PromotionApplication([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'address' => $request->address,
                'promotion_name' => $promotion->name,
                'coupon_code' => $couponCode,
                'coupon_image' => $couponImage,
                'gift_name' => $giftName,
                'gift_sets' => $giftSets,
            ]))->render();*/

            if ($usage) {
                $usage->sent_at = now();
                $usage->save();
            }
        } catch (\Exception $e) {
            \Log::warning('Promotion application email failed: ' . $e->getMessage());
        }

        return redirect()->back()->with('success', 'Köszönjük! Jelentkezésed rögzítettük, hamarosan felvesszük veled a kapcsolatot.');
    }

    public function product() {

        $product = Product::where('slug', $slug)->firstOrFail();

        return view('pages.products.show', compact('product'));
    }

    public function addAppointment(Request $request)
    {
        $token = $request->input('g-recaptcha-response');

        $response = Http::asForm()->post(
            'https://www.google.com/recaptcha/api/siteverify',
            [
                'secret'   => config('services.recaptcha.secret'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ]
        );

        $data = $response->json();

        if (!($data['success'] ?? false) || ($data['score'] ?? 0) < 0.5) {
            return response()->json([
                'result' => 'error',
                'error_message' => "Nem sikerült az űrlap elküldése, kérem próbálja újra. (reCAPTCHA hiba vagy BOT)"
            ]);
        }

        // Validáció
        $request->validate([
            'name'  => ['required', 'string', 'max:255', 'regex:/^(?!.*\d).+$/u'],
            'email' => 'required|email|max:255',
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9+\s().-]+$/',
                function ($attribute, $value, $fail) {
                    $digitsOnly = preg_replace('/\D+/', '', (string) $value);
                    $length = strlen($digitsOnly);

                    if ($length < 9 || $length > 15) {
                        $fail('A telefonszám nem megfelelő.');
                    }
                },
            ],
            'appointment_type' => 'required|in:Karbantartás,Felmérés,Egyéb',
        ], [
            'name.regex' => 'A név nem tartalmazhat számot.',
            'phone.regex' => 'A telefonszám formátuma nem megfelelő.',
        ]);

        try {

            $appointment = Appointment::create([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'zip_code' => $request->zip_code,
                'city' => $request->city,
                'address_line' => $request->address_line,
                'appointment_type' => $request->appointment_type,
                'message' => $request->message
            ]);

            if ($request->appointment_type == 'Érdeklődés' || $request->appointment_type == 'Felmérés') {
                Lead::create([
                    'lead_id' => Str::uuid(),
                    'form_id' => '1',
                    'form_name' => 'Weboldalról érdeklődés',
                    'full_name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'city' => $request->city,
                    'status' => 'Új',
                    'comment' => $request->message,
                    'data' => json_encode(array("field_data" =>  null))
                ]);
            }

            $mail = Mail::to($request->email);
            if (!app()->environment('local')) {
                $mail->bcc('jegvarazsiroda@gmail.com');
            }
            $mail->send(new NewAppointment($appointment));

        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'error_message' => $e->getMessage()], 200);
        }

        return redirect()->back()->with('success', 'Az időpontfoglalás sikeresen elküldve!');
    }

    public function addOffer(Request $request) {
        $token = $request->input('g-recaptcha-response');

        $response = Http::asForm()->post(
            'https://www.google.com/recaptcha/api/siteverify',
            [
                'secret'   => config('services.recaptcha.secret'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ]
        );

        $data = $response->json();

        if (!($data['success'] ?? false) || ($data['score'] ?? 0) < 0.5) {
            return response()->json([
                'result' => 'error',
                'error_message' => "Nem sikerült az űrlap elküldése, kérem próbálja újra. (reCAPTCHA hiba vagy BOT)"
            ]);
        }

        // Validáció
        $request->validate([
            'name'  => ['required', 'string', 'max:255', 'regex:/^(?!.*\d).+$/u'],
            'email' => 'required|email|max:255',
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^[0-9+\s().-]+$/',
                function ($attribute, $value, $fail) {
                    $digitsOnly = preg_replace('/\D+/', '', (string) $value);
                    $length = strlen($digitsOnly);

                    if ($length < 9 || $length > 15) {
                        $fail('A telefonszám nem megfelelő.');
                    }
                },
            ],
            'location' => ['required', 'string', 'max:255'],
        ], [
            'name.regex' => 'A név nem tartalmazhat számot.',
            'phone.regex' => 'A telefonszám formátuma nem megfelelő.',
        ]);

        try {

            Lead::create([
                'lead_id' => Str::uuid(),
                'form_id' => '1',
                'form_name' => 'Weboldalról ajánlatkérés',
                'full_name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'city' => $request->location,
                'status' => 'Új',
                'comment' => $request->message,
                'data' => json_encode(array("field_data" =>  null))
            ]);

        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'error_message' => $e->getMessage()], 200);
        }

        return redirect()->back()->with('success', 'Az ajánlatkérés sikeresen elküldve!');
    }

    public function search(Request $request) {
        $query = $request->input('query');

        if (!$query) {
            return redirect()->back()->with('error', 'Kérjük, adjon meg keresési kifejezést.');
        }

        $engine = (string) config('services.product_search.engine', 'normal');

        $queryProducts = app(ProductSearchService::class)
            ->query($query, $engine)
            ->with([
                'category',
                'photos' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
            ]);

        // Paginate
        $products = $queryProducts->paginate(12)->appends(['query' => $query]);

        Searched::create([
            'search_term' => $query,
            'number_of_hits' => $products->total(),
            'ip_address' => $request->ip()
        ]);

        return view('pages.search_results', compact('products', 'query'));
    }

    public function searchAutocomplete(Request $request)
    {
        $query = (string) $request->input('query', '');
        $query = trim($query);

        if (mb_strlen($query) < 2) {
            return response()->json([
                'query' => $query,
                'categories' => [],
                'products' => [],
            ]);
        }

        $engine = (string) config('services.product_search.engine', 'normal');

        $baseQuery = app(ProductSearchService::class)
            ->query($query, $engine);

        $categoryCounts = (clone $baseQuery)
            ->reorder()
            ->selectRaw('cat_id, COUNT(*) as cnt')
            ->whereNotNull('cat_id')
            ->groupBy('cat_id')
            ->orderByDesc('cnt')
            ->limit(6)
            ->pluck('cnt', 'cat_id');

        $categoryIds = $categoryCounts->keys()->map(fn ($v) => (int) $v)->all();
        $categoriesById = Category::query()
            ->whereIn('id', $categoryIds)
            ->get()
            ->keyBy('id');

        $categories = [];
        foreach ($categoryIds as $catId) {
            $cat = $categoriesById->get($catId);
            if (!$cat) {
                continue;
            }

            $catImage = asset('storage/static_media/no-image.jpg');
            $productWithPhoto = Product::query()
                ->where('status', 'active')
                ->where('cat_id', $catId)
                ->whereHas('photos')
                ->with(['photos' => function ($q) {
                    $q->orderBy('id', 'asc');
                }])
                ->orderBy('id', 'asc')
                ->first();
            if ($productWithPhoto) {
                $mainPhoto = $productWithPhoto->photos->firstWhere('is_main', true) ?? $productWithPhoto->photos->first();
                if ($mainPhoto?->path) {
                    $catImage = asset('storage/' . $mainPhoto->path);
                }
            }

            $categories[] = [
                'id' => (int) $cat->id,
                'title' => (string) $cat->title,
                'url' => route('products.resolve', ['slugs' => $cat->getFullSlug()]),
                'image' => $catImage,
                'hits' => (int) ($categoryCounts[$catId] ?? 0),
            ];
        }

        $products = (clone $baseQuery)
            ->with([
                'category',
                'photos' => function ($q) {
                    $q->orderBy('id', 'asc');
                },
                'tags',
            ])
            ->limit(8)
            ->get()
            ->map(function (Product $p) {
                $fullSlug = $p->category ? ($p->category->getFullSlug() . '/' . $p->slug) : $p->slug;
                $mainPhoto = $p->photos->firstWhere('is_main', true) ?? $p->photos->first();

                $tags = [];
                foreach ($p->tags ?? [] as $t) {
                    $name = isset($t->name) ? trim((string) $t->name) : '';
                    if ($name !== '') {
                        $tags[] = $name;
                    }
                }
                $tags = array_slice(array_values(array_unique($tags)), 0, 3);

                return [
                    'id' => (int) $p->id,
                    'title' => (string) $p->title,
                    'url' => route('products.resolve', ['slugs' => $fullSlug]),
                    'image' => $mainPhoto?->path ? asset('storage/' . $mainPhoto->path) : asset('storage/static_media/no-image.jpg'),
                    'tags' => $tags,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'query' => $query,
            'categories' => $categories,
            'products' => $products,
        ]);
    }

    public function newSubscription(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255'
        ]);

        // Ellenőrizzük, hogy a felhasználó nem adta-e meg az email címét
        if (!$request->email) {
            return response()->json(['result' => 'error', 'error_message' => 'Kérjük, adja meg az email címét.'], 200);
        }
        // Ellenőrizzük, hogy az email cím formátuma helyes-e
        if (!filter_var($request->email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['result' => 'error', 'error_message' => 'Kérjük, adjon meg egy érvényes email címet.'], 200);
        }

        // Ellenőrizzük, hogy a felhasználó már fel van-e iratkozva
        $existingSubscription = NewsletterSubscription::where('email', $request->email)->first();
        if ($existingSubscription) {
            return response()->json(['result' => 'error', 'error_message' => 'Ez az email cím már fel van iratkozva a hírlevélre.'], 200);
        }

        try {
            NewsletterSubscription::create([
                'email' => $request->email
            ]);
            return response()->json(['result' => 'success', 'message' => 'Sikeresen feliratkozott a hírlevélre!'], 200);
        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'error_message' => $e->getMessage()], 200);
        }
    }

    public function newContactForm(Request $request)
    {
        $request->validate([
            'contact_name' => ['required', 'string', 'max:100', 'regex:/^[\p{L}][\p{L}\s\'.\-]*$/u'],
            'contact_email' => 'required|email|max:255',
            'contact_message' => 'required|string|max:5000'
        ], [
            'contact_name.regex' => 'A név csak betűket, szóközt, kötőjelet és aposztrófot tartalmazhat.',
        ]);
        // Ellenőrizzük, hogy a felhasználó nem adta-e meg az email címét
        if (!$request->contact_email) {
            return response()->json(['result' => 'error', 'error_message' => 'Kérjük, adja meg az email címét.'], 200);
        }
        // Ellenőrizzük, hogy az email cím formátuma helyes-e
        if (!filter_var($request->contact_email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['result' => 'error', 'error_message' => 'Kérjük, adjon meg egy érvényes email címet.'], 200);
        }

        try {
            if ($request->input('contact_email')) {
                $contactData = [
                    'contact_name' => $request->input('contact_name'),
                    'contact_email' => $request->input('contact_email'),
                    'contact_message' => $request->input('contact_message'),
                ];

                if (!app()->environment('local')) {
                    Mail::to('jegvarazsiroda@gmail.com')
                        ->send(new ContactMessage($contactData));
                }
            }

            return response()->json(['result' => 'success', 'message' => 'Sikeresen elküldve!'], 200);
        } catch (\Exception $e) {
            return response()->json(['result' => 'error', 'error_message' => $e->getMessage()], 200);
        }
    }

    public function incognito() {
        Cookie::queue('incognito_mode', 'jegvarazs', 60 * 24 * 60);
        return redirect('/');
    }
}
