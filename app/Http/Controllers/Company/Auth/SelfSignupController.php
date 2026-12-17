<?php

namespace App\Http\Controllers\Company\Auth;

use App\Facades\Hashids;
use App\Http\Controllers\Controller;
use App\Http\Requests\SelfSignupRequest;
use App\Mail\SignupVerificationMail;
use App\Models\Company;
use App\Models\Currency;
use App\Models\User;
use App\Services\Company\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Silber\Bouncer\BouncerFacade;

class SelfSignupController extends Controller
{
    public function __construct(private readonly CompanyService $companyService) {}

    public function config(): JsonResponse
    {
        return response()->json([
            'enabled' => (bool) config('signup.enabled'),
            'terms_url' => config('signup.terms_url'),
            'privacy_url' => config('signup.privacy_url'),
            'currencies' => config('signup.enabled')
                ? Currency::orderBy('name')->get(['id', 'code', 'name'])
                : [],
        ]);
    }

    public function store(SelfSignupRequest $request): JsonResponse
    {
        abort_unless(config('signup.enabled'), 404);

        // Honeypot: a bot fills the hidden field. Answer like a success so it learns nothing.
        if ($request->filled('website')) {
            return $this->accepted();
        }

        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => $request->password,
                'verification_required' => true,
                'terms_version' => config('signup.terms_version'),
                'terms_accepted_at' => now(),
            ]);
            $user->setSettings(['language' => 'default']);

            $company = Company::create([
                'name' => $request->company_name,
                'slug' => Str::slug($request->company_name),
                'email' => $request->email,
                'owner_id' => $user->id,
            ]);
            $company->unique_hash = Hashids::connection(Company::class)->encode($company->id);
            $company->save();

            $this->companyService->setupDefaults($company);
            $user->companies()->attach($company->id);
            BouncerFacade::scope()->to($company->id);
            $user->assign('owner');
            $company->address()->create(['country_id' => $request->country_id]);

            return $user;
        });

        $this->sendVerification($user);

        return $this->accepted(201);
    }

    public function verify(Request $request, User $user): RedirectResponse
    {
        if ($user->verification_required) {
            $user->forceFill(['verification_required' => false, 'email_verified_at' => now()])->save();
        }

        return redirect('/login?verified=1');
    }

    public function resend(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);

        $user = User::whereRaw('LOWER(email) = ?', [strtolower($request->email)])
            ->where('verification_required', true)
            ->first();

        if ($user && config('signup.enabled')) {
            $this->sendVerification($user);
        }

        return $this->accepted(202);
    }

    private function sendVerification(User $user): void
    {
        // Built on APP_URL, never on the request Host header, so a spoofed Host cannot point the emailed link elsewhere.
        URL::forceRootUrl(config('app.url'));
        URL::forceScheme(parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: null);
        try {
            $url = URL::temporarySignedRoute(
                'signup.verify',
                now()->addMinutes(config('signup.verification_ttl_minutes')),
                ['user' => $user->id],
            );
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }

        try {
            Mail::to($user->email)->send(new SignupVerificationMail($user, $url));
        } catch (\Throwable $e) {
            Log::warning('signup verification mail failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    private function accepted(int $status = 201): JsonResponse
    {
        return response()->json([
            'message' => 'Check your email to confirm your address before you log in.',
            'verification_required' => true,
        ], $status);
    }
}
