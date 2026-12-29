<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use App\Models\SavedLead;
use App\Models\AdminApiKey;
use App\Models\Country;
use App\Models\LeadFolder;
use App\Services\EmailTracking\FollowUpStages;
use App\Http\Controllers\Concerns\ResolvesLeadCenterOwner;
use Carbon\Carbon;
use App\Exports\LeadsExport;
use Maatwebsite\Excel\Facades\Excel;

class LeadsController extends Controller
{
    use ResolvesLeadCenterOwner;

    /**
     * Show saved leads
     */
public function index(Request $request)
{
    $user = Auth::user();

    // Get filter parameters
    $search = $request->get('search');
    $countryId = $request->get('country_id');
    $stateId = $request->get('state_id');
    $cityId = $request->get('city_id');
    $status = $request->get('status');
    $rating = $request->get('rating');
    $lastReview = $request->get('last_review');
    $reviewsCount = $request->get('reviews_count');
    $hasEmail = $request->get('has_email', '');
    $hasPhone = $request->get('has_phone', '');
    $hasWebsite = $request->get('has_website', '');
    $perPage = $request->get('per_page', 30);
    $perPage = $perPage === 'all' ? PHP_INT_MAX : (int) $perPage;
    $selectedUserId = $request->get('user_id'); // User filter
    $leadCategory   = $request->get('lead_category');
    $hasFollowUp    = $request->get('has_follow_up', '');
    $folderId       = $request->get('folder_id', '');

    // Manual (lead statuses you set) or Auto (email responses). The choice is remembered.
    $mode = in_array($request->get('mode'), ['manual', 'auto'], true) ? $request->get('mode') : session('leads_mode', 'manual');
    session(['leads_mode' => $mode]);
    $emailStatus = $mode === 'auto' && array_key_exists((string) $request->get('email_status'), \App\Services\EmailTracking\LeadEmailStatus::STATES)
        ? $request->get('email_status') : '';

    // Determine the account owner (company or user itself)
    $accountOwner = $user->isTeamMember() ? $user->company : $user;

    // Get user IDs to query (company + team members, or specific user if filtered)
    $allowedUserIds = $this->getAllowedUserIds($user);

    if ($selectedUserId) {
        // Filter by specific user — only the company account or one of its own team members
        if (!in_array((int) $selectedUserId, array_map('intval', $allowedUserIds), true)) {
            abort(403, 'You are not allowed to view these leads.');
        }
        $userIds = [(int) $selectedUserId];
    } else {
        // Show all users (company + team members)
        $userIds = $allowedUserIds;
    }

    // Build base query (all filters EXCEPT status — so stats always show all status counts)
    $query = SavedLead::whereIn('user_id', $userIds);

    // Imported leads only (My Leads -> Import)
    $importedOnly = $request->get('source') === SavedLead::SOURCE_IMPORT;
    $importedCount = (clone $query)->where('found_via_api', SavedLead::SOURCE_IMPORT)->count();
    if ($importedOnly) {
        $query->where('found_via_api', SavedLead::SOURCE_IMPORT);
    }

    if ($search) {
        $query->where(function($q) use ($search) {
            $q->where('name', 'LIKE', "%{$search}%")
              ->orWhere('address', 'LIKE', "%{$search}%")
              ->orWhere('phone', 'LIKE', "%{$search}%")
              ->orWhere('email', 'LIKE', "%{$search}%")
              ->orWhere('website', 'LIKE', "%{$search}%")
              ->orWhere('search_query', 'LIKE', "%{$search}%");
        });
    }

    if ($countryId) {
        $query->where('country', $countryId);
    }

    if ($stateId) {
        $query->where('state', $stateId);
    }

    if ($cityId) {
        $query->where('city', $cityId);
    }

    if ($rating) {
        $query->where('rating', '<=', $rating);
    }

    if ($lastReview) {
        $cutoffDate = match($lastReview) {
            '1-day'    => Carbon::now()->subDay(),
            '1-week'   => Carbon::now()->subWeek(),
            '1-month'  => Carbon::now()->subMonth(),
            '3-months' => Carbon::now()->subMonths(3),
            '6-months' => Carbon::now()->subMonths(6),
            default    => null
        };
        if ($cutoffDate) {
            $query->where('last_review_date', '>=', $cutoffDate->toDateTimeString());
        }
    }

    if ($reviewsCount) {
        if ($reviewsCount === 'lt30')       $query->where('total_reviews', '<', 30);
        elseif ($reviewsCount === 'gte30')  $query->where('total_reviews', '>=', 30);
        elseif ($reviewsCount === 'lt50')   $query->where('total_reviews', '<', 50);
        elseif ($reviewsCount === 'gte50')  $query->where('total_reviews', '>=', 50);
        elseif ($reviewsCount === 'lt100')  $query->where('total_reviews', '<', 100);
        elseif ($reviewsCount === 'gte100') $query->where('total_reviews', '>=', 100);
    }

    if ($hasEmail === '1') {
        $query->whereNotNull('email')->where('email', '!=', '');
    } elseif ($hasEmail === '0') {
        $query->where(fn($q) => $q->whereNull('email')->orWhere('email', ''));
    }

    if ($hasPhone === '1') {
        $query->whereNotNull('phone')->where('phone', '!=', '');
    } elseif ($hasPhone === '0') {
        $query->where(fn($q) => $q->whereNull('phone')->orWhere('phone', ''));
    }

    if ($hasWebsite === '1') {
        $query->whereNotNull('website')->where('website', '!=', '');
    } elseif ($hasWebsite === '0') {
        $query->where(fn($q) => $q->whereNull('website')->orWhere('website', ''));
    }

    // Stats: clone before status/category filters so counts are not skewed
    // Folder dropdown: leads with a finished AI analysis (null = the plan has no AI Outreach, only totals are shown)
    $analysedIds = \App\Services\PlanFeatures::enabled($user, 'ai_sales_profile_enabled') && \Illuminate\Support\Facades\Schema::hasTable('ai_lead_analyses')
        ? \App\Models\AiLeadAnalysis::ownedBy($user->getAccountOwner())->where('status', \App\Models\AiLeadAnalysis::STATUS_COMPLETED)->whereNotNull('saved_lead_id')->select('saved_lead_id')
        : null;
    $analysedCount = $analysedIds ? (clone $query)->whereIn('saved_leads.id', $analysedIds)->count() : null;

    $statsRows = (clone $query)->get(['contact_status', 'website', 'total_reviews', 'last_review_date', 'seo_score', 'rating', 'follow_up_date']);
    $stats = [
        'total'          => $statsRows->count(),
        'contacted'      => $statsRows->where('contact_status', 'contacted')->count(),
        'pending'        => $statsRows->where('contact_status', 'not_contacted')->count(),
        'converted'      => $statsRows->where('contact_status', 'converted')->count(),
        'responded'      => $statsRows->where('contact_status', 'responded')->count(),
        'closed'         => $statsRows->where('contact_status', 'closed')->count(),
        'follow_up' => $statsRows->where('contact_status', 'follow_up')->count(),
        'scheduled' => $statsRows->filter(fn($r) => $r->follow_up_date && $r->contact_status !== 'follow_up')->count(),
    ];

    $categoryStats = ['hot' => 0, 'good' => 0, 'competitive' => 0, 'inactive' => 0, 'seo_weak' => 0, 'low_rating' => 0];
    foreach ($statsRows as $row) {
        $cat = $row->lead_category;
        $categoryStats[$cat] = ($categoryStats[$cat] ?? 0) + 1;

        // SEO Weak: no website OR checked score ≤ 50
        if (empty($row->website) || ($row->seo_score !== null && $row->seo_score >= 0 && $row->seo_score <= 50)) {
            $categoryStats['seo_weak']++;
        }

        // Low Rating: rating exists and is ≤ 3.5
        if ($row->rating !== null && $row->rating <= 3.5) {
            $categoryStats['low_rating']++;
        }
    }

    // Auto mode: email response of every lead matching the filters (for the cards and the email filter)
    $emailStates = [];
    $emailStats = [];
    $followUpPeople = [];  // lead id => its follow-ups
    $followUpStages = [];  // the Follow-up 1-4 boxes; empty = not in the plan
    $followUpFilter = null; // [stage, state] of the opened box
    if ($mode === 'auto') {
        $emailStatusService = app(\App\Services\EmailTracking\LeadEmailStatus::class);
        $emailStates = $emailStatusService->forLeads($accountOwner->id, $matchingIds = (clone $query)->pluck('id'));
        $emailStats = \App\Services\EmailTracking\LeadEmailStatus::counts($emailStates, $stats['total']);
        if ($emailStatus === 'not_emailed') {
            $query->whereNotIn('id', array_keys($emailStates) ?: [0]);
        } elseif ($emailStatus !== '') {
            $query->whereIn('id', array_keys(array_filter($emailStates, fn ($r) => $r['state'] === $emailStatus)) ?: [0]);
        }

        if (\App\Services\PlanFeatures::enabled($user, 'email_followups_enabled')) {
            $matching = $matchingIds->flip();
            foreach (app(FollowUpStages::class)->people($accountOwner) as $person) {
                if ($person['lead_id'] && isset($matching[$person['lead_id']])) {
                    $followUpPeople[$person['lead_id']] = $person;
                }
            }
            $followUpStages = FollowUpStages::counts($followUpPeople);
            if (preg_match('/^([1-' . FollowUpStages::MAX . '])_(' . implode('|', array_keys(FollowUpStages::STATES)) . ')$/', (string) $request->query('follow_up'), $m)) {
                $followUpFilter = [(int) $m[1], $m[2]];
                $query->whereIn('id', array_keys(array_filter($followUpPeople, fn ($p) => FollowUpStages::matches($p, ...$followUpFilter))) ?: [0]);
            }
        }
    }

    // Apply status filter only for the leads list
    if ($status) {
        $query->where('contact_status', $status);
    }

    // Show leads that have a follow_up_date set but are not yet marked as follow_up
    if ($hasFollowUp === '1') {
        $query->whereNotNull('follow_up_date')->where('contact_status', '!=', 'follow_up');
    }

    // Apply lead category filter
    if ($leadCategory) {
        $days365ago = Carbon::now()->subDays(365)->toDateTimeString();
        $days180ago = Carbon::now()->subDays(180)->toDateTimeString();

        if ($leadCategory === 'inactive') {
            $query->where(function ($q) use ($days365ago) {
                $q->whereNull('last_review_date')
                  ->orWhere('last_review_date', '<', $days365ago);
            })->where(function ($q) {
                // Exclude SEO-checked leads (they have their own category)
                $q->whereNull('seo_score')->orWhere('seo_score', '<', 0);
            });
        } elseif ($leadCategory === 'hot') {
            $query->where(function ($q) use ($days365ago, $days180ago) {
                // SEO-based: website exists, seo_score ≤ 50
                $q->where(function ($q2) {
                    $q2->whereNotNull('website')->where('website', '!=', '')
                       ->whereNotNull('seo_score')->where('seo_score', '>=', 0)
                       ->where('seo_score', '<=', 50);
                })
                // Review-based: no website, recent, low reviews
                ->orWhere(function ($q2) use ($days365ago, $days180ago) {
                    $q2->where('last_review_date', '>=', $days365ago)
                       ->where('last_review_date', '>=', $days180ago)
                       ->where(fn ($q3) => $q3->whereNull('website')->orWhere('website', ''))
                       ->where('total_reviews', '<', 50);
                });
            });
        } elseif ($leadCategory === 'good') {
            $query->where(function ($q) use ($days365ago, $days180ago) {
                // SEO-based: website exists, seo_score 51–70
                $q->where(function ($q2) {
                    $q2->whereNotNull('website')->where('website', '!=', '')
                       ->whereNotNull('seo_score')->where('seo_score', '>', 50)
                       ->where('seo_score', '<=', 70);
                })
                // Review-based: recent, ≤200 reviews, not already hot
                ->orWhere(function ($q2) use ($days365ago, $days180ago) {
                    $q2->where('last_review_date', '>=', $days365ago)
                       ->where('last_review_date', '>=', $days180ago)
                       ->where('total_reviews', '<=', 200)
                       ->where(function ($q3) {
                           $q3->whereNotNull('website')->where('website', '!=', '')
                              ->orWhere('total_reviews', '>=', 50);
                       })
                       ->where(function ($q3) {
                           $q3->whereNull('seo_score')->orWhere('seo_score', '<', 0);
                       });
                });
            });
        } elseif ($leadCategory === 'competitive') {
            $query->where(function ($q) use ($days365ago, $days180ago) {
                // SEO-based: website exists, seo_score > 70
                $q->where(function ($q2) {
                    $q2->whereNotNull('website')->where('website', '!=', '')
                       ->whereNotNull('seo_score')->where('seo_score', '>', 70);
                })
                // Review-based: original competitive logic, but only unchecked leads
                ->orWhere(function ($q2) use ($days365ago, $days180ago) {
                    $q2->where('last_review_date', '>=', $days365ago)
                       ->where(function ($q3) use ($days180ago) {
                           $q3->where('total_reviews', '>', 200)
                              ->orWhere('last_review_date', '<', $days180ago);
                       })
                       ->where(function ($q3) {
                           $q3->whereNull('seo_score')->orWhere('seo_score', '<', 0);
                       });
                });
            });
        } elseif ($leadCategory === 'seo_weak') {
            // No website OR seo_score ≤ 50
            $query->where(function ($q) {
                $q->whereNull('website')
                  ->orWhere('website', '')
                  ->orWhere(function ($q2) {
                      $q2->whereNotNull('website')->where('website', '!=', '')
                         ->whereNotNull('seo_score')->where('seo_score', '>=', 0)
                         ->where('seo_score', '<=', 50);
                  });
            });
        } elseif ($leadCategory === 'low_rating') {
            $query->whereNotNull('rating')->where('rating', '<=', 3.5);
        }
    }

    // Apply folder filter
    if ($folderId === 'none') {
        // Leads that are not in any folder yet, so they can be selected and moved into one
        $query->whereDoesntHave('folders');
    } elseif ($folderId) {
        $query->whereHas('folders', function ($q) use ($folderId) {
            $q->where('lead_folders.id', $folderId);
        });
    }

    // Sort: hot leads first, then good, competitive, inactive; secondary by newest
    $days365ago = Carbon::now()->subDays(365)->toDateTimeString();
    $days180ago = Carbon::now()->subDays(180)->toDateTimeString();

    $leads = $query->orderByRaw(
        "CASE
            WHEN (last_review_date IS NULL OR last_review_date < ?) THEN 4
            WHEN ((website IS NULL OR website = '') AND total_reviews < 50 AND last_review_date >= ?) THEN 1
            WHEN (total_reviews <= 200 AND last_review_date >= ?) THEN 2
            ELSE 3
         END",
        [$days365ago, $days180ago, $days180ago]
    )->orderBy('created_at', 'desc')
     ->paginate($perPage)
     ->withQueryString();

    // AI analysis state per lead on this page: 'completed' (analysed) or 'open' (queued / analysing)
    $aiStates = [];
    if (\Illuminate\Support\Facades\Schema::hasTable('ai_lead_analyses') && $leads->isNotEmpty()) {
        $rows = \App\Models\AiLeadAnalysis::ownedBy($user->getAccountOwner())
            ->whereIn('saved_lead_id', $leads->pluck('id'))
            ->whereIn('status', array_merge([\App\Models\AiLeadAnalysis::STATUS_COMPLETED], \App\Models\AiLeadAnalysis::OPEN_STATUSES))
            ->get(['saved_lead_id', 'status']);
        foreach ($rows as $r) {
            $state = $r->status === \App\Models\AiLeadAnalysis::STATUS_COMPLETED ? 'completed' : 'open';
            if (($aiStates[$r->saved_lead_id] ?? null) !== 'completed') {
                $aiStates[$r->saved_lead_id] = $state; // a finished analysis wins over a running re-analysis
            }
        }
    }

    // Countries for dropdown
    $countries = Country::orderBy('name')->get();

    // Folders for current account owner
    $accountOwnerId = ($user->isTeamMember() ? $user->company : $user)->id;
    $folders = LeadFolder::where('user_id', $accountOwnerId)
        ->withCount('leads')
        ->when($analysedIds, fn ($q) => $q->withCount(['leads as analysed_count' => fn ($l) => $l->whereIn('saved_leads.id', $analysedIds)]))
        ->orderBy('name')
        ->get();
    $noFolderCount = $folders->isNotEmpty()
        ? SavedLead::whereIn('user_id', $userIds)->whereDoesntHave('folders')->count()
        : 0;
    $noFolderAnalysed = $analysedIds && $noFolderCount
        ? SavedLead::whereIn('user_id', $userIds)->whereDoesntHave('folders')->whereIn('saved_leads.id', $analysedIds)->count()
        : ($analysedIds ? 0 : null);

    return view('user.leads', compact(
        'countries', 'user', 'leads', 'stats', 'categoryStats',
        'search', 'countryId', 'stateId', 'cityId',
        'status', 'rating', 'lastReview', 'reviewsCount',
        'hasEmail', 'hasPhone', 'hasWebsite', 'selectedUserId', 'leadCategory', 'hasFollowUp',
        'folders', 'folderId', 'noFolderCount', 'analysedCount', 'noFolderAnalysed', 'importedOnly', 'importedCount', 'aiStates',
        'mode', 'emailStatus', 'emailStates', 'emailStats',
        'followUpPeople', 'followUpStages', 'followUpFilter'
    ));
    
}

    
    /**
     * Get allowed user IDs for accessing leads
     */
    private function getAllowedUserIds($user)
    {
        $accountOwner = $user->isTeamMember() ? $user->company : $user;
        $userIds = [$accountOwner->id];

        if ($accountOwner->isCompany()) {
            $teamMemberIds = $accountOwner->teamMembers()->pluck('id')->toArray();
            $userIds = array_merge($userIds, $teamMemberIds);
        }

        return $userIds;
    }

