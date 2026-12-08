<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Package;
use App\Models\Subscription;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\UserExtensionDevice;
use App\Services\CurrencyHelper;
use App\Models\SubscriptionAddon;
use App\Support\AddonCatalog;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    /**
     * Show subscription page
     */
    public function index()
    {
        $user = Auth::user();

        // Team members cannot access subscription page
        // They inherit subscription from their company owner
        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions. Please contact your company administrator.');
        }

        // Get user's current active or pending subscription
        $currentSubscription = $user->subscriptions()
            ->with(['package.features', 'paymentMethod'])
            ->whereIn('status', ['active', 'pending'])
            ->orderBy('created_at', 'desc')
            ->first();

        // Get current plan details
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

        // Get available packages based on user type
        // If user is company, show company packages, otherwise show user packages
        if ($user->isCompany()) {
            $availablePlans = Package::active()
                ->forCompany()
                ->with('features')
                ->orderBy('price', 'asc')
                ->get();
        } else {
            $availablePlans = Package::active()
                ->forUser()
                ->with('features')
                ->orderBy('price', 'asc')
                ->get();
        }

        // Get all active payment methods
        $paymentMethods = PaymentMethod::where('is_active', 1)
            ->orderBy('sort_order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        // Calculate usage statistics
        $currentMonth = now()->startOfMonth();

        // Get all user IDs that should be counted for this quota (company + all team members)
        // Since team members can't access this page, $user is always the company owner
        $userIds = [$user->id];
        if ($user->isCompany()) {
            $teamMemberIds = $user->teamMembers()->pluck('id')->toArray();
            $userIds = array_merge($userIds, $teamMemberIds);
        }

        // Monthly leads - count saved leads this month for company + all team members
        $monthlyLeadsUsed = \App\Models\SavedLead::whereIn('user_id', $userIds)
            ->where('created_at', '>=', $currentMonth)
            ->count();

        // Daily leads: how many leads saved today vs daily_leads_limit
        $todayLeadsUsed = \App\Models\SavedLead::whereIn('user_id', $userIds)
            ->whereDate('created_at', today())
            ->count();

        $dailyLeadsLimit = 0;
        $exportLeadsUnlimited = false;
        $maxDevices = 1;

        if ($currentPlan && $currentPlan['package']) {
            foreach ($currentPlan['package']->features as $feature) {
                if ($feature->feature_key === 'daily_leads_limit') {
                    $dailyLeadsLimit = ($feature->is_unlimited || $feature->feature_value === 'unlimited') ? 999999 : (int)$feature->feature_value;
                }
                if ($feature->feature_key === 'export_leads') {
                    $exportLeadsUnlimited = ($feature->is_unlimited || $feature->feature_value === 'unlimited');
                }
                if ($feature->feature_key === 'max_devices') {
                    $maxDevices = (int)$feature->feature_value;
                }
            }
        }

        // Calculate total searches this month (for analytics) - company + all team members
        $monthlySearches = \App\Models\SearchHistory::whereIn('user_id', $userIds)
            ->where('created_at', '>=', $currentMonth)
            ->count();

        // Calculate last month searches for comparison
        $lastMonth = now()->subMonth()->startOfMonth();
        $lastMonthEnd = now()->subMonth()->endOfMonth();
        $lastMonthSearches = \App\Models\SearchHistory::whereIn('user_id', $userIds)
            ->whereBetween('created_at', [$lastMonth, $lastMonthEnd])
            ->count();

        // Calculate last month leads for comparison
        $lastMonthLeads = \App\Models\SavedLead::whereIn('user_id', $userIds)
            ->whereBetween('created_at', [$lastMonth, $lastMonthEnd])
            ->count();

        // Calculate percentage changes
        $searchesChange = $lastMonthSearches > 0
            ? round((($monthlySearches - $lastMonthSearches) / $lastMonthSearches) * 100)
            : ($monthlySearches > 0 ? 100 : 0);

        $leadsChange = $lastMonthLeads > 0
            ? round((($monthlyLeadsUsed - $lastMonthLeads) / $lastMonthLeads) * 100)
            : ($monthlyLeadsUsed > 0 ? 100 : 0);

        // Get billing history - last 5 completed payments
        $billingHistory = Payment::where('user_id', $user->id)
            ->with(['subscription.package', 'paymentMethod'])
            ->completed()
            ->orderBy('paid_at', 'desc')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // Get user's payment method (if any)
        $userPaymentMethod = null;
        if ($currentPlan && $currentPlan['subscription']->paymentMethod) {
            $userPaymentMethod = $currentPlan['subscription']->paymentMethod;
        }

        // Usage data (daily leads vs limit)
        $usageData = [
            'daily_leads' => [
                'used'       => $todayLeadsUsed,
                'limit'      => $dailyLeadsLimit,
                'unlimited'  => $dailyLeadsLimit >= 999999,
                'remaining'  => $dailyLeadsLimit >= 999999 ? 999999 : max(0, $dailyLeadsLimit - $todayLeadsUsed),
                'percentage' => ($dailyLeadsLimit > 0 && $dailyLeadsLimit < 999999)
                                    ? round(($todayLeadsUsed / $dailyLeadsLimit) * 100) : 0,
            ],
            'export_leads' => [
                'unlimited' => $exportLeadsUnlimited,
            ],
            'max_devices' => $maxDevices,
        ];

        // Analytics data
        $analyticsData = [
            'monthly_searches' => $monthlySearches,
            'searches_change' => $searchesChange,
            'monthly_leads' => $monthlyLeadsUsed,
            'leads_change' => $leadsChange,
        ];

        $currency = CurrencyHelper::getVisitorCurrency();

        // Devices this user has registered via the extension
        $myDevices = UserExtensionDevice::where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('last_seen_at', 'desc')
            ->get();

        // AI and email usage of the current plan: [label, icon, used, limit (-1 unlimited, 0 not included), period]
        $owner = $user->getAccountOwner();
        $aiQuota = app(\App\Services\Ai\AiQuota::class);
        $resendQuota = app(\App\Services\Resend\ResendQuota::class);
        $gmail = app(\App\Services\Gmail\OutboundEmailService::class);
        // Admin lock message for a usage tile: the first locked key wins (null when nothing is locked)
        $lockOf = function (array $keys) use ($user) {
            foreach ($keys as $key) {
                if ($message = \App\Services\PlanFeatures::lockMessage($user, $key)) {
                    return $message;
                }
            }
            return null;
        };
        $featureUsage = [
            ['AI Website Analyses', 'fa-magnifying-glass-chart', $aiQuota->used($owner, 'website_audit'), $aiQuota->limit($user, 'website_audit'), 'this month', $lockOf(['ai_sales_profile_enabled', 'ai_audits_monthly'])],
            ['AI Email Drafts', 'fa-wand-magic-sparkles', $aiQuota->used($owner, 'email_draft'), $aiQuota->limit($user, 'email_draft'), 'this month', $lockOf(['ai_sales_profile_enabled', 'ai_email_drafts_monthly'])],
            ['Gmail Emails', 'fa-envelope', \App\Services\PlanFeatures::enabled($user, 'gmail_sending_enabled') ? $gmail->sentToday($user) : 0, \App\Services\PlanFeatures::enabled($user, 'gmail_sending_enabled') ? $gmail->dailyLimit($user) : 0, 'today', $lockOf(['gmail_sending_enabled', 'email_sends_daily'])],
            ['Resend Emails', 'fa-paper-plane', $resendQuota->used($owner, \App\Services\Resend\ResendQuota::MONTHLY), $resendQuota->limit($user, \App\Services\Resend\ResendQuota::MONTHLY), 'this month', $lockOf(['resend_connection_enabled', 'resend_emails_monthly'])],
        ];

        return view('user.subscription', compact(
            'featureUsage',
            'user',
            'currentPlan',
            'availablePlans',
            'paymentMethods',
            'usageData',
            'analyticsData',
            'billingHistory',
            'userPaymentMethod',
            'currency',
            'myDevices'
        ));
    }

    /**
     * Handle subscription upgrade
     */
    public function upgrade(Request $request)
    {
        $user = Auth::user();

        // Team members cannot upgrade subscription
        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions. Please contact your company administrator.');
        }

        $request->validate([
            'plan_id' => 'required|string',
        ]);
        
        // Subscription upgrade logic yahan add karna
        
        return redirect()->route('user.subscription')->with('success', 'Subscription upgraded successfully');
    }

    /**
     * Cancel active subscription
     */
    public function cancelPlan(Request $request)
    {
        $user = Auth::user();

        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions.');
        }

        $subscription = $user->subscriptions()
            ->whereIn('status', ['active', 'pending'])
            ->orderBy('created_at', 'desc')
            ->first();

        if (!$subscription) {
            return redirect()->route('user.subscription')->with('error', 'No active subscription found.');
        }

        $subscription->update(['status' => 'cancelled']);

        return redirect()->route('user.subscription')->with('success', 'Your plan has been cancelled successfully.');
    }

    /**
     * Free plan auto-approve — no payment required
     */
    public function applyFreePlan(Request $request)
    {
        $user = Auth::user();

        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions. Please contact your company administrator.');
        }

        $request->validate([
            'package_id' => 'required|exists:packages,id',
        ]);

        $package = Package::find($request->package_id);

        if ((float)$package->price !== 0.0) {
            return redirect()->route('user.subscription')->with('error', 'This plan requires payment.');
        }

        // Cancel any existing active/pending subscription
        $user->subscriptions()
            ->whereIn('status', ['active', 'pending'])
            ->update(['status' => 'cancelled']);

        Subscription::create([
            'package_id'  => $package->id,
            'user_id'     => $user->id,
            'amount_paid' => 0,
            'start_date'  => now(),
            'end_date'    => now()->addDays(3),
            'status'      => 'active',
            'is_trial'    => true,
        ]);

        return redirect()->route('user.subscription')->with('success', 'Free plan activated successfully! Enjoy your access.');
    }

    /**
     * User payment screenshot submit — pending subscription banao
     */
    public function submitPayment(Request $request)
    {
        $user = Auth::user();

        // Team members cannot submit payment
        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions. Please contact your company administrator.');
        }

        $request->validate([
            'package_id'        => 'required|exists:packages,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'screenshot'        => 'required|file|image|mimes:jpg,jpeg,png,gif,webp|extensions:jpg,jpeg,png,gif,webp|max:5120',
            'addons'            => 'nullable|array|max:10',
            'addons.*'          => 'string|max:32',
            'quantities'        => 'nullable|array',
            'quantities.*'      => 'nullable|integer|min:1|max:' . AddonCatalog::MAX_QUANTITY,
        ]);
        $package = Package::find($request->package_id);

        // Paid add-ons chosen on the pricing card (only on paid packages). Prices come from the
        // server, never from the form: monthly price, x 12 on a yearly plan.
        $addons = AddonCatalog::availableFor($package) ? AddonCatalog::cleanQuantities($request->input('addons'), $request->input('quantities')) : [];
        $addonPrices = [];
        foreach ($addons as $key => $qty) {
            $addonPrices[$key] = round(AddonCatalog::price($key, $package) * $qty, 2);
        }
        $total = round((float) $package->price + array_sum($addonPrices), 2);

        // Payment proofs are private: stored outside the web root (storage/app/private/payments)
        // and only viewable by admins through admin.payments.screenshot.
        $screenshotPath = \App\Support\SecureUpload::storePrivate($request->file('screenshot'), 'payments');

        DB::transaction(function () use ($package, $user, $request, $screenshotPath, $addons, $addonPrices, $total) {
            // Pending subscription banao
            $subscription = Subscription::create([
                'package_id'        => $package->id,
                'user_id'           => $user->id,
                'payment_method_id' => $request->payment_method_id,
                'amount_paid'       => $total,
                'start_date'        => now(),
                'status'            => 'pending',
            ]);

            // Pending payment record banao
            $payment = Payment::create([
                'subscription_id'   => $subscription->id,
                'user_id'           => $user->id,
                'payment_method_id' => $request->payment_method_id,
                'amount'            => $total,
                'currency'          => $package->currency ?? 'PKR',
                'status'            => 'pending',
                'screenshot'        => $screenshotPath,
                'metadata'          => $addonPrices ? ['type' => 'plan', 'plan_price' => (float) $package->price, 'addons' => $addonPrices, 'quantities' => $addons] : null,
            ]);

            // Add-ons wait with the plan; they turn on when the admin activates it
            foreach ($addonPrices as $key => $price) {
                SubscriptionAddon::createRow([
                    'subscription_id' => $subscription->id,
                    'user_id'         => $user->id,
                    'payment_id'      => $payment->id,
                    'addon_key'       => $key,
                    'quantity'        => $addons[$key],
                    'amount'          => $price,
                    'status'          => 'pending',
                    'with_plan'       => true,
                ]);
            }
        });

        // NOTE: Invoice email will be sent when admin approves the payment
        // Not sending invoice email here because payment is still pending

        return redirect()->back()->with('payment_success', true);
    }

    /**
     * Buy paid add-ons for the plan the user already has (payment screenshot, admin approves).
     * An add-on can be bought again at any time (e.g. when a monthly quota runs out): units add up,
     * so AI Outreach x2 gives 400 analyses/month. It lasts until that plan ends and costs the
     * monthly price x the months left on the plan (at least one) x the quantity.
     */
    public function submitAddonPayment(Request $request)
    {
        $user = Auth::user();

        if ($user->isTeamMember()) {
            return redirect()->route('user.dashboard')->with('error', 'Team members cannot manage subscriptions. Please contact your company administrator.');
        }

        $request->validate([
            'addons'            => 'required|array|min:1|max:10',
            'addons.*'          => 'string|max:32',
            'quantities'        => 'nullable|array',
            'quantities.*'      => 'nullable|integer|min:1|max:' . AddonCatalog::MAX_QUANTITY,
            'payment_method_id' => 'required|exists:payment_methods,id',
            'screenshot'        => 'required|file|image|mimes:jpg,jpeg,png,gif,webp|extensions:jpg,jpeg,png,gif,webp|max:5120',
        ]);

        $subscription = $user->subscriptions()
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->with('package')
            ->orderByDesc('created_at')
            ->first();

        if (!$subscription || !AddonCatalog::availableFor($subscription->package)) {
            return redirect()->route('user.subscription')->with('error', 'Add-ons can be added to an active paid plan. Please choose a plan first.');
        }

        $addons = AddonCatalog::cleanQuantities($request->input('addons'), $request->input('quantities'));
        if (!$addons) {
            return redirect()->route('user.subscription')->with('error', 'Please choose an add-on.');
        }

        $prices = [];
        foreach ($addons as $key => $qty) {
            $prices[$key] = AddonCatalog::priceForRunning($key, $subscription, $qty);
        }
        $total = round(array_sum($prices), 2);

        $screenshotPath = \App\Support\SecureUpload::storePrivate($request->file('screenshot'), 'payments');

        DB::transaction(function () use ($subscription, $user, $request, $screenshotPath, $addons, $prices, $total) {
            $payment = Payment::create([
                'subscription_id'   => $subscription->id,
                'user_id'           => $user->id,
                'payment_method_id' => $request->payment_method_id,
                'amount'            => $total,
                'currency'          => $subscription->package->currency ?? 'PKR',
                'status'            => 'pending',
                'screenshot'        => $screenshotPath,
                'notes'             => 'Add-on: ' . implode(', ', array_map(fn ($k) => AddonCatalog::name($k) . ($addons[$k] > 1 ? ' x' . $addons[$k] : ''), array_keys($prices))),
                'metadata'          => ['type' => 'addon', 'addons' => $prices, 'quantities' => $addons, 'months' => AddonCatalog::monthsLeft($subscription)],
            ]);

            foreach ($prices as $key => $price) {
                SubscriptionAddon::createRow([
                    'subscription_id' => $subscription->id,
                    'user_id'         => $user->id,
                    'payment_id'      => $payment->id,
                    'addon_key'       => $key,
                    'quantity'        => $addons[$key],
                    'amount'          => $price,
                    'status'          => 'pending',
                    'with_plan'       => false,
                ]);
            }
        });

        return redirect()->route('user.subscription')->with('payment_success', true);
    }
}
