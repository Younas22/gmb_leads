<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserFeatureOverride;
use App\Services\FeatureOverrides;
use App\Support\PlanFeatureCatalog;
use App\Models\Subscription;
use App\Models\Package;
use App\Models\User;
use App\Models\PaymentMethod;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\UserExtensionDevice;
use App\Services\AffiliateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SubscriptionController extends Controller
{
    /**
     * Display a listing of subscriptions.
     */
    public function index(Request $request)
    {
        $query = Subscription::with(['user', 'package.features', 'paymentMethod', 'payments'])
            ->orderBy('subscriptions.created_at', 'desc');

        // AI usage of each subscription's account (requests and estimated cost) for the chosen period
        $aiPeriod = in_array($request->get('ai_period'), ['month', 'last_month', 'all'], true) ? $request->get('ai_period') : 'month';
        $aiInstalled = \Illuminate\Support\Facades\Schema::hasTable('ai_usage_logs');
        if ($aiInstalled) {
            $query->leftJoinSub($this->aiUsagePerOwner($aiPeriod), 'ai', 'ai.owner_user_id', '=', 'subscriptions.user_id')
                ->select('subscriptions.*')
                ->selectRaw('COALESCE(ai.requests, 0) as ai_requests, COALESCE(ai.cost, 0) as ai_cost');

            if ($request->filled('ai_requests_min') && is_numeric($request->ai_requests_min)) {
                $query->whereRaw('COALESCE(ai.requests, 0) >= ?', [(int) $request->ai_requests_min]);
            }
            if ($request->filled('ai_cost_min') && is_numeric($request->ai_cost_min)) {
                $query->whereRaw('COALESCE(ai.cost, 0) >= CAST(? AS DECIMAL(12,4))', [(float) $request->ai_cost_min]);
            }
        }

        // Filter by giveaway ('yes' = giveaway users only, 'no' = everyone else)
        if ($request->filled('giveaway')) {
            $query->where('subscriptions.is_giveaway', $request->giveaway === 'yes');
        }

        // Filter by package
        if ($request->filled('package_id')) {
            $query->where('subscriptions.package_id', $request->package_id);
        }

        // Filter by month (based on subscription start date)
        if ($request->filled('month')) {
            $date = Carbon::parse($request->month);
            $query->whereMonth('subscriptions.start_date', $date->month)
                  ->whereYear('subscriptions.start_date', $date->year);
        }

        $perPage = $request->get('per_page', 10);
        $perPage = $perPage === 'all' ? PHP_INT_MAX : (int) $perPage;

        $subscriptions = $query->paginate($perPage)->withQueryString();

        // Active device counts, keyed by user_id, for the "Devices" column
        $deviceCounts = UserExtensionDevice::whereIn('user_id', $subscriptions->pluck('user_id')->filter()->unique())
            ->where('is_active', true)
            ->selectRaw('user_id, count(*) as cnt')
            ->groupBy('user_id')
            ->pluck('cnt', 'user_id');

        $packages = Package::where('status', 'active')->get();
        $allPackages = Package::orderBy('name')->get();
        $users = User::where('user_type', 'user')->orderBy('name')->get();
        $paymentMethods = PaymentMethod::active()->get();

        // Default currency from settings
        $currencyCode = Setting::get('default_currency', 'PKR');
        $currencySymbol = ['PKR' => '₨', 'USD' => '$'][$currencyCode] ?? $currencyCode;

        // Stats
        $stats = [
            'total' => Subscription::count(),
            'active' => Subscription::where('status', 'active')->count(),
            'expired' => Subscription::where('status', 'expired')->count(),
            'cancelled' => Subscription::where('status', 'cancelled')->count(),
            'pending' => Subscription::where('status', 'pending')->count(),
            'total_revenue' => Payment::completed()->sum('amount'),
        ];

        // Users with custom features (admin overrides), for the badge on the Custom features action
        $customFeatureCounts = FeatureOverrides::installed()
            ? UserFeatureOverride::whereIn('user_id', $subscriptions->getCollection()->pluck('user_id')->filter()->unique())
                ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->pluck('total', 'user_id')->all()
            : [];

        return view('admin.subscriptions.index', compact('customFeatureCounts', 'subscriptions', 'packages', 'allPackages', 'users', 'paymentMethods', 'stats', 'currencyCode', 'currencySymbol', 'deviceCounts', 'aiPeriod', 'aiInstalled'));
    }

    /**
     * Requests and estimated cost (USD) per account owner from ai_usage_logs. Each request is
     * priced at its own model's rates from config('ai.pricing'); models without a price count as $0.
     */
    private function aiUsagePerOwner(string $period)
    {
        $cost = '0';
        $bindings = [];
        $pricing = (array) config('ai.pricing', []);
        if ($pricing) {
            $cost = 'CASE';
            foreach ($pricing as $model => $p) {
                $cost .= ' WHEN model = ? THEN (input_tokens * ? + output_tokens * ? + cache_read_tokens * ? + cache_write_tokens * ?) / 1000000.0';
                array_push($bindings, $model, (float) $p['input'], (float) $p['output'], (float) ($p['cache_read'] ?? 0), (float) ($p['cache_write'] ?? 0));
            }
            $cost .= ' ELSE 0 END';
        }

        $logs = DB::table('ai_usage_logs')
            ->select('owner_user_id')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw("SUM({$cost}) as cost", $bindings)
            ->groupBy('owner_user_id');

        if ($period === 'month') {
            $logs->where('created_at', '>=', now()->startOfMonth());
        } elseif ($period === 'last_month') {
            $logs->where('created_at', '>=', now()->subMonthNoOverflow()->startOfMonth())
                ->where('created_at', '<', now()->startOfMonth());
        }

        return $logs;
    }

    /**
     * List the devices registered by the subscription's user (for the devices modal).
     */
    public function devices(Subscription $subscription)
    {
        $devices = UserExtensionDevice::where('user_id', $subscription->user_id)
            ->orderBy('is_active', 'desc')
            ->orderBy('last_seen_at', 'desc')
            ->get();

        return response()->json([
            'devices' => $devices->map(fn($d) => [
                'id' => $d->id,
                'device_name' => $d->device_name ?: 'Unknown Device',
                'is_active' => $d->is_active,
                'registered_at' => $d->created_at->format('M d, Y h:i A'),
                'last_seen_at' => $d->last_seen_at ? $d->last_seen_at->format('M d, Y h:i A') : 'Never',
            ]),
        ]);
    }

    /**
     * Remove a registered device so the user can register a new one.
     */
    public function destroyDevice(UserExtensionDevice $device)
    {
        $device->delete();

        return redirect()->back()->with('success', 'Device removed successfully. The user can now register a new device.');
    }

    /**
     * Store a newly created subscription.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'package_id' => 'required|exists:packages,id',
            'payment_method_id' => 'nullable|exists:payment_methods,id',
            'amount_paid' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'status' => 'required|in:active,expired,cancelled',
            'is_trial' => 'boolean',
            'is_giveaway' => 'boolean',
            'auto_renew' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $validated['is_trial'] = $request->boolean('is_trial');
        $validated['is_giveaway'] = $request->boolean('is_giveaway');
        $validated['auto_renew'] = $request->boolean('auto_renew');

        // If creating an active subscription, expire all other active/pending ones
        if ($validated['status'] === 'active') {
            $this->expireOtherSubscriptions($validated['user_id']);
        }

        $subscription = Subscription::create($validated);

        // If payment was made, create payment record
        if (!empty($validated['amount_paid']) && $validated['amount_paid'] > 0 && !empty($validated['payment_method_id'])) {
            Payment::create([
                'subscription_id' => $subscription->id,
                'user_id' => $validated['user_id'],
                'payment_method_id' => $validated['payment_method_id'],
                'amount' => $validated['amount_paid'],
                'currency' => 'PKR',
                'status' => 'completed',
                'paid_at' => now(),
            ]);
        }

        return redirect()->route('admin.subscriptions.index')->with('success', 'Subscription created successfully.');
    }

    /**
     * Get subscription data for editing.
     */
    public function edit(Subscription $subscription)
    {
        $subscription->load(['user', 'package', 'paymentMethod', 'payments.paymentMethod']);
        return response()->json($subscription);
    }

    /**
     * Update the specified subscription.
     */
    public function update(Request $request, Subscription $subscription)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'package_id' => 'required|exists:packages,id',
            'payment_method_id' => 'nullable|exists:payment_methods,id',
            'amount_paid' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'status' => 'required|in:active,expired,cancelled',
            'is_trial' => 'boolean',
            'is_giveaway' => 'boolean',
            'auto_renew' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $validated['is_trial'] = $request->boolean('is_trial');
        $validated['is_giveaway'] = $request->boolean('is_giveaway');
        $validated['auto_renew'] = $request->boolean('auto_renew');

        // If updating to active, expire all other active/pending subscriptions for this user
        if ($validated['status'] === 'active' && $subscription->status !== 'active') {
            $this->expireOtherSubscriptions($validated['user_id'], $subscription->id);
        }

        $subscription->update($validated);

        return redirect()->route('admin.subscriptions.index')->with('success', 'Subscription updated successfully.');
    }

    /**
     * Remove the specified subscription.
     */
    public function destroy(Subscription $subscription)
    {
        $subscription->payments()->delete();
        $subscription->delete();

        return redirect()->route('admin.subscriptions.index')->with('success', 'Subscription deleted successfully.');
    }

    /**
     * Toggle subscription status.
     */
    public function toggleStatus(Subscription $subscription)
    {

        $newStatus = $subscription->status === 'active' ? 'cancelled' : 'active';

        $updateData = ['status' => $newStatus];

        // Renewal continuity: if the user already has a still-valid ACTIVE subscription to this
        // same package (they paid ahead of their renewal, instead of cancelling first), the new
        // period should pick up exactly where the old one ends — not from today, which would
        // either cut their remaining paid days short or double-count them.
        $renewingFrom = null;
        if ($newStatus === 'active') {
            $renewingFrom = Subscription::where('user_id', $subscription->user_id)
                ->where('id', '!=', $subscription->id)
                ->where('package_id', $subscription->package_id)
                ->where('status', 'active')
                ->whereNotNull('end_date')
                ->where('end_date', '>', now())
                ->orderByDesc('end_date')
                ->first();
        }

        // Jab subscription active ho to baaki active/pending expire karo
        if ($newStatus === 'active') {
            $this->expireOtherSubscriptions($subscription->user_id, $subscription->id);
        }

        // Jab subscription active ho to end_date auto set karo package ke billing_type ke hisab se
        if ($newStatus === 'active') {
            $package = $subscription->package;
            $startDate = $renewingFrom ? $renewingFrom->end_date : ($subscription->start_date ?? now());

            if ($package) {
                switch ($package->billing_type) {
                    case 'monthly':
                        $updateData['end_date'] = Carbon::parse($startDate)->addMonth();
                        break;
                    case 'yearly':
                        $updateData['end_date'] = Carbon::parse($startDate)->addYear();
                        break;
                    case 'lifetime':
                        $updateData['end_date'] = null; // Lifetime has no end
                        break;
                    default:
                        // For other billing types, add 30 days by default
                        $updateData['end_date'] = Carbon::parse($startDate)->addDays(30);
                }
            }

            // Set start_date to today if not set — or, for a renewal, to the moment the
            // still-active subscription it's continuing from actually ends.
            if ($renewingFrom || !$subscription->start_date) {
                $updateData['start_date'] = $startDate;
            }

            // Get pending payments before updating
            $pendingPayments = $subscription->payments()->where('status', 'pending')->get();

            // Pending payments ko completed karo + affiliate commission trigger karo
            foreach ($pendingPayments as $pendingPayment) {
                $pendingPayment->update(['status' => 'completed', 'paid_at' => now()]);
                AffiliateService::processConversion($pendingPayment);
            }

            // Send invoice email for each approved payment
            if ($pendingPayments->count() > 0) {
                try {
                    $user = $subscription->user;
                    $package = $subscription->package;

                    foreach ($pendingPayments as $payment) {
                        $paymentMethod = $payment->paymentMethod;

                        $invoiceData = [
                            'invoice_number' => 'INV-' . $subscription->id . '-' . time(),
                            'payment_date' => now()->format('F d, Y'),
                            'amount' => number_format($payment->amount, 2),
                            'payment_method' => $paymentMethod ? $paymentMethod->name : 'Manual Payment',
                            'plan_name' => $package->name,
                            'billing_period' => ucfirst($package->billing_type ?? 'one-time'),
                            'next_billing_date' => $updateData['end_date'] ? \Carbon\Carbon::parse($updateData['end_date'])->format('F d, Y') : 'Lifetime',
                        ];

                        $result = \App\Services\EmailService::sendSubscriptionInvoice($user, $invoiceData);
                        if ($result['success']) {
                            \Log::info('Invoice email sent successfully for subscription ' . $subscription->id);
                        } else {
                            \Log::error('Invoice email failed: ' . $result['message']);
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Invoice email failed for subscription ' . $subscription->id . ': ' . $e->getMessage());
                }
            }

            // Send subscription start email
            try {
                $user = $subscription->user;
                $package = $subscription->package;

                // Get package features
                $features = $package->features;
                $dailyLeadsLimit = 'Unlimited';
                $exportsLimit    = 'Unlimited';
                $devicesLimit    = '1';

                foreach ($features as $feature) {
                    if ($feature->feature_key === 'daily_leads_limit') {
                        $dailyLeadsLimit = ($feature->is_unlimited || $feature->feature_value === 'unlimited') ? 'Unlimited' : $feature->feature_value . '/day';
                    }
                    if ($feature->feature_key === 'export_leads') {
                        $exportsLimit = ($feature->is_unlimited || $feature->feature_value === 'unlimited') ? 'Unlimited' : $feature->feature_value;
                    }
                    if ($feature->feature_key === 'max_devices') {
                        $devicesLimit = $feature->feature_value;
                    }
                }

                $subscriptionData = [
                    'plan_name'       => $package->name,
                    'start_date'      => $subscription->start_date ? $subscription->start_date->format('F d, Y') : now()->format('F d, Y'),
                    'renewal_date'    => $updateData['end_date'] ? \Carbon\Carbon::parse($updateData['end_date'])->format('F d, Y') : 'Lifetime',
                    'searches_limit'  => $dailyLeadsLimit,
                    'exports_limit'   => $exportsLimit,
                    'saved_lists'     => $devicesLimit . ' Device(s)',
                ];

                $result = \App\Services\EmailService::sendSubscriptionStart($user, $subscriptionData);
                if ($result['success']) {
                    \Log::info('Subscription start email sent successfully for subscription ' . $subscription->id);
                } else {
                    \Log::error('Subscription start email failed: ' . $result['message']);
                }
            } catch (\Exception $e) {
                \Log::error('Subscription start email failed for subscription ' . $subscription->id . ': ' . $e->getMessage());
            }
        }

        $subscription->update($updateData);

        return response()->json([
            'success' => true,
            'status' => $subscription->status,
            'end_date' => $subscription->end_date ? $subscription->end_date->format('M d, Y') : 'Lifetime',
            'message' => 'Subscription status updated successfully.'
        ]);
    }

    /**
     * Expire all active/pending subscriptions for a user except the given one.
     */
    private function expireOtherSubscriptions(int $userId, int $exceptId = 0): void
    {
        Subscription::where('user_id', $userId)
            ->whereIn('status', ['active', 'pending'])
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId))
            ->update(['status' => 'expired']);
    }

    /**
     * Add payment to subscription.
     */
    public function addPayment(Request $request, Subscription $subscription)
    {
        $validated = $request->validate([
            'payment_method_id' => 'required|exists:payment_methods,id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_id' => 'nullable|string|max:100',
            'status' => 'required|in:pending,completed,failed,refunded',
            'notes' => 'nullable|string',
        ]);

        $validated['subscription_id'] = $subscription->id;
        $validated['user_id'] = $subscription->user_id;
        $validated['currency'] = 'PKR';

        if ($validated['status'] === 'completed') {
            $validated['paid_at'] = now();
        }

        Payment::create($validated);

        return redirect()->route('admin.subscriptions.index')->with('success', 'Payment added successfully.');
    }


    /**
     * Custom features for this subscription's user: change any package feature for this one
     * user (another value, unlimited, or locked with a message). Saved per user, so it also
     * applies after a renewal; team members of a company follow the company owner's settings.
     */
    public function features(Subscription $subscription)
    {
        $subscription->load(['user', 'package.features']);
        $installed = FeatureOverrides::installed();
        $overrides = $installed && $subscription->user_id
            ? UserFeatureOverride::where('user_id', $subscription->user_id)->get()->keyBy('feature_key')
            : collect();

        return view('admin.subscriptions.features', [
            'subscription' => $subscription,
            'addonRows' => \App\Support\AddonCatalog::enabled()
                ? \App\Models\SubscriptionAddon::where('subscription_id', $subscription->id)->with('payment:id,status', 'grantedBy:id,name')->latest('id')->get()
                : collect(),
            'rows' => $this->featureRows($subscription, $overrides),
            'installed' => $installed,
        ]);
    }

    /** Give add-on units to this subscription by hand (active at once; no payment needed). */
    public function grantAddon(Request $request, Subscription $subscription)
    {
        abort_unless(\App\Support\AddonCatalog::enabled() && $subscription->user_id, 404);

        $data = $request->validate([
            'addon_key' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\AddonCatalog::all()))],
            'quantity' => ['required', 'integer', 'min:1', 'max:' . \App\Support\AddonCatalog::MAX_QUANTITY],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        \App\Models\SubscriptionAddon::createRow([
            'subscription_id' => $subscription->id,
            'user_id' => $subscription->user_id,
            'addon_key' => $data['addon_key'],
            'quantity' => (int) $data['quantity'],
            'amount' => (float) ($data['amount'] ?? 0),
            'status' => 'active',
            'with_plan' => false,
            'granted_by' => $request->user()->id,
            'activated_at' => now(),
        ]);
        \App\Support\AddonCatalog::flush();

        return redirect()->route('admin.subscriptions.features', $subscription)
            ->with('success', \App\Support\AddonCatalog::name($data['addon_key']) . ' x' . $data['quantity'] . ' added and active now.');
    }

    /** Switch off one add-on purchase of this subscription (its payment is not changed). */
    public function cancelAddon(Subscription $subscription, int $addon)
    {
        $row = \App\Models\SubscriptionAddon::where('subscription_id', $subscription->id)->findOrFail($addon);
        $row->update(['status' => 'cancelled']);
        \App\Support\AddonCatalog::flush();

        return redirect()->route('admin.subscriptions.features', $subscription)
            ->with('success', $row->name . ' removed from this subscription.');
    }

    public function updateFeatures(Request $request, Subscription $subscription)
    {
        abort_unless(FeatureOverrides::installed(), 409, 'Run the database migrations first.');
        abort_unless($subscription->user_id, 404);

        $request->validate([
            'features' => 'nullable|array',
            'features.*.mode' => 'required|in:package,custom,locked',
            'features.*.value' => 'nullable|string|max:255',
            'features.*.lock_message' => 'nullable|string|max:255',
        ]);

        $subscription->load('package.features');
        $allowed = array_keys($this->featureRows($subscription, UserFeatureOverride::where('user_id', $subscription->user_id)->get()->keyBy('feature_key')));
        $saved = 0;

        DB::transaction(function () use ($request, $subscription, $allowed, &$saved) {
            UserFeatureOverride::where('user_id', $subscription->user_id)->delete();

            foreach ((array) $request->input('features', []) as $key => $f) {
                if (!in_array((string) $key, $allowed, true) || ($f['mode'] ?? 'package') === 'package') {
                    continue;
                }
                $locked = $f['mode'] === 'locked';
                $unlimited = !$locked && !empty($f['is_unlimited']);

                UserFeatureOverride::create([
                    'user_id' => $subscription->user_id,
                    'feature_key' => (string) $key,
                    'feature_value' => $locked || $unlimited ? null : (trim((string) ($f['value'] ?? '')) ?: '0'),
                    'is_unlimited' => $unlimited,
                    'is_locked' => $locked,
                    'lock_message' => $locked ? (trim((string) ($f['lock_message'] ?? '')) ?: null) : null,
                ]);
                $saved++;
            }
        });
        app(FeatureOverrides::class)->forget((int) $subscription->user_id);

        return redirect()->route('admin.subscriptions.features', $subscription)
            ->with('success', $saved ? "Saved {$saved} custom feature" . ($saved === 1 ? '' : 's') . ' for this user.' : 'This user now uses the package features only.');
    }

    /**
     * Every feature an admin can customise: the catalog plus any other key the package (or an
     * existing override) uses.
     *
     * @return array<string, array{name: string, desc: string, type: string, group: string, package: ?object, override: ?object}>
     */
    private function featureRows(Subscription $subscription, $overrides): array
    {
        $packageRows = $subscription->package ? $subscription->package->features->keyBy('feature_key') : collect();
        $rows = [];

        foreach (PlanFeatureCatalog::FEATURES as $key => [$name, $desc, $type, , $group]) {
            $rows[$key] = ['name' => $name, 'desc' => $desc, 'type' => $type, 'group' => PlanFeatureCatalog::GROUPS[$group] ?? 'Other',
                'package' => $packageRows->get($key), 'override' => $overrides->get($key)];
        }
        foreach (array_unique(array_merge($packageRows->keys()->all(), $overrides->keys()->all())) as $key) {
            if (!isset($rows[$key]) && preg_match('/^[a-z0-9_]{1,100}$/', (string) $key)) {
                $rows[$key] = ['name' => ucwords(str_replace('_', ' ', $key)), 'desc' => '', 'type' => 'text', 'group' => 'Other package features',
                    'package' => $packageRows->get($key), 'override' => $overrides->get($key)];
            }
        }

        return $rows;
    }
}
