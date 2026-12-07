<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\UserTutorialProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TutorialsController extends Controller
{
    /** The full CustomerNearMe guide: one YouTube video with chapters users can jump to. */
    public const VIDEO_ID = 'HybSLjeJBH8';

    /** [start "MM:SS", title, optional anchor used in links such as /user/tutorials#add-extension] */
    public const CHAPTERS = [
        ['00:00', 'Basic Overview of CustomerNearMe', 'overview'],
        ['03:15', 'Account Registration & Setup', 'registration'],
        ['04:35', 'Subscription Plans & Pricing', 'subscription'],
        ['06:05', 'Chrome Extension Installation & Setup', 'add-extension'],
        ['08:10', 'Creating Your AI Sales Profile', 'ai-sales-profile'],
        ['15:17', 'Connecting Your Gmail Account', 'gmail'],
        ['16:15', 'Connecting Your Business Email', 'business-email'],
        ['18:05', 'Generating Leads from Google Maps', 'find-leads'],
        ['21:18', 'Managing Leads in the Leads Dashboard', 'my-leads'],
        ['26:28', 'AI Website Analysis & Business Insights', 'ai-analysis'],
        ['33:26', 'Email Outreach Using Gmail & Business Email', 'email-outreach'],
        ['39:04', 'Creating & Managing Email Campaigns', 'campaigns'],
        ['42:00', 'Final Thoughts & Getting Started', 'final-thoughts'],
    ];

    /**
     * Show the guideline page (one video with chapters)
     */
    public function index()
    {
        $chapters = [];
        foreach (self::CHAPTERS as $i => [$time, $title, $anchor]) {
            [$m, $sec] = array_map('intval', explode(':', $time));
            $chapters[] = [
                'number' => $i < count(self::CHAPTERS) - 1 ? $i + 1 : null,
                'time' => $time,
                'seconds' => $m * 60 + $sec,
                'title' => $title,
                'anchor' => $anchor,
            ];
        }

        return view('user.tutorials', [
            'videoId' => self::VIDEO_ID,
            'chapters' => $chapters,
        ]);
    }

    /**
     * Mark tutorial as completed
     */
    public function markCompleted(Request $request)
    {
        $request->validate([
            'tutorial_key' => 'required|string'
        ]);

        $user = Auth::user();
        $tutorialKey = $request->tutorial_key;

        // Check if tutorial exists
        $tutorials = $this->getTutorialData();
        $tutorialExists = collect($tutorials)->contains('key', $tutorialKey);

        if (!$tutorialExists) {
            return response()->json(['success' => false, 'message' => 'Invalid tutorial']);
        }

        // Mark as completed (or update existing record)
        UserTutorialProgress::updateOrCreate(
            [
                'user_id' => $user->id,
                'tutorial_key' => $tutorialKey
            ],
            [
                'completed' => true,
                'completed_at' => now()
            ]
        );

        return response()->json(['success' => true]);
    }

    /**
     * Reset all tutorial progress
     */
    public function resetProgress(Request $request)
    {
        $user = Auth::user();
        
        UserTutorialProgress::where('user_id', $user->id)->delete();
        
        return response()->json(['success' => true]);
    }

    /**
     * Get tutorial data structure
     */
    private function getTutorialData()
    {
        return [
            ['key' => 'full-guide', 'title' => 'CustomerNearMe Guideline', 'youtube_id' => self::VIDEO_ID],
        ];
    }

    /**
     * Update tutorial with YouTube video ID
     */
    public function updateTutorial(Request $request, $tutorialKey)
    {
        $request->validate([
            'youtube_id' => 'required|string'
        ]);

        // This could be stored in database or config file
        // For now, you'd need to manually update the getTutorialData method
        
        return response()->json(['success' => true]);
    }
}