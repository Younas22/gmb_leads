<?php

/*
 * Paid add-ons sold on top of every paid package (not the free trial).
 *
 * - price: per month, in the same currency as package prices. A yearly package pays price x 12.
 * - features: the package_features values the add-on switches on while it is active.
 *   Limits marked /month reset every month, also on yearly plans.
 * - groups: PlanFeatureCatalog group the add-on belongs to (pricing tables, "coming soon" badges).
 *
 * Turn every add-on off with ADDONS_ENABLED=false (pricing then looks as it did before).
 */
return [
    'enabled' => env('ADDONS_ENABLED', true),

    'items' => [
        'ai' => [
            'name' => 'AI Outreach',
            'group' => 'ai',
            'price' => 4,
            'summary' => 'AI website analysis, AI email drafts and AI offers',
            'features' => [
                'ai_sales_profile_enabled' => '1',
                'ai_audits_monthly' => '200',
                'ai_email_drafts_monthly' => '200',
                'ai_offers_monthly' => '10',
            ],
            'lines' => [
                ['AI Website Analyses', '200/month'],
                ['AI Email Drafts', '200/month'],
                ['AI Offer Builder', '10/month'],
                ['AI Sales Profile', null],
            ],
        ],
        'email' => [
            'name' => 'Email sending & tracking',
            'group' => 'email',
            'price' => 3,
            'summary' => 'Send from your Gmail, with click tracking, analytics and follow-ups',
            'features' => [
                'gmail_sending_enabled' => '1',
                'email_sends_daily' => '100',
                'email_tracking_enabled' => '1',
                'email_analytics_enabled' => '1',
                'email_followups_enabled' => '1',
            ],
            'lines' => [
                ['Send from Gmail', '100/day'],
                ['Link Click Tracking', null],
                ['Email Analytics', null],
                ['Follow-up Reminders', null],
            ],
        ],
        'resend' => [
            'name' => 'Resend & campaigns',
            'group' => 'resend',
            'price' => 3,
            'summary' => 'Send from your business email (Resend) and run email campaigns',
            'features' => [
                'resend_connection_enabled' => '1',
                'resend_single_sending_enabled' => '1',
                'resend_campaigns_enabled' => '1',
                'resend_emails_daily' => '50',
                'resend_emails_monthly' => '2000',
                'resend_contacts_limit' => '2000',
                'resend_campaigns_monthly' => '10',
            ],
            'lines' => [
                ['Send from Business Email', '50/day'],
                ['Business Emails per Month', '2,000/month'],
                ['Email Campaigns', '10/month'],
                ['Opted-in Contacts', '2,000'],
            ],
        ],
    ],
];
