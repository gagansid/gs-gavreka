<?php

return [
    'privacy_title' => 'Security verification',
    'privacy' => 'When enabled, Cloudflare Turnstile processes technical browser and network information to distinguish visitors from bots on protected forms. The application does not send message contents or passwords to this verification service.',
    'title' => 'Cloudflare Turnstile',
    'description' => 'Bot protection for admin login and the contact form. Use the Site Key and Secret Key from a Turnstile widget in your Cloudflare account. No Client ID or API Token is required.',
    'login' => 'Enable on admin login',
    'contact' => 'Enable on contact form',
    'site_help' => 'Public widget key; both forms share the same key pair.',
    'secret_help' => 'Stored encrypted. Leave blank to keep the saved key.',
    'hostnames' => 'Allowed hostnames',
    'hostnames_help' => 'Separate with new lines or commas, without https://, ports, paths, or wildcards. Example: gavreka.com, www.gavreka.com. Register the same hostnames in Cloudflare.',
    'invalid_hostname' => 'Enter valid hostnames without protocols, ports, paths, or wildcards.',
    'configuration_required' => 'Complete the Site Key, Secret Key, and hostnames before enabling Turnstile.',
    'failed' => 'Security verification failed. Complete a fresh verification, then submit again.',
    'loading' => 'Loading security verification…',
    'unavailable' => 'Verification could not load. Check your connection or content blocker, then try again.',
    'expired' => 'Verification expired. Please verify again.',
    'verified' => 'Security verification complete.',
    'retry' => 'Retry verification',
    'no_script' => 'Enable JavaScript to complete security verification.',
];