    /**
     * Get lead statistics
     */
    private function getLeadStats($userIds)
    {
        // Accept array of user IDs for company-wide stats
        if (!is_array($userIds)) {
            $userIds = [$userIds];
        }

        $total = SavedLead::whereIn('user_id', $userIds)->count();
        $contacted = SavedLead::whereIn('user_id', $userIds)->where('contact_status', 'contacted')->count();
        $pending = SavedLead::whereIn('user_id', $userIds)->where('contact_status', 'not_contacted')->count();
        $converted = SavedLead::whereIn('user_id', $userIds)->where('contact_status', 'converted')->count();

        return [
            'total' => $total,
            'contacted' => $contacted,
            'pending' => $pending,
            'converted' => $converted
        ];
    }
    
    /**
     * Get lead details
     */
    public function show($id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        return response()->json([
            'success' => true,
            'lead' => $this->formatLeadForResponse($lead)
        ]);
    }

    /** The activity popup of one lead (HTML). */
    public function activity(\App\Services\LeadActivity $activity, $id)
    {
        $user = Auth::user();
        $lead = SavedLead::whereIn('user_id', $this->getAllowedUserIds($user))->with('user:id,name')->findOrFail($id);

        return view('user.leads._activity', ['activity' => $activity->for($user->getAccountOwner(), $lead)]);
    }

