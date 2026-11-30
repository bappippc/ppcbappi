<?php
// Fixed option lists used across the CRM. Labels + colours.

const ORDER_STATUSES = [
    'new'            => ['New', '#64748b'],
    'in_progress'    => ['In Progress', '#2563eb'],
    'waiting_access' => ['Waiting for Access', '#d97706'],
    'review'         => ['In Review', '#7c3aed'],
    'delivered'      => ['Delivered', '#0891b2'],
    'revision'       => ['Revision', '#db2777'],
    'completed'      => ['Completed', '#16a34a'],
    'cancelled'      => ['Cancelled', '#dc2626'],
];
const CLOSED_STATUSES = ['completed', 'cancelled'];

const LEAD_STAGES = [
    'new'         => ['New Lead', '#64748b'],
    'contacted'   => ['Contacted', '#2563eb'],
    'proposal'    => ['Proposal Sent', '#7c3aed'],
    'negotiation' => ['Negotiation', '#d97706'],
    'won'         => ['Won', '#16a34a'],
    'lost'        => ['Lost', '#dc2626'],
];

const PLATFORMS = ['Fiverr', 'Upwork', 'Direct', 'WhatsApp', 'Referral', 'LinkedIn', 'Website', 'Other'];

const DEFAULT_SERVICES = [
    'GTM', 'GA4', 'Google Ads', 'Meta Pixel / CAPI', 'Meta BM', 'Server-side GTM', 'Clarity',
    'Merchant Center', 'Shopify', 'Klaviyo', 'Bing Ads', 'TikTok', 'LinkedIn Insight',
    'Looker Studio', 'Audit', 'Call Tracking',
];

const SERVICE_STATUSES = [
    'todo'        => ['To do', '#64748b'],
    'in_progress' => ['Working', '#2563eb'],
    'blocked'     => ['Need access', '#d97706'],
    'done'        => ['Done', '#16a34a'],
];

const TASK_STATUSES = [
    'todo'        => ['To do', '#64748b'],
    'in_progress' => ['In Progress', '#2563eb'],
    'done'        => ['Done', '#16a34a'],
];

const PRIORITIES = [
    'low'    => ['Low', '#94a3b8'],
    'normal' => ['Normal', '#2563eb'],
    'high'   => ['High', '#d97706'],
    'urgent' => ['Urgent', '#dc2626'],
];

const PAYMENT_METHODS = ['Fiverr', 'Upwork', 'Bank Transfer', 'bKash', 'Nagad', 'PayPal', 'Wise', 'Payoneer', 'Stripe', 'Cash', 'Other'];

const CREDENTIAL_TYPES = [
    'website'    => 'Website / CMS admin',
    'gtm'        => 'Google Tag Manager',
    'ga4'        => 'Google Analytics',
    'google_ads' => 'Google Ads',
    'meta'       => 'Meta / Facebook',
    'shopify'    => 'Shopify',
    'hosting'    => 'Hosting / cPanel',
    'email'      => 'Email account',
    'other'      => 'Other',
];

const ROLES = [
    'admin'   => 'Admin',
    'manager' => 'Manager',
    'member'  => 'Team member',
    'client'  => 'Client (portal)',
];

const MEETING_TYPES = [
    'jitsi'       => 'Built-in video call (Jitsi)',
    'google_meet' => 'Google Meet',
    'zoom'        => 'Zoom',
    'whatsapp'    => 'WhatsApp call',
    'phone'       => 'Phone call',
    'in_person'   => 'In person',
];

const MEETING_STATUSES = [
    'scheduled' => ['Scheduled', '#2563eb'],
    'done'      => ['Done', '#16a34a'],
    'cancelled' => ['Cancelled', '#dc2626'],
];

const LINK_LABELS = ['Backup File', 'Report', 'Audit Report', 'Final Report', 'Proposal', 'Drive Folder', 'Documentation', 'Other'];

const CURRENCIES = ['USD', 'BDT', 'EUR', 'GBP', 'AUD', 'CAD'];

const CLIENT_STATUSES = [
    'active'   => ['Active', '#16a34a'],
    'vip'      => ['VIP', '#7c3aed'],
    'inactive' => ['Inactive', '#94a3b8'],
];

// Pages a client (portal user) is allowed to open.
const CLIENT_PAGES = ['portal', 'messages', 'meetings', 'files', 'profile', 'logout', 'api', 'notifications'];
