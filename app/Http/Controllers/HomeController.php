<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Package;
use App\Models\PaymentMethod;
use App\Services\CurrencyHelper;
use App\Models\UserFeedback;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    /**
     * Display the home page.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $allPackages = Package::active()
            ->with('features')
            ->orderBy('price')
            ->get();

        $userPackages    = $allPackages->filter(fn($p) => $p->package_for === 'user');
        $companyPackages = $allPackages->filter(fn($p) => $p->package_for === 'company');

        $paymentMethods = PaymentMethod::active()->get();

        $currency = CurrencyHelper::getVisitorCurrency();

        // Get current plan for authenticated users
        $currentPlan = null;
        if (Auth::check()) {
            $user = Auth::user();
            $currentSubscription = $user->subscriptions()
                ->with(['package.features', 'paymentMethod'])
                ->whereIn('status', ['active', 'pending'])
                ->orderBy('created_at', 'desc')
                ->first();

            $currentPlan = $currentSubscription ? [
                'subscription' => $currentSubscription,
                'package' => $currentSubscription->package,
                'status' => $currentSubscription->status,
                'is_pending' => $currentSubscription->status === 'pending',
                'is_active' => $currentSubscription->status === 'active',
                'start_date' => $currentSubscription->start_date,
                'end_date' => $currentSubscription->end_date,
                'amount_paid' => $currentSubscription->amount_paid,
            ] : null;
        }

        $feedbackReviews = $this->resolvedFeedbackReviews();

        return view('home', compact('userPackages', 'companyPackages', 'paymentMethods', 'currency', 'currentPlan', 'feedbackReviews'));
    }

    /**
     * Resolved user feedback (status = resolved in Admin > Feedback), shaped for the homepage reviews section.
     * Only the first name and last-name initial are shown publicly.
     */
    private function resolvedFeedbackReviews(): array
    {
        try {
            return UserFeedback::with('user:id,first_name,last_name,name')
                ->where('status', 'resolved')
                ->whereNotNull('message')
                ->where('message', '!=', '')
                ->latest()
                ->limit(30)
                ->get()
                ->map(function (UserFeedback $f) {
                    $user  = $f->user;
                    $first = trim((string) ($user->first_name ?? ''));
                    $last  = trim((string) ($user->last_name ?? ''));
                    if ($first === '' && !empty($user->name)) {
                        $parts = preg_split('/\s+/', trim($user->name));
                        $first = $parts[0] ?? '';
                        $last  = $parts[1] ?? '';
                    }
                    $name = $first !== ''
                        ? $first . ($last !== '' ? ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.' : '')
                        : 'CustomerNearMe User';

                    return [
                        'stars'    => max(1, min(5, (int) $f->rating)),
                        'text'     => Str::limit(trim($f->message), 400),
                        'name'     => $name,
                        'role'     => 'CustomerNearMe user',
                        'verified' => true,
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            report($e);
            return [];
        }
    }
}