    /**
     * Update lead status
     */
    public function updateStatus(Request $request, $id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        $request->validate([
            'status' => 'required|in:not_contacted,contacted,responded,converted,not_interested,closed,follow_up'
        ]);

        $lead->update([
            'contact_status' => $request->status,
            'is_contacted' => $request->status !== 'not_contacted'
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lead status updated successfully'
        ]);
    }

    /**
     * Update lead notes
     */
    public function updateNotes(Request $request, $id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        $request->validate([
            'notes' => 'nullable|string|max:2000'
        ]);

        $lead->update(['notes' => $request->notes]);

        return response()->json([
            'success' => true,
            'message' => 'Notes updated successfully'
        ]);
    }

    /**
     * Update lead follow-up details (source, date, note)
     */
    public function updateFollowUp(Request $request, $id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        $request->validate([
            'follow_up_source' => 'nullable|in:email,facebook,linkedin,x,whatsapp,instagram',
            'follow_up_date'   => 'nullable|date',
            'notes'            => 'nullable|string|max:2000',
        ]);

        $data = [];
        if ($request->has('follow_up_source')) $data['follow_up_source'] = $request->follow_up_source;
        if ($request->has('follow_up_date'))   $data['follow_up_date']   = $request->follow_up_date;
        if ($request->has('notes'))            $data['notes']            = $request->notes;

        $lead->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Follow-up saved successfully'
        ]);
    }

    /**
     * Update a single contact field (email, phone, or one social link)
     */
    public function updateContact(Request $request, $id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        $request->validate([
            'channel' => 'required|in:email,whatsapp,facebook,linkedin,x,instagram',
            'value'   => 'nullable|string|max:500',
        ]);

        $channel = $request->channel;
        $value   = $request->value ?? '';

        if ($channel === 'email') {
            $value = trim($value);
            if ($value !== '' && (strlen($value) > 255 || !filter_var($value, FILTER_VALIDATE_EMAIL))) {
                return response()->json(['success' => false, 'message' => 'Please enter a valid email address.'], 422);
            }
            // Same lead record is shown in My Leads and AI Outreach, so both update at once
            $lead->update(['email' => $value !== '' ? strtolower($value) : null]);
        } elseif ($channel === 'whatsapp') {
            $lead->update(['phone' => $value ?: null]);
        } else {
            $platformPatterns = [
                'facebook'  => ['facebook.com'],
                'linkedin'  => ['linkedin.com'],
                'x'         => ['twitter.com', 'x.com'],
                'instagram' => ['instagram.com'],
            ];
            // Social links must be real http(s) URLs (no javascript:/data: links)
            if ($value) {
                $value = \App\Support\SafeUrl::http($value);
                if ($value === null) {
                    return response()->json(['success' => false, 'message' => 'Please enter a valid http(s) link.'], 422);
                }
            }

            $patterns = $platformPatterns[$channel] ?? [];
            $links = $lead->social_links ?? [];
            if (!is_array($links)) $links = [];

            $idx = -1;
            foreach ($links as $i => $link) {
                foreach ($patterns as $p) {
                    if (str_contains($link, $p)) { $idx = $i; break 2; }
                }
            }

            if ($value) {
                if ($idx >= 0) $links[$idx] = $value;
                else $links[] = $value;
            } elseif ($idx >= 0) {
                array_splice($links, $idx, 1);
            }

            $lead->update(['social_links' => $links]);
        }

        return response()->json(['success' => true, 'message' => 'Contact updated', 'email' => $lead->fresh()->email]);
    }

    /**
     * Check SEO score via Google PageSpeed API
     */
    public function checkSeo($id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        if (empty($lead->website)) {
            return response()->json(['success' => false, 'message' => 'No website']);
        }

        // Skip only if already has a score (0+ means checked, negative means old failed check — re-run those)
        if ($lead->seo_score !== null && $lead->seo_score >= 0) {
            return response()->json(['success' => true, 'score' => $lead->seo_score, 'cached' => true]);
        }

        // Use where('status','active') directly — bypasses extension_mode which only applies to Places API
        $apiKey = config('services.google_pagespeed.key');

        try {
            $params = [
                'url'      => $lead->website,
                'strategy' => 'mobile',
                'category' => 'performance',
            ];
            if ($apiKey) {
                $params['key'] = $apiKey;
            }

            $response = Http::timeout(30)->get('https://www.googleapis.com/pagespeedonline/v5/runPagespeed', $params);

            $data = $response->json();
            $score = null;

            if (isset($data['lighthouseResult']['categories']['performance']['score'])) {
                $score = (int) round($data['lighthouseResult']['categories']['performance']['score'] * 100);
            }

            if ($score === null) {
                return $this->seoScoreUnavailable($lead);
            }

            $lead->update(['seo_score' => $score]);

            return response()->json(['success' => true, 'score' => $score]);
        } catch (\Exception $e) {
            return $this->seoScoreUnavailable($lead);
        }
    }

    /**
     * PageSpeed could not score the site. Never invent a number: store the
     * "checked but unavailable" marker (-1, which the next check retries) and
     * tell the UI the score is not available.
     */
    private function seoScoreUnavailable(SavedLead $lead)
    {
        $lead->update(['seo_score' => SavedLead::SEO_SCORE_UNAVAILABLE]);

        return response()->json([
            'success' => false,
            'score'   => null,
            'status'  => 'unavailable',
            'message' => 'Performance score is not available for this website right now. You can retry later.',
        ]);
    }

    /**
     * Delete lead
     */
    public function destroy($id)
    {
        $user = Auth::user();
        $allowedUserIds = $this->getAllowedUserIds($user);
        $lead = SavedLead::whereIn('user_id', $allowedUserIds)->findOrFail($id);

        $lead->delete();

        return response()->json([
            'success' => true,
            'message' => 'Lead deleted successfully'
        ]);
    }
    
    /**
     * Bulk actions
     */
    public function bulkAction(Request $request)
    {
        $user = Auth::user();
        
        $request->validate([
            'action' => 'required|in:delete,update_status,add_to_lead_center',
            'lead_ids' => 'required|array',
            'lead_ids.*' => 'integer|exists:saved_leads,id',
            'status' => 'required_if:action,update_status|in:not_contacted,contacted,responded,converted,not_interested,closed,follow_up'
        ]);

        $leadIds = $request->lead_ids;
        $action = $request->action;

        // Moving leads into Lead Center only reads the originals (never mutates them), so it's safe to
        // allow it across the whole team's leads — same read scope as the index/show endpoints.
        if ($action === 'add_to_lead_center') {
            $allowedUserIds = $this->getAllowedUserIds($user);
            $leads = SavedLead::whereIn('user_id', $allowedUserIds)->whereIn('id', $leadIds)->get();

            if ($leads->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'No matching leads found'], 404);
            }

            $result = (new \App\Services\LeadCenterImportService())->importFromSavedLeads(
                $this->leadCenterOwner()->id,
                $leads
            );

            $message = "{$result['imported']} lead(s) added to Lead Center.";
            if ($result['skipped_duplicate'] > 0) {
                $message .= " {$result['skipped_duplicate']} skipped because they already exist in Lead Center.";
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $result['imported'],
                'skipped_duplicate' => $result['skipped_duplicate'],
            ]);
        }

        // Verify all leads belong to the user
        $leads = SavedLead::where('user_id', $user->id)->whereIn('id', $leadIds)->get();
        
        if ($leads->count() !== count($leadIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Some leads do not belong to you'
            ], 403);
        }
        
        if ($action === 'delete') {
            SavedLead::where('user_id', $user->id)->whereIn('id', $leadIds)->delete();
            $message = 'Selected leads deleted successfully';
        } elseif ($action === 'update_status') {
            // One by one, so each change is kept in the lead's activity
            $leads->each(fn (SavedLead $lead) => $lead->update([
                'contact_status' => $request->status,
                'is_contacted' => $request->status !== 'not_contacted'
            ]));
            $message = 'Lead statuses updated successfully';
        }
        
        return response()->json([
            'success' => true,
            'message' => $message
        ]);
    }
    
    /**
     * Safely convert a value to array whether it is already an array or a JSON string.
     */
    private function toArray($value): array
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Get latest review date from reviews sample
     */
    private function getLatestReviewDate($reviewsSample)
    {
        if (!$reviewsSample || !is_array($reviewsSample) || empty($reviewsSample)) {
            return null;
        }
        
        $latestTime = 0;
        foreach ($reviewsSample as $review) {
            if (isset($review['time']) && $review['time'] > $latestTime) {
                $latestTime = $review['time'];
            }
        }
        
        return $latestTime > 0 ? Carbon::createFromTimestamp($latestTime) : null;
    }
    
    /**
     * Export leads to CSV/Excel
     */
    public function export(Request $request)
    {
        $user = Auth::user();

        // Check export limit based on package
        $exportLimit = $user->getFeatureLimit('export_leads');

        if ($exportLimit !== -1) {
            // Count today's exports
            $todayExportCount = \App\Models\ExportHistory::where('user_id', $user->id)
                ->whereDate('created_at', today())
                ->count();

            if ($todayExportCount >= $exportLimit) {
                return back()->with('error', "You have reached your daily export limit ($exportLimit exports). Please upgrade your package or try again tomorrow.");
            }
        }

        // Get the same filtered query as the index page
        $search = $request->get('search');
        $countryId = $request->get('country_id');
        $stateId = $request->get('state_id');
        $cityId = $request->get('city_id');
        $status = $request->get('status');
        $rating = $request->get('rating');
        $lastReview = $request->get('last_review');
        $reviewsCount = $request->get('reviews_count');
        $hasEmail = $request->get('has_email');
        $hasPhone = $request->get('has_phone');
        $hasWebsite = $request->get('has_website');

        // Build query with same filters
        $query = SavedLead::where('user_id', $user->id);

        if ($request->get('source') === SavedLead::SOURCE_IMPORT) {
            $query->where('found_via_api', SavedLead::SOURCE_IMPORT);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('address', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('website', 'LIKE', "%{$search}%")
                  ->orWhere('search_query', 'LIKE', "%{$search}%");
            });
        }

        if ($countryId) {
            $query->where('country', $countryId);
        }

        if ($stateId) {
            $query->where('state', $stateId);
        }

        if ($cityId) {
            $query->where('city', $cityId);
        }

        if ($status) {
            $query->where('contact_status', $status);
        }

        if ($rating) {
            $query->where('rating', '<=', $rating);
        }

        if ($lastReview) {
            $cutoffDate = match($lastReview) {
                '1-day' => Carbon::now()->subDay(),
                '1-week' => Carbon::now()->subWeek(),
                '1-month' => Carbon::now()->subMonth(),
                '3-months' => Carbon::now()->subMonths(3),
                '6-months' => Carbon::now()->subMonths(6),
                default => null
            };

            if ($cutoffDate) {
                $query->where('last_review_date', '>=', $cutoffDate->toDateTimeString());
            }
        }

        if ($reviewsCount) {
            if ($reviewsCount === 'lt30') {
                $query->where('total_reviews', '<', 30);
            } elseif ($reviewsCount === 'gte30') {
                $query->where('total_reviews', '>=', 30);
            } elseif ($reviewsCount === 'lt50') {
                $query->where('total_reviews', '<', 50);
            } elseif ($reviewsCount === 'gte50') {
                $query->where('total_reviews', '>=', 50);
            } elseif ($reviewsCount === 'lt100') {
                $query->where('total_reviews', '<', 100);
            } elseif ($reviewsCount === 'gte100') {
                $query->where('total_reviews', '>=', 100);
            }
        }

        if ($hasEmail === '1') {
            $query->whereNotNull('email')->where('email', '!=', '');
        } elseif ($hasEmail === '0') {
            $query->where(fn($q) => $q->whereNull('email')->orWhere('email', ''));
        }
        if ($hasPhone === '1') {
            $query->whereNotNull('phone')->where('phone', '!=', '');
        } elseif ($hasPhone === '0') {
            $query->where(fn($q) => $q->whereNull('phone')->orWhere('phone', ''));
        }
        if ($hasWebsite === '1') {
            $query->whereNotNull('website')->where('website', '!=', '');
        } elseif ($hasWebsite === '0') {
            $query->where(fn($q) => $q->whereNull('website')->orWhere('website', ''));
        }

        // Get all leads (not paginated for export) with relationships
        $leads = $query->with(['countryRelation', 'stateRelation', 'cityRelation'])
                      ->orderBy('created_at', 'desc')
                      ->get();

        if ($leads->isEmpty()) {
            return back()->with('error', 'No leads to export.');
        }

        // Log export action
        \App\Models\ExportHistory::create([
            'user_id' => $user->id,
            'export_type' => 'leads',
            'records_count' => $leads->count(),
            'filters' => json_encode($request->all())
        ]);

        // Generate filename
        $filename = 'leads_export_' . date('Y-m-d_H-i-s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function() use ($leads) {
            $file = fopen('php://output', 'w');

            // CSV Headers
            fputcsv($file, [
                'Query',
                'Company',
                'Number',
                'Email',
                'Website',
                'City',
                'State',
                'Country',
                'Total Reviews',
                'Latest Review',
                'GMB Profile',
                'Facebook',
                'Instagram',
                'Twitter',
                'LinkedIn',
                'YouTube',
                'Pinterest'
            ]);

            // CSV Data
            foreach ($leads as $lead) {
                // Decode social links
                $socialLinks = $this->toArray($lead->social_links);

                // Extract social media links
                $facebook = '';
                $instagram = '';
                $twitter = '';
                $linkedin = '';
                $youtube = '';
                $pinterest = '';

                if (is_array($socialLinks)) {
                    foreach ($socialLinks as $link) {
                        if (str_contains($link, 'facebook.com')) {
                            $facebook = $link;
                        } elseif (str_contains($link, 'instagram.com')) {
                            $instagram = $link;
                        } elseif (str_contains($link, 'twitter.com') || str_contains($link, 'x.com')) {
                            $twitter = $link;
                        } elseif (str_contains($link, 'linkedin.com')) {
                            $linkedin = $link;
                        } elseif (str_contains($link, 'youtube.com')) {
                            $youtube = $link;
                        } elseif (str_contains($link, 'pinterest.com')) {
                            $pinterest = $link;
                        }
                    }
                }

                // Get latest review date
                $reviewsSample = $this->toArray($lead->reviews_sample);
                $latestReview = '';
                if (!empty($reviewsSample) && is_array($reviewsSample)) {
                    $latestTime = 0;
                    foreach ($reviewsSample as $review) {
                        if (isset($review['time']) && $review['time'] > $latestTime) {
                            $latestTime = $review['time'];
                        }
                    }
                    if ($latestTime > 0) {
                        $latestReview = Carbon::createFromTimestamp($latestTime)->format('Y-m-d H:i:s');
                    }
                }

                fputcsv($file, [
                    $lead->search_query ?? '',
                    $lead->name ?? '',
                    $lead->phone ?? '',
                    $lead->email ?? '',
                    $lead->website ?? '',
                    $lead->cityRelation?->name ?? '',
                    $lead->stateRelation?->name ?? '',
                    $lead->countryRelation?->name ?? '',
                    $lead->total_reviews ?? 0,
                    $latestReview,
                    $lead->google_profile_url ?? '',
                    $facebook,
                    $instagram,
                    $twitter,
                    $linkedin,
                    $youtube,
                    $pinterest
                ]);
            }

            fclose($file);
        }, 200, $headers);
    }

    /**
     * Export leads to Excel
     */
    public function exportExcel(Request $request)
    {
        $user = Auth::user();

        // Check export limit based on package
        $exportLimit = $user->getFeatureLimit('export_leads');

        if ($exportLimit !== -1) {
            // Count today's exports
            $todayExportCount = \App\Models\ExportHistory::where('user_id', $user->id)
                ->whereDate('created_at', today())
                ->count();

            if ($todayExportCount >= $exportLimit) {
                return back()->with('error', "You have reached your daily export limit ($exportLimit exports). Please upgrade your package or try again tomorrow.");
            }
        }

        // Get the same filtered query as the index page
        $search = $request->get('search');
        $countryId = $request->get('country_id');
        $stateId = $request->get('state_id');
        $cityId = $request->get('city_id');
        $status = $request->get('status');
        $rating = $request->get('rating');
        $lastReview = $request->get('last_review');
        $reviewsCount = $request->get('reviews_count');
        $hasEmail = $request->get('has_email');
        $hasPhone = $request->get('has_phone');
        $hasWebsite = $request->get('has_website');

        // Build query with same filters
        $query = SavedLead::where('user_id', $user->id);

        if ($request->get('source') === SavedLead::SOURCE_IMPORT) {
            $query->where('found_via_api', SavedLead::SOURCE_IMPORT);
        }

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('address', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('website', 'LIKE', "%{$search}%")
                  ->orWhere('search_query', 'LIKE', "%{$search}%");
            });
        }

        if ($countryId) {
            $query->where('country', $countryId);
        }

        if ($stateId) {
            $query->where('state', $stateId);
        }

        if ($cityId) {
            $query->where('city', $cityId);
        }

        if ($status) {
            $query->where('contact_status', $status);
        }

        if ($rating) {
            $query->where('rating', '<=', $rating);
        }

        if ($lastReview) {
            $cutoffDate = match($lastReview) {
                '1-day' => Carbon::now()->subDay(),
                '1-week' => Carbon::now()->subWeek(),
                '1-month' => Carbon::now()->subMonth(),
                '3-months' => Carbon::now()->subMonths(3),
                '6-months' => Carbon::now()->subMonths(6),
                default => null
            };

            if ($cutoffDate) {
                $query->where('last_review_date', '>=', $cutoffDate->toDateTimeString());
            }
        }

        if ($reviewsCount) {
            if ($reviewsCount === 'lt30') {
                $query->where('total_reviews', '<', 30);
            } elseif ($reviewsCount === 'gte30') {
                $query->where('total_reviews', '>=', 30);
            } elseif ($reviewsCount === 'lt50') {
                $query->where('total_reviews', '<', 50);
            } elseif ($reviewsCount === 'gte50') {
                $query->where('total_reviews', '>=', 50);
            } elseif ($reviewsCount === 'lt100') {
                $query->where('total_reviews', '<', 100);
            } elseif ($reviewsCount === 'gte100') {
                $query->where('total_reviews', '>=', 100);
            }
        }

        if ($hasEmail === '1') {
            $query->whereNotNull('email')->where('email', '!=', '');
        } elseif ($hasEmail === '0') {
            $query->where(fn($q) => $q->whereNull('email')->orWhere('email', ''));
        }
        if ($hasPhone === '1') {
            $query->whereNotNull('phone')->where('phone', '!=', '');
        } elseif ($hasPhone === '0') {
            $query->where(fn($q) => $q->whereNull('phone')->orWhere('phone', ''));
        }
        if ($hasWebsite === '1') {
            $query->whereNotNull('website')->where('website', '!=', '');
        } elseif ($hasWebsite === '0') {
            $query->where(fn($q) => $q->whereNull('website')->orWhere('website', ''));
        }

        // Get all leads (not paginated for export) with relationships
        $leads = $query->with(['countryRelation', 'stateRelation', 'cityRelation'])
                      ->orderBy('created_at', 'desc')
                      ->get();

        if ($leads->isEmpty()) {
            return back()->with('error', 'No leads to export.');
        }

        // Log export action
        \App\Models\ExportHistory::create([
            'user_id' => $user->id,
            'export_type' => 'leads',
            'records_count' => $leads->count(),
            'filters' => json_encode($request->all())
        ]);

        // Generate filename
        $filename = 'leads_export_' . date('Y-m-d_H-i-s') . '.xlsx';

        // Download Excel file
        return Excel::download(new LeadsExport($leads), $filename);
    }

    /**
     * Format lead for API response
     */
    private function formatLeadForResponse($lead)
    {
        // Decode JSON fields — handle both string (raw) and array (already cast by model)
        $openingHours  = $this->toArray($lead->opening_hours);
        $socialLinks   = $this->toArray($lead->social_links);
        $reviewsSample = $this->toArray($lead->reviews_sample);

        // Get latest review date
        $latestReviewDate = $this->getLatestReviewDate($reviewsSample);

        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'category' => $lead->category,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'website' => $lead->website,
            'address' => $lead->address,
            'city' => $lead->city,
            'state' => $lead->state,
            'country' => $lead->country,
            'rating' => $lead->rating,
            'total_reviews' => $lead->total_reviews,
            'opening_hours' => $openingHours,
            'social_links' => $socialLinks,
            'reviews_sample' => $reviewsSample,
            'latest_review_date' => $latestReviewDate ? $latestReviewDate->format('M d, Y') : null,
            'latest_review_relative' => $latestReviewDate ? $latestReviewDate->diffForHumans() : null,
            'status' => $lead->contact_status,
            'notes' => $lead->notes,
            'follow_up_source' => $lead->follow_up_source,
            'follow_up_date' => $lead->follow_up_date ? $lead->follow_up_date->format('Y-m-d') : null,
            'follow_up_date_formatted' => $lead->follow_up_date ? $lead->follow_up_date->format('M d, Y') : null,
            'added_date' => $lead->created_at->format('M d, Y'),
            'google_profile_url' => $lead->google_profile_url,
            'is_contacted' => $lead->is_contacted,
            'tags' => $lead->tags ? explode(',', $lead->tags) : []
        ];
    }
}