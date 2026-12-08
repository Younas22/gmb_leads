@extends('layouts.admin')

@section('title', 'Subscriptions Management')

@section('content')
<main class="p-4 lg:p-8">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Subscriptions Management</h1>
            <p class="text-sm text-gray-500 mt-1">Manage user subscriptions and payments</p>
        </div>
        <div class="mt-4 sm:mt-0 flex flex-wrap gap-2">
            <button onclick="openCreateModal()" class="inline-flex items-center px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors">
                <i class="fas fa-plus mr-2"></i>
                Add Subscription
            </button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 mb-6">
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Total</p>
                    <p class="text-2xl font-bold text-gray-800">{{ $stats['total'] }}</p>
                </div>
                <div class="bg-blue-100 rounded-lg p-3">
                    <i class="fas fa-credit-card text-blue-600"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Active</p>
                    <p class="text-2xl font-bold text-green-600">{{ $stats['active'] }}</p>
                </div>
                <div class="bg-green-100 rounded-lg p-3">
                    <i class="fas fa-check-circle text-green-600"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Expired</p>
                    <p class="text-2xl font-bold text-yellow-600">{{ $stats['expired'] }}</p>
                </div>
                <div class="bg-yellow-100 rounded-lg p-3">
                    <i class="fas fa-clock text-yellow-600"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Cancelled</p>
                    <p class="text-2xl font-bold text-red-600">{{ $stats['cancelled'] }}</p>
                </div>
                <div class="bg-red-100 rounded-lg p-3">
                    <i class="fas fa-times-circle text-red-600"></i>
                </div>
            </div>
        </div>
        <!-- Pending Card -->
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Pending</p>
                    <p class="text-2xl font-bold text-blue-600">{{ $stats['pending'] }}</p>
                </div>
                <div class="bg-blue-100 rounded-lg p-3">
                    <i class="fas fa-hourglass-half text-blue-600"></i>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-gray-600">Revenue</p>
                    <p class="text-2xl font-bold text-primary-600">{{ $currencySymbol }} {{ number_format($stats['total_revenue'] ?? 0, 0) }}</p>
                </div>
                <div class="bg-primary-100 rounded-lg p-3">
                    <i class="fas fa-rupee-sign text-primary-600"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-6">
        <form method="GET" action="{{ route('admin.subscriptions.index') }}" class="flex flex-wrap gap-4 items-end">
            <div class="w-56">
                <label class="block text-sm font-medium text-gray-700 mb-1">Package</label>
                <select name="package_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <option value="">All Packages</option>
                    @foreach($allPackages as $package)
                    <option value="{{ $package->id }}" {{ (string) request('package_id') === (string) $package->id ? 'selected' : '' }}>{{ $package->name }} ({{ ucfirst($package->billing_type) }})</option>
                    @endforeach
                </select>
            </div>
            <div class="w-44">
                <label class="block text-sm font-medium text-gray-700 mb-1">Giveaway</label>
                <select name="giveaway" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <option value="">All Users</option>
                    <option value="yes" {{ request('giveaway') === 'yes' ? 'selected' : '' }}>🎁 Giveaway only</option>
                    <option value="no" {{ request('giveaway') === 'no' ? 'selected' : '' }}>Not giveaway</option>
                </select>
            </div>
            <div class="w-48">
                <label class="block text-sm font-medium text-gray-700 mb-1">Month</label>
                <input type="month" name="month" value="{{ request('month') }}"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>
            @if($aiInstalled)
            <div class="w-40">
                <label class="block text-sm font-medium text-gray-700 mb-1">AI usage period</label>
                <select name="ai_period" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    <option value="month" @selected($aiPeriod === 'month')>This month</option>
                    <option value="last_month" @selected($aiPeriod === 'last_month')>Last month</option>
                    <option value="all" @selected($aiPeriod === 'all')>All time</option>
                </select>
            </div>
            <div class="w-36">
                <label class="block text-sm font-medium text-gray-700 mb-1">AI requests ≥</label>
                <input type="number" name="ai_requests_min" min="0" step="1" value="{{ request('ai_requests_min') }}" placeholder="e.g. 10"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div class="w-36">
                <label class="block text-sm font-medium text-gray-700 mb-1">AI cost ≥ ($)</label>
                <input type="number" name="ai_cost_min" min="0" step="0.01" value="{{ request('ai_cost_min') }}" placeholder="e.g. 1.00"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
            </div>
            @endif
            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors">
                    <i class="fas fa-search mr-2"></i>Filter
                </button>
                <a href="{{ route('admin.subscriptions.index') }}" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
    <div class="mb-6 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg flex items-center">
        <i class="fas fa-check-circle mr-2"></i>
        {{ session('success') }}
    </div>
    @endif

    @if(session('error'))
    <div class="mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg flex items-center">
        <i class="fas fa-exclamation-circle mr-2"></i>
        {{ session('error') }}
    </div>
    @endif

    <!-- Subscriptions Table -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Package</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Duration</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Devices</th>
                        @if($aiInstalled)
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider" title="AI requests and estimated cost of this account ({{ ['month' => 'this month', 'last_month' => 'last month', 'all' => 'all time'][$aiPeriod] }})">AI usage</th>
                        @endif
                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($subscriptions as $subscription)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                @php
                                    $subAvatar = ($subscription->user && $subscription->user->avatar)
                                        ? (str_starts_with($subscription->user->avatar, 'http') ? $subscription->user->avatar : asset('public/' . $subscription->user->avatar))
                                        : asset('public/assets/avatar/placeholder.jpg');
                                @endphp
                                <img src="{{ $subAvatar }}" alt="User" class="w-10 h-10 rounded-full object-cover">
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-gray-900">
                                        {{ $subscription->user ? ($subscription->user->first_name ? $subscription->user->first_name . ' ' . $subscription->user->last_name : $subscription->user->name) : 'Deleted User' }}
                                    </div>
                                    <div class="text-sm text-gray-500">{{ $subscription->user->email ?? 'N/A' }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-8 w-8 bg-orange-100 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-box text-orange-600 text-sm"></i>
                                </div>
                                <div class="ml-3">
                                    <div class="text-sm font-medium text-gray-900">{{ $subscription->package->name ?? 'Deleted Package' }} ({{ $subscription->package->billing_type }})</div>
                                    <div class="text-xs text-gray-500">{{ $subscription->package ? $subscription->package->currency . ' ' . number_format($subscription->package->price, 2) : 'N/A' }}</div>
                                    @if(\App\Support\AddonCatalog::enabled())
                                        @php $subAddons = \App\Support\AddonCatalog::quantities($subscription); @endphp
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach($subAddons as $saKey => $saQty)
                                                @if($saQty['active'])
                                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-green-100 text-green-700">+ {{ \App\Support\AddonCatalog::name($saKey) }}{{ $saQty['active'] > 1 ? ' ×' . $saQty['active'] : '' }}</span>
                                                @endif
                                                @if($saQty['pending'])
                                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-yellow-100 text-yellow-700">+ {{ \App\Support\AddonCatalog::name($saKey) }}{{ $saQty['pending'] > 1 ? ' ×' . $saQty['pending'] : '' }} (pending)</span>
                                                @endif
                                            @endforeach
                                            @if($subscription->user_id)
                                                <a href="{{ route('admin.subscriptions.features', $subscription) }}#addons" class="px-1.5 py-0.5 rounded text-[10px] font-semibold border border-dashed border-gray-300 text-gray-500 hover:text-orange-600 hover:border-orange-300" title="Manage add-ons">{{ $subAddons ? 'Manage' : '+ Add-on' }}</a>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($subscription->paymentMethod)
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-8 w-8 bg-green-100 rounded-lg flex items-center justify-center">
                                    <i class="fas {{ $subscription->paymentMethod->icon ?? 'fa-money-bill' }} text-green-600 text-sm"></i>
                                </div>
                                <div class="ml-3">
                                    <div class="text-sm font-medium text-gray-900">{{ $subscription->paymentMethod->name }}</div>
                                    @if($subscription->amount_paid)
                                    <div class="text-xs text-green-600">{{ $currencySymbol }} {{ number_format($subscription->amount_paid, 0) }}</div>
                                    @endif
                                </div>
                            </div>
                            @php $screenshotPayment = $subscription->payments->where('screenshot', '!=', null)->first(); @endphp
                            @if($screenshotPayment)
                            <a href="{{ route('admin.payments.screenshot', $screenshotPayment) }}" target="_blank" rel="noopener" class="mt-1.5 text-xs text-blue-600 hover:underline flex items-center">
                                <i class="fas fa-image mr-1"></i> View Screenshot
                            </a>
                            @endif
                            @else
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-8 w-8 bg-gray-100 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-question text-gray-400 text-sm"></i>
                                </div>
                                <div class="ml-3">
                                    <div class="text-sm text-gray-500">
                                        @if($subscription->is_trial)
                                            <span class="text-blue-600">Trial</span>
                                        @else
                                            No payment
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900">{{ $subscription->start_date ? $subscription->start_date->format('M d, Y') : 'N/A' }}</div>
                            <div class="text-xs text-gray-500">
                                @if($subscription->end_date)
                                    to {{ $subscription->end_date->format('M d, Y') }}
                                @else
                                    <span class="text-green-600">Lifetime</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <button onclick="toggleStatus({{ $subscription->id }})" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium cursor-pointer transition-colors
                                {{ $subscription->status === 'active' ? 'bg-green-100 text-green-800 hover:bg-green-200' : '' }}
                                {{ $subscription->status === 'expired' ? 'bg-yellow-100 text-yellow-800 hover:bg-yellow-200' : '' }}
                                {{ $subscription->status === 'cancelled' ? 'bg-red-100 text-red-800 hover:bg-red-200' : '' }}
                                {{ $subscription->status === 'pending' ? 'bg-blue-100 text-blue-800 hover:bg-blue-200' : '' }}"
                                id="status-badge-{{ $subscription->id }}">
                                <span class="w-2 h-2 rounded-full mr-1.5
                                    {{ $subscription->status === 'active' ? 'bg-green-400' : '' }}
                                    {{ $subscription->status === 'expired' ? 'bg-yellow-400' : '' }}
                                    {{ $subscription->status === 'cancelled' ? 'bg-red-400' : '' }}
                                    {{ $subscription->status === 'pending' ? 'bg-blue-400' : '' }}"
                                    id="status-dot-{{ $subscription->id }}"></span>
                                <span id="status-text-{{ $subscription->id }}">{{ ucfirst($subscription->status) }}</span>
                            </button>
                            @if($subscription->auto_renew)
                                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                    <i class="fas fa-sync-alt mr-1 text-xs"></i>Auto
                                </span>
                            @endif
                            @if($subscription->is_giveaway)
                                <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs font-bold bg-amber-100 text-amber-800">🎁 Giveaway</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-center">
                            @php
                                $devUsed = $deviceCounts[$subscription->user_id] ?? 0;
                                $devFeature = $subscription->package ? $subscription->package->features->firstWhere('feature_key', 'max_devices') : null;
                                $devLimit = $devFeature ? (($devFeature->is_unlimited || $devFeature->feature_value === 'unlimited') ? '∞' : $devFeature->feature_value) : '—';
                            @endphp
                            <button onclick="openDevicesModal({{ $subscription->id }}, @js($subscription->user ? ($subscription->user->first_name ? $subscription->user->first_name . ' ' . $subscription->user->last_name : $subscription->user->name) : 'Deleted User'))"
                                class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-blue-50 text-blue-700 hover:bg-blue-100 transition-colors">
                                <i class="fas fa-laptop mr-1.5"></i>{{ $devUsed }} / {{ $devLimit }}
                            </button>
                        </td>
                        @if($aiInstalled)
                        <td class="px-6 py-4 whitespace-nowrap text-right" data-testid="ai-usage">
                            @if((int) $subscription->ai_requests > 0)
                                <div class="text-sm font-semibold text-gray-900">${{ number_format((float) $subscription->ai_cost, 2) }}</div>
                                <div class="text-xs text-gray-500">{{ number_format((int) $subscription->ai_requests) }} {{ (int) $subscription->ai_requests === 1 ? 'request' : 'requests' }}</div>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        @endif
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            @if($subscription->is_giveaway)
                                <button onclick="openViewModal({{ $subscription->id }}, 'giveaway')" class="text-amber-500 hover:text-amber-700 mr-3" title="Giveaway congratulations">
                                    <i class="fas fa-gift"></i>
                                </button>
                            @endif
                            <button onclick="openViewModal({{ $subscription->id }})" class="text-blue-600 hover:text-blue-900 mr-3" title="View">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button onclick="openEditModal({{ $subscription->id }})" class="text-primary-600 hover:text-primary-900 mr-3" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            @php $customFeatures = $customFeatureCounts[$subscription->user_id] ?? 0; @endphp
                            <a href="{{ route('admin.subscriptions.features', $subscription) }}" class="relative inline-block {{ $customFeatures ? 'text-orange-600 hover:text-orange-800' : 'text-gray-500 hover:text-gray-800' }} mr-3" title="Custom features for this user{{ $customFeatures ? ' (' . $customFeatures . ' set)' : '' }}" aria-label="Custom features for this user">
                                <i class="fas fa-sliders"></i>
                                @if($customFeatures)<span class="absolute -top-2 -right-2 min-w-[1rem] h-4 px-1 rounded-full bg-orange-500 text-white text-[10px] leading-4 text-center">{{ $customFeatures }}</span>@endif
                            </a>
                            <button onclick="confirmDelete({{ $subscription->id }}, @js($subscription->user ? $subscription->user->name : 'Unknown'))" class="text-red-600 hover:text-red-900" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ $aiInstalled ? 8 : 7 }}" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center">
                                <div class="bg-gray-100 rounded-full p-4 mb-4">
                                    <i class="fas fa-credit-card text-gray-400 text-3xl"></i>
                                </div>
                                @if(request()->hasAny(['package_id', 'month']))
                                    <p class="text-gray-500 mb-2">No subscriptions match your filters</p>
                                    <a href="{{ route('admin.subscriptions.index') }}" class="text-primary-600 hover:text-primary-700 font-medium">
                                        Clear filters
                                    </a>
                                @else
                                    <p class="text-gray-500 mb-2">No subscriptions found</p>
                                    <button onclick="openCreateModal()" class="text-primary-600 hover:text-primary-700 font-medium">
                                        Create your first subscription
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="px-6 py-4 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="text-sm text-gray-600">
                    Showing <span class="font-medium">{{ $subscriptions->firstItem() ?? 0 }}</span> to
                    <span class="font-medium">{{ $subscriptions->lastItem() ?? 0 }}</span> of
                    <span class="font-medium">{{ $subscriptions->total() }}</span> subscriptions
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="text-xs text-gray-500">Per page:</span>
                    <select onchange="changePerPage(this.value)" class="text-xs border border-gray-300 rounded px-2 py-1 cursor-pointer focus:outline-none focus:border-primary-400">
                        <option value="10"  {{ request('per_page', 10) == 10  ? 'selected' : '' }}>10</option>
                        <option value="20"  {{ request('per_page', 10) == 20  ? 'selected' : '' }}>20</option>
                        <option value="30"  {{ request('per_page', 10) == 30  ? 'selected' : '' }}>30</option>
                        <option value="50"  {{ request('per_page', 10) == 50  ? 'selected' : '' }}>50</option>
                        <option value="100" {{ request('per_page', 10) == 100 ? 'selected' : '' }}>100</option>
                        <option value="all" {{ request('per_page') == 'all'   ? 'selected' : '' }}>All</option>
                    </select>
                </div>
            </div>
            @if($subscriptions->hasPages())
                {{ $subscriptions->links() }}
            @endif
        </div>
    </div>
