<?php

return [
    'default_option' => 'Per routing rule (:label)',
    'routing_auto_option' => 'Automatic (Follow default profile / global SMTP)',
    'user_option' => 'User: :name <:email> · Global SMTP',
    'smtp_custom_short' => 'Custom SMTP',
    'smtp_global_short' => 'Global SMTP',
    'default_badge' => 'Default',
    'stored_badge' => 'Stored encrypted',

    'sections' => [
        'identity' => 'Sender Identity & Linked User',
        'identity_desc' => 'Configure outbound email sender profiles that can be picked manually when sending emails or routed automatically by purpose.',
        'smtp' => 'SMTP Server Configuration',
        'smtp_desc' => 'Inherit the global SMTP server from Settings or configure dedicated encrypted SMTP credentials per profile/user.',
    ],

    'fields' => [
        'name' => 'Sender Profile Name',
        'user' => 'Linked User (Optional)',
        'from_name' => 'Sender Name (From Name)',
        'from_address' => 'Sender Email (From Address)',
        'reply_to_address' => 'Reply-To Address',
        'purposes' => 'Automatic Routing Purposes',
        'is_default' => 'Set as default outbound mail sender',
        'is_default_col' => 'Default',
        'use_custom_smtp' => 'Use dedicated custom SMTP server for this profile',
        'smtp_mode' => 'SMTP Source',
        'recipient_email' => 'Recipient email',
    ],

    'placeholders' => [
        'name' => 'e.g. Sales Team, Finance Billing, or Staff Member',
    ],

    'helpers' => [
        'user' => 'When this user is chosen as sender, this profile is used automatically. Picking a user pre-fills empty fields.',
        'reply_to' => 'Optional. Replies from recipients will be directed to this address.',
        'purposes' => 'Select automated email categories that should automatically use this sender profile when no explicit sender is picked.',
        'is_default' => 'When enabled, this profile becomes the default sender for outbound emails that do not select a specific profile.',
        'use_custom_smtp' => 'Leave off to send through the global SMTP server in Settings → Email while using this profile\'s From/Reply-To identity.',
        'smtp_password_stored' => 'SMTP password is stored encrypted. Leave blank to keep the existing password.',
        'select_sender' => 'Choose which mail sender profile or staff user sends this email. Delivery is processed via the Email Queue.',
        'locked_by_routing' => 'Locked by Settings → Email routing rules: this email type must use its designated sender account.',
    ],

    'routing_help' => [
        'general' => 'Used for SMTP test emails and general manual queued emails.',
        'contact_reply' => 'Used when replying to visitors from Contact Messages.',
        'client_project' => 'Used for client project estimation, progress, comment, revision, and review emails.',
        'billing' => 'Used for invoices, due reminders, payment verification, and receipts.',
        'invitation' => 'Used when sending or resending Buyer Portal activation invitations.',
        'verification' => 'Used for account email verification OTP codes and confirmation links.',
        'error_alert' => 'Used for automated Critical / Emergency system error alert emails.',
    ],

    'purposes' => [
        'general' => 'General & Test Emails',
        'contact_reply' => 'Contact Message Replies',
        'client_project' => 'Client Project Notifications',
        'billing' => 'Invoices & Billing',
        'invitation' => 'Buyer Portal Invitations',
        'verification' => 'Account Verification & OTP',
        'error_alert' => 'System Error Alerts',
    ],

    'actions' => [
        'send_test' => 'Send test email via queue',
        'add_sender' => 'Add Sender',
        'manage_senders' => 'Manage Senders',
        'manage_senders_count' => 'Manage (:count)',
    ],

    'modals' => [
        'test_heading' => 'Send Test Email — :name',
        'test_desc' => 'The test email will be queued in the Email Queue and delivered using this sender profile.',
        'create_heading' => 'Add Mail Sender Profile',
        'create_desc' => 'Create an additional sender name & email (optionally linked to a User with global or dedicated SMTP), then assign it immediately in Email Sender Mapping.',
    ],

    'notices' => [
        'test_queued_body' => 'Job queued (:code) and waiting for the queue worker to process.',
        'sender_added' => 'Mail sender profile added and ready to select in Mapping.',
    ],
];