</main>

<!-- Create/Edit Subscription Modal -->
<div id="subscriptionModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <!-- Modal Header -->
            <div class="flex items-center justify-between p-6 border-b border-gray-200 sticky top-0 bg-white">
                <h3 class="text-lg font-semibold text-gray-800" id="modalTitle">Add New Subscription</h3>
                <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <!-- Modal Body -->
            <form id="subscriptionForm" method="POST" action="{{ route('admin.subscriptions.store') }}">
                @csrf
                <input type="hidden" name="_method" id="formMethod" value="POST">

                <div class="p-6 space-y-4">
                    <!-- User & Package Selection -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">User *</label>
                            <select name="user_id" id="userId" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                <option value="">Select User</option>
                                @foreach($users as $user)
                                <option value="{{ $user->id }}">{{ $user->first_name ? $user->first_name . ' ' . $user->last_name : $user->name }} ({{ $user->email }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Package *</label>
                            <select name="package_id" id="packageId" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                <option value="">Select Package</option>
                                @foreach($packages as $package)
                                <option value="{{ $package->id }}" data-price="{{ $package->price }}" data-slug="{{ $package->slug }}" data-name="{{ $package->name }}">{{ $package->name }} ({{ $package->currency }} {{ number_format($package->price, 2) }} / {{ $package->billing_type }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Payment Method & Amount -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                            <select name="payment_method_id" id="paymentMethodId" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                <option value="">No Payment</option>
                                @foreach($paymentMethods as $method)
                                <option value="{{ $method->id }}">
                                    {{ $method->name }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Amount Paid ({{ $currencyCode }} {{ $currencySymbol }})</label>
                            <input type="number" name="amount_paid" id="amountPaid" step="0.01" min="0" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500" placeholder="0.00">
                        </div>
                    </div>

                    <!-- Dates -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Start Date *</label>
                            <input type="date" name="start_date" id="startDate" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
                            <input type="date" name="end_date" id="endDate" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                            <p class="text-xs text-gray-500 mt-1">Leave empty for lifetime</p>
                        </div>
                    </div>

                    <!-- Status & Options -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Status *</label>
                            <select name="status" id="status" required class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                                <option value="active">Active</option>
                                <option value="expired">Expired</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div class="flex items-center pt-6">
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="is_trial" id="isTrial" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                <span class="ml-2 text-sm text-gray-700">Trial Period</span>
                            </label>
                        </div>

                        <div class="flex items-center pt-6">
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="auto_renew" id="autoRenew" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500">
                                <span class="ml-2 text-sm text-gray-700">Auto Renew</span>
                            </label>
                        </div>

                        <div class="flex items-center pt-6">
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="is_giveaway" id="isGiveaway" value="1" class="rounded border-gray-300 text-amber-500 focus:ring-amber-500">
                                <span class="ml-2 text-sm text-gray-700">🎁 Giveaway user</span>
                            </label>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
                        <textarea name="notes" id="notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500" placeholder="Optional notes about this subscription..."></textarea>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="flex items-center justify-end space-x-3 p-6 border-t border-gray-200 sticky bottom-0 bg-white">
                    <button type="button" onclick="closeModal()" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                        Cancel
                    </button>
                    <button type="submit" id="submitBtn" class="px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors">
                        <i class="fas fa-save mr-2"></i>
                        <span id="submitBtnText">Create Subscription</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-sm w-full">
            <div class="p-6">
                <div class="flex items-center mb-4">
                    <div class="bg-red-100 rounded-full p-3 mr-4">
                        <i class="fas fa-exclamation-triangle text-red-600 text-xl"></i>
                    </div>
                    <h3 class="text-lg font-semibold text-gray-800">Delete Subscription</h3>
                </div>
                <p class="text-gray-600 mb-2">Are you sure you want to delete subscription for:</p>
                <p class="text-sm font-medium text-gray-800 mb-4" id="deleteUserName"></p>
                <p class="text-sm text-red-600 mb-6">This action cannot be undone.</p>
                <div class="flex space-x-3">
                    <button onclick="closeDeleteModal()" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                        Cancel
                    </button>
                    <form id="deleteForm" method="POST" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                            Delete
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Devices Modal -->
<div id="devicesModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="flex items-center justify-between p-6 border-b border-gray-200 sticky top-0 bg-white">
                <div>
                    <h3 class="text-lg font-semibold text-gray-800">Registered Devices</h3>
                    <p class="text-sm text-gray-500 mt-0.5" id="devicesModalUserName"></p>
                </div>
                <button onclick="closeDevicesModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            <div class="p-6" id="devicesModalBody">
                <p class="text-center text-gray-400 py-6">Loading...</p>
            </div>
        </div>
    </div>
</div>

<!-- View Subscriber Modal -->
<div id="viewModal" class="fixed inset-0 bg-black bg-opacity-60 z-50 hidden overflow-y-auto">
    <div class="flex items-start sm:items-center justify-center min-h-screen p-2">
        <div id="screenshotWrap" class="max-w-5xl w-full">
            <!-- Controls (outside the card so they don't show in screenshots) -->
            <div class="flex flex-wrap justify-center gap-2 mb-2">
                <button type="button" onclick="toggleViewPrivacy()" id="privacyBtn" class="inline-flex items-center px-3 py-2 bg-white text-gray-800 rounded-lg shadow hover:bg-gray-100 transition-colors text-sm font-medium">
                    <i class="fas fa-eye-slash mr-2"></i><span>Hide Personal Details</span>
                </button>
                <button type="button" onclick="toggleViewEditor()" id="editorBtn" class="inline-flex items-center px-3 py-2 bg-white text-gray-800 rounded-lg shadow hover:bg-gray-100 transition-colors text-sm font-medium">
                    <i class="fas fa-pen mr-2"></i><span>Edit Price / Dates</span>
                </button>
                <button type="button" onclick="closeViewModal()" class="inline-flex items-center px-3 py-2 bg-white text-gray-800 rounded-lg shadow hover:bg-gray-100 transition-colors text-sm font-medium">
                    <i class="fas fa-times mr-2"></i>Close
                </button>
            </div>

            <!-- Display-only editor: changes are NOT saved to the database -->
            <div id="viewEditor" class="hidden bg-white rounded-xl shadow p-4 mb-3">
                <p class="text-xs text-gray-500 mb-3"><i class="fas fa-info-circle mr-1"></i>Only changes this preview for the screenshot. Nothing is saved.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">Price</label>
                        <input type="text" id="editPrice" oninput="applyViewEdits()" class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Joined Date</label>
                        <input type="date" id="editJoined" oninput="applyViewEdits()" class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Start Date</label>
                        <input type="date" id="editStart" oninput="applyViewEdits()" class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-medium text-gray-700 mb-1">End Date <span class="text-gray-400">(empty = Lifetime)</span></label>
                        <input type="date" id="editEnd" oninput="applyViewEdits()" class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    </div>
                </div>
                <button type="button" onclick="resetViewEdits()" class="mt-3 text-xs text-primary-600 hover:underline">
                    <i class="fas fa-undo mr-1"></i>Reset to original
                </button>
            </div>

            <!-- Screenshot card (social-post style, brand orange rgb(251,146,60)) -->
            <style>
                .sn-orange { background-color: rgb(251 146 60); }
                .sn-orange-text { color: rgb(251 146 60); }
                .sn-orange-border { border-color: rgb(251 146 60); }
                .sn-orange-soft { background-color: rgb(255 247 237); }
                .sn-grad { background: linear-gradient(135deg, rgb(251 146 60) 0%, rgb(249 115 22) 55%, rgb(234 88 12) 100%); }
            </style>
            <div id="screenshotCard" class="relative bg-white rounded-3xl shadow-2xl overflow-hidden ring-4 ring-orange-200/60">
                <!-- Hero band -->
                <div class="sn-grad relative px-6 pt-4 pb-6 text-center text-white overflow-hidden">
                    <div class="absolute -top-10 -right-10 w-40 h-40 rounded-full bg-white/10"></div>
                    <div class="absolute -bottom-12 -left-8 w-44 h-44 rounded-full bg-white/10"></div>
                    <div class="absolute top-4 left-6 text-3xl opacity-80 -rotate-12">✨</div>
                    <div class="absolute top-5 right-7 text-3xl opacity-80 rotate-12">🚀</div>

                    <span id="viewHeroBadge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white text-orange-600 text-[11px] font-extrabold uppercase tracking-widest shadow-md">
                        <i class="fas fa-bolt"></i> Just Joined
                    </span>
                    <h3 id="viewHeroTitle" class="mt-2 text-2xl sm:text-3xl font-black tracking-tight leading-tight drop-shadow-sm">🎉 New Subscriber<br>Joined!</h3>
                    <p id="viewHeroSub" class="mt-1.5 inline-block text-xs font-semibold bg-black/15 rounded-full px-3 py-1">Another business owner just started hunting clients with us</p>
                </div>

                <!-- Floating subscriber card overlapping the band -->
                <div class="relative -mt-4 mx-5 bg-white rounded-2xl shadow-lg border-2 sn-orange-border p-3 flex items-center gap-3">
                    <img id="viewAvatar" src="" alt="User" class="w-12 h-12 rounded-2xl object-cover border-4 border-orange-100 shadow bg-white flex-shrink-0">
                    <div class="min-w-0 flex-1">
                        <h4 id="viewName" class="text-lg font-extrabold text-gray-900 leading-tight truncate"></h4>
                        <span id="viewStatus" class="mt-1 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold"></span>
                    </div>
                    <div class="text-right flex-shrink-0">
                        <div id="viewPrice" class="text-xl font-black sn-orange-text leading-none"></div>
                        <div id="viewBilling" class="text-[11px] font-semibold text-gray-500 mt-1"></div>
                    </div>
                </div>

                <div class="px-5 pt-3 pb-4 grid grid-cols-1 md:grid-cols-5 gap-4">
                    <!-- Left: contact + package -->
                    <div class="space-y-3 md:col-span-3">
                        <div class="space-y-1.5">
                            <div class="flex items-center text-sm">
                                <span class="w-7 h-7 rounded-lg sn-orange-soft flex items-center justify-center mr-2 flex-shrink-0"><i class="fas fa-envelope text-orange-500 text-xs"></i></span>
                                <span id="viewEmail" class="text-gray-800 break-all font-medium"></span>
                            </div>
                            <div class="flex items-center text-sm">
                                <span class="w-7 h-7 rounded-lg sn-orange-soft flex items-center justify-center mr-2 flex-shrink-0"><i class="fab fa-whatsapp text-orange-500 text-xs"></i></span>
                                <span id="viewPhone" class="text-gray-800 font-medium"></span>
                            </div>
                            <div class="flex items-center text-sm">
                                <span class="w-7 h-7 rounded-lg sn-orange-soft flex items-center justify-center mr-2 flex-shrink-0"><i class="fas fa-calendar-alt text-orange-500 text-xs"></i></span>
                                <span id="viewJoined" class="text-gray-800 font-medium"></span>
                            </div>
                        </div>

                        <div class="rounded-2xl border-2 border-dashed sn-orange-border bg-orange-50 p-3.5">
                            <div class="flex items-center">
                                <div class="h-10 w-10 sn-orange rounded-xl flex items-center justify-center shadow">
                                    <i class="fas fa-box text-white"></i>
                                </div>
                                <div class="ml-3 min-w-0">
                                    <div id="viewPackage" class="text-sm font-extrabold text-gray-900 truncate"></div>
                                    <div class="text-[11px] font-semibold text-orange-700">Active package</div>
                                </div>
                            </div>
                            <div id="viewDuration" class="mt-2 text-sm font-medium text-gray-700"></div>
                            <div id="viewAddons" class="mt-2 flex flex-wrap gap-1.5"></div>
                            <ul id="viewFeatures" class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 text-[13px] leading-snug"></ul>
                        </div>
                    </div>

                    <!-- Right: pitch -->
                    <div class="rounded-2xl bg-gray-900 text-white p-4 relative overflow-hidden md:col-span-2">
                        <div class="absolute -top-6 -right-6 w-24 h-24 rounded-full sn-orange opacity-25"></div>
                        <h4 id="viewPitchTitle" class="text-lg font-black leading-tight relative">Still hunting clients manually? 😓</h4>
                        <p id="viewPitchText" class="text-xs text-gray-300 mt-1 relative">Stop wasting hours on Google Maps copy-paste. We find complete business details for you.</p>

                        <div class="mt-3 space-y-1.5 relative">
                            <div class="flex items-start text-sm font-bold">
                                <i class="fas fa-bullseye sn-orange-text mt-0.5 w-6"></i>
                                <span>Direct client hunting</span>
                            </div>
                            <div class="flex items-start text-sm font-bold">
                                <i class="fas fa-infinity sn-orange-text mt-0.5 w-6"></i>
                                <span>Unlimited leads</span>
                            </div>
                        </div>

                        <p class="mt-3 text-[10px] font-bold text-orange-300 uppercase tracking-widest relative">Every lead comes with</p>
                        <ul class="mt-1.5 grid grid-cols-2 gap-x-3 gap-y-1 text-xs text-gray-200 relative">
                            <li><i class="fas fa-store sn-orange-text w-5"></i>Business Name</li>
                            <li><i class="fas fa-envelope sn-orange-text w-5"></i>Email</li>
                            <li><i class="fas fa-phone sn-orange-text w-5"></i>Phone Number</li>
                            <li><i class="fas fa-share-alt sn-orange-text w-5"></i>Social Media</li>
                            <li><i class="fas fa-map-marker-alt sn-orange-text w-5"></i>Address</li>
                            <li><i class="fas fa-clock sn-orange-text w-5"></i>Office Timings</li>
                            <li><i class="fas fa-star text-yellow-300 w-5"></i>Rating</li>
                            <li><i class="fas fa-comments sn-orange-text w-5"></i>Total Reviews</li>
                            <li class="col-span-2"><i class="fas fa-comment-dots sn-orange-text w-5"></i>Latest Reviews</li>
                        </ul>
                    </div>
                </div>

                <!-- Footer CTA strip -->
                <div class="sn-grad text-white text-center text-sm font-extrabold py-2.5 tracking-wide">
                    <i class="fas fa-rocket mr-1"></i> Join now &amp; start closing clients today!
                </div>
            </div>
        </div>
    </div>
</div>


@endsection

@push('scripts')
@php
    $subscriptionDetails = $subscriptions->getCollection()->mapWithKeys(function ($s) {
        $u = $s->user;
        $p = $s->package;
        return [$s->id => [
            'name'     => $u ? ($u->first_name ? trim($u->first_name . ' ' . $u->last_name) : $u->name) : 'Deleted User',
            'email'    => $u->email ?? '',
            'phone'    => $u->whatsapp_number ?? '',
            'avatar'   => ($u && $u->avatar)
                ? (str_starts_with($u->avatar, 'http') ? $u->avatar : asset('public/' . $u->avatar))
                : asset('public/assets/avatar/placeholder.jpg'),
            'status'   => $s->status,
            'joined'   => $s->created_at ? $s->created_at->format('Y-m-d') : '',
            'start'    => $s->start_date ? $s->start_date->format('Y-m-d') : '',
            'end'      => $s->end_date ? $s->end_date->format('Y-m-d') : '',
            'is_trial' => (bool) $s->is_trial,
            'is_giveaway' => (bool) $s->is_giveaway,
            'package'  => $p->name ?? 'Deleted Package',
            'billing'  => $p ? ucfirst($p->billing_type) : '',
            'price'    => $p ? $p->currency . ' ' . number_format($p->price, 0) : '',
            // What the user really gets: package + active add-ons + own overrides; off = ✗
            'features' => $p ? \App\Support\PlanFeatureCatalog::effectiveList($s) : [],
            'addons'   => collect(\App\Support\AddonCatalog::quantities($s))->filter(fn ($q) => $q['active'] > 0)
                ->map(fn ($q, $k) => \App\Support\AddonCatalog::name($k) . ($q['active'] > 1 ? ' × ' . $q['active'] : ''))->values(),
        ]];
    });
@endphp
<script>
const subscriptionDetails = @json($subscriptionDetails);
let currentViewId = null;
let viewPrivacyOn = false;

function maskEmail(email) {
    if (!email) return 'N/A';
    const [local, domain] = email.split('@');
    if (!domain) return '***';
    return local.slice(0, 2) + '***@' + domain;
}

function maskPhone(phone) {
    if (!phone) return 'N/A';
    const clean = String(phone).trim();
    if (clean.length <= 5) return '***';
    return clean.slice(0, 3) + '*****' + clean.slice(-2);
}

// "2026-09-25" -> "Sep 25, 2026"
function formatViewDate(iso) {
    if (!iso) return '';
    const [y, m, d] = iso.split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
}

function renderViewContact() {
    const d = subscriptionDetails[currentViewId];
    if (!d) return;
    document.getElementById('viewEmail').textContent = viewPrivacyOn ? maskEmail(d.email) : (d.email || 'N/A');
    document.getElementById('viewPhone').textContent = viewPrivacyOn ? maskPhone(d.phone) : (d.phone || 'N/A');

    const btn = document.getElementById('privacyBtn');
    btn.querySelector('i').className = viewPrivacyOn ? 'fas fa-eye mr-2' : 'fas fa-eye-slash mr-2';
    btn.querySelector('span').textContent = viewPrivacyOn ? 'Show Personal Details' : 'Hide Personal Details';
}

function toggleViewPrivacy() {
    viewPrivacyOn = !viewPrivacyOn;
    renderViewContact();
}

// Preview-only edits: read the editor inputs and repaint the card. Nothing is sent to the server.
function applyViewEdits() {
    const joined = document.getElementById('editJoined').value;
    const start = document.getElementById('editStart').value;
    const end = document.getElementById('editEnd').value;

    document.getElementById('viewPrice').textContent = document.getElementById('editPrice').value;
    document.getElementById('viewJoined').textContent = 'Joined ' + formatViewDate(joined);
    document.getElementById('viewDuration').innerHTML =
        '<i class="fas fa-clock mr-1"></i>' + formatViewDate(start) + ' → ' +
        (end ? formatViewDate(end) : '<span class="text-green-600 font-medium">Lifetime</span>');
}

function resetViewEdits() {
    const d = subscriptionDetails[currentViewId];
    if (!d) return;
    document.getElementById('editPrice').value = d.price;
    document.getElementById('editJoined').value = d.joined;
    document.getElementById('editStart').value = d.start;
    document.getElementById('editEnd').value = d.end;
    applyViewEdits();
}

function toggleViewEditor() {
    const editor = document.getElementById('viewEditor');
    editor.classList.toggle('hidden');
    requestAnimationFrame(fitScreenshotCard);
    const open = !editor.classList.contains('hidden');
    document.getElementById('editorBtn').querySelector('span').textContent = open ? 'Close Editor' : 'Edit Price / Dates';
}

function openViewModal(subscriptionId, mode = 'new') {
    const d = subscriptionDetails[subscriptionId];
    if (!d) return;
    currentViewId = subscriptionId;
    viewPrivacyOn = false;

    applyCardMode(mode, d);

    document.getElementById('viewAvatar').src = d.avatar;
    document.getElementById('viewName').textContent = d.name;
    document.getElementById('viewPackage').textContent = d.package + (d.is_trial ? ' (Trial)' : '');
    document.getElementById('viewBilling').textContent = d.billing;

    const statusColors = {
        active: 'bg-green-100 text-green-800',
        pending: 'bg-blue-100 text-blue-800',
        expired: 'bg-yellow-100 text-yellow-800',
        cancelled: 'bg-red-100 text-red-800',
    };
    const status = document.getElementById('viewStatus');
    status.className = 'mt-1 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ' + (statusColors[d.status] || 'bg-gray-100 text-gray-800');
    status.textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);

    // Included features get a green check (with their limit), the rest a grey cross
    const features = document.getElementById('viewFeatures');
    features.innerHTML = '';
    d.features.forEach(f => {
        const li = document.createElement('li');
        li.className = 'flex items-start gap-1.5 ' + (f.on ? 'text-gray-900' : 'text-gray-400');
        li.innerHTML = f.on
            ? '<i class="fas fa-check-circle text-green-500 mt-0.5 flex-shrink-0"></i>'
            : '<i class="fas fa-times-circle text-gray-300 mt-0.5 flex-shrink-0"></i>';
        const text = document.createElement('span');
        text.textContent = f.label;
        if (f.on && f.value) {
            const v = document.createElement('strong');
            v.className = 'ml-1 text-orange-600';
            v.textContent = f.value;
            text.appendChild(v);
        }
        li.appendChild(text);
        features.appendChild(li);
    });

    const addons = document.getElementById('viewAddons');
    addons.innerHTML = '';
    (d.addons || []).forEach(name => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-green-100 text-green-700 text-xs font-bold';
        chip.textContent = '+ ' + name;
        addons.appendChild(chip);
    });

    document.getElementById('viewEditor').classList.add('hidden');
    document.getElementById('editorBtn').querySelector('span').textContent = 'Edit Price / Dates';
    resetViewEdits();
    renderViewContact();
    document.getElementById('viewModal').classList.remove('hidden');
    requestAnimationFrame(fitScreenshotCard);
    document.body.style.overflow = 'hidden';
}

/**
 * Scale the screenshot card down (only if needed) so the WHOLE card — header and footer —
 * fits the viewport in one view, ready for a clean screenshot.
 */
/** Switch the screenshot card between the normal "New Subscriber" text and the Giveaway congratulations. */
function applyCardMode(mode, d) {
    const first = (d.name || '').split(' ')[0] || d.name;
    const isGiveaway = mode === 'giveaway';
    document.getElementById('viewHeroTitle').innerHTML = isGiveaway
        ? '🏆 Congratulations<br>' + escapeHtmlText(first) + '!'
        : '🎉 New Subscriber<br>Joined!';
    document.getElementById('viewHeroSub').textContent = isGiveaway
        ? "You're this month's lucky Giveaway winner 🎁"
        : 'Another business owner just started hunting clients with us';
    document.getElementById('viewHeroBadge').innerHTML = isGiveaway
        ? '<i class="fas fa-gift"></i> Giveaway Winner'
        : '<i class="fas fa-bolt"></i> Just Joined';
    document.getElementById('viewPitchTitle').textContent = isGiveaway
        ? 'Enjoy your package on us! 🎉'
        : 'Still hunting clients manually? 😓';
    document.getElementById('viewPitchText').textContent = isGiveaway
        ? "Congratulations on winning this month's giveaway. Start hunting clients with your free package today."
        : 'Stop wasting hours on Google Maps copy-paste. We find complete business details for you.';
}

function escapeHtmlText(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function fitScreenshotCard() {
    const card = document.getElementById('screenshotCard');
    const wrap = document.getElementById('screenshotWrap');
    if (!card || !wrap || document.getElementById('viewModal').classList.contains('hidden')) return;
    card.style.zoom = '1';
    const cardH = card.getBoundingClientRect().height;
    const otherH = wrap.getBoundingClientRect().height - cardH; // controls + editor + spacing
    const avail = window.innerHeight - otherH - 24;
    card.style.zoom = Math.max(0.8, Math.min(1, avail / cardH)).toFixed(3);
}
window.addEventListener('resize', fitScreenshotCard);

function closeViewModal() {
    document.getElementById('viewModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}

document.getElementById('viewModal').addEventListener('click', function(e) {
    if (e.target === this || e.target === this.firstElementChild) closeViewModal();
});

// Change results per page
function changePerPage(value) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', value);
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

function openCreateModal() {
    document.getElementById('modalTitle').textContent = 'Add New Subscription';
    document.getElementById('submitBtnText').textContent = 'Create Subscription';
    document.getElementById('subscriptionForm').action = '{{ route("admin.subscriptions.store") }}';
    document.getElementById('formMethod').value = 'POST';
    document.getElementById('subscriptionForm').reset();
    document.getElementById('startDate').value = new Date().toISOString().split('T')[0];
    document.getElementById('subscriptionModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function openEditModal(subscriptionId) {
    fetch(`{{ url('admin/subscriptions') }}/${subscriptionId}/edit`)
        .then(response => response.json())
        .then(data => {
            document.getElementById('modalTitle').textContent = 'Edit Subscription';
            document.getElementById('submitBtnText').textContent = 'Update Subscription';
            document.getElementById('subscriptionForm').action = `{{ url('admin/subscriptions') }}/${subscriptionId}`;
            document.getElementById('formMethod').value = 'PUT';

            document.getElementById('userId').value = data.user_id;
            document.getElementById('packageId').value = data.package_id;
            document.getElementById('paymentMethodId').value = data.payment_method_id || '';
            document.getElementById('amountPaid').value = data.amount_paid || '';
            document.getElementById('startDate').value = data.start_date ? data.start_date.split('T')[0] : '';
            document.getElementById('endDate').value = data.end_date ? data.end_date.split('T')[0] : '';
            document.getElementById('status').value = data.status;
            document.getElementById('isTrial').checked = data.is_trial;
            document.getElementById('autoRenew').checked = data.auto_renew;
            document.getElementById('isGiveaway').checked = !!data.is_giveaway;
            document.getElementById('notes').value = data.notes || '';

            document.getElementById('subscriptionModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        });
}

function closeModal() {
    document.getElementById('subscriptionModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}

function confirmDelete(subscriptionId, userName) {
    document.getElementById('deleteUserName').textContent = userName;
    document.getElementById('deleteForm').action = `{{ url('admin/subscriptions') }}/${subscriptionId}`;
    document.getElementById('deleteModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}

function openDevicesModal(subscriptionId, userName) {
    document.getElementById('devicesModalUserName').textContent = userName;
    document.getElementById('devicesModalBody').innerHTML = '<p class="text-center text-gray-400 py-6">Loading...</p>';
    document.getElementById('devicesModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    fetch(`{{ url('admin/subscriptions') }}/${subscriptionId}/devices`)
        .then(response => response.json())
        .then(data => {
            const body = document.getElementById('devicesModalBody');

            if (!data.devices.length) {
                body.innerHTML = '<p class="text-center text-gray-400 py-6">No devices registered yet.</p>';
                return;
            }

            const csrf = document.querySelector('meta[name="csrf-token"]').content;

            body.innerHTML = data.devices.map(d => `
                <div class="flex items-center justify-between border border-gray-100 rounded-lg px-4 py-3 mb-2">
                    <div>
                        <div class="text-sm font-medium text-gray-800">
                            <i class="fas fa-laptop text-blue-400 mr-1.5"></i>${d.device_name}
                            ${d.is_active ? '' : '<span class="ml-2 text-xs text-gray-400">(removed)</span>'}
                        </div>
                        <div class="text-xs text-gray-500 mt-1">Registered: ${d.registered_at}</div>
                        <div class="text-xs text-gray-500">Last active: ${d.last_seen_at}</div>
                    </div>
                    ${d.is_active ? `
                    <form method="POST" action="{{ url('admin/devices') }}/${d.id}" onsubmit="return confirm('Remove this device? The user will be able to register a new one.');">
                        <input type="hidden" name="_token" value="${csrf}">
                        <input type="hidden" name="_method" value="DELETE">
                        <button type="submit" class="text-red-600 hover:text-red-800 text-sm px-2 py-1" title="Remove device">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>` : ''}
                </div>
            `).join('');
        })
        .catch(() => {
            document.getElementById('devicesModalBody').innerHTML = '<p class="text-center text-red-500 py-6">Failed to load devices.</p>';
        });
}

function closeDevicesModal() {
    document.getElementById('devicesModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}

function toggleStatus(subscriptionId) {
    fetch(`{{ url('admin/subscriptions') }}/${subscriptionId}/toggle-status`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const badge = document.getElementById(`status-badge-${subscriptionId}`);
            const dot = document.getElementById(`status-dot-${subscriptionId}`);
            const text = document.getElementById(`status-text-${subscriptionId}`);

            // Reset classes
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium cursor-pointer transition-colors';
            dot.className = 'w-2 h-2 rounded-full mr-1.5';

            if (data.status === 'active') {
                badge.classList.add('bg-green-100', 'text-green-800', 'hover:bg-green-200');
                dot.classList.add('bg-green-400');
            } else if (data.status === 'cancelled') {
                badge.classList.add('bg-red-100', 'text-red-800', 'hover:bg-red-200');
                dot.classList.add('bg-red-400');
            }
            text.textContent = data.status.charAt(0).toUpperCase() + data.status.slice(1);

            // Show success message with end date info
            if (data.status === 'active' && data.end_date) {
                alert('Subscription activated! End date: ' + data.end_date + '\nPayment status updated to completed.');
            }
        }
    });
}

// Auto-fill amount + auto-detect trial when package is selected
document.getElementById('packageId').addEventListener('change', function() {
    const selectedOption = this.options[this.selectedIndex];
    const price  = parseFloat(selectedOption.dataset.price || 0);
    const slug   = (selectedOption.dataset.slug  || '').toLowerCase();
    const name   = (selectedOption.dataset.name  || '').toLowerCase();

    // Auto-fill price
    document.getElementById('amountPaid').value = price > 0 ? price : '';

    // Auto-check is_trial if package is free/trial
    const isTrial = price === 0 || slug.includes('trial') || name.includes('trial');
    document.getElementById('isTrial').checked = isTrial;
});

// Close modals on outside click
document.getElementById('subscriptionModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeDeleteModal();
});

document.getElementById('devicesModal').addEventListener('click', function(e) {
    if (e.target === this) closeDevicesModal();
});

// Close modals on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeModal();
        closeDeleteModal();
        closeDevicesModal();
        closeViewModal();
    }
});
</script>
@endpush
