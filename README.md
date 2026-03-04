# SSP Mail Catcher & Viewer

A WordPress plugin that intercepts outgoing emails and displays them in an in-browser inbox — no real emails are ever sent while catching is enabled.

Useful for local development, staging sites, or any environment where you want to inspect outgoing email without configuring a real mail server.

---

## Features

- **Intercepts all `wp_mail()` calls** — returns success to calling code so no "mail failed" errors appear
- **Per-site enable/disable** toggle under Settings → Mail Catcher
- **Admin bar inbox icon** with unread count badge — visible on both frontend and wp-admin pages
- **Slide-in inbox panel** — read emails without leaving the current page
- **HTML email rendering** in a sandboxed `<iframe>` (JavaScript inside the email is disabled)
- **Plain text fallback** — non-HTML bodies display with proper formatting
- **Mark as read**, delete individual emails, or clear all at once
- **Per-site storage** — on a multisite network each site has its own inbox
- **Network activation support** — activate once for the whole network; enable per site as needed

---

## Requirements

- WordPress 5.7 or later
- PHP 7.4 or later

---

## Installation

1. Upload the `ssp-mail-catcher-viewer` folder to `wp-content/plugins/`.
2. Activate the plugin (single site, or network-activate for multisite).
3. Go to **Settings → Mail Catcher** on any site and check **Enable Mail Catcher**.

Once enabled, all emails on that site are captured and no outgoing mail is sent.

---

## Usage

### Reading emails

When catching is enabled, a mail icon appears in the WordPress admin bar. The icon shows a red badge with the count of unread emails. Click it to open the inbox panel.

From the inbox panel you can:
- Click any email to read the full message
- Delete individual emails
- Clear all emails at once

### Disabling catching

Uncheck **Enable Mail Catcher** under Settings → Mail Catcher. Emails will send normally again. Captured emails are not deleted when you disable the plugin — they remain in the database until you clear them.

### Programmatic activation (multisite / demo environments)

You can enable catching on a specific site from another plugin without user interaction:

```php
switch_to_blog( $blog_id );
update_option( 'wmc_enabled', 1 );
restore_current_blog();
```

This is useful when spinning up sandbox or demo sites automatically and you want to ensure no real emails are sent from them.

### Access control

By default the inbox is visible to users with the `manage_options` capability. This can be changed with a filter:

```php
add_filter( 'wmc_capability', function( $cap ) {
    return 'edit_posts'; // example: open to editors
} );
```

---

## How it works

Email interception uses two WordPress filters, both at priority 1 (runs before SMTP plugins or other mail handlers):

| Filter | Purpose |
|--------|---------|
| `wp_mail` | Captures the email data and saves it to the database |
| `pre_wp_mail` | Short-circuits `wp_mail()` — returns `true` so callers see "send succeeded" |

Because `pre_wp_mail` short-circuits before PHPMailer is instantiated, no SMTP connection is ever made.

The inbox table (`{prefix}wmc_emails`) is per-site, so on a multisite network each site's emails are completely separate. On sandbox/demo sites where the entire site is deleted, the table is automatically dropped along with all other site tables.

---

## Changelog

### 1.0.0
- Initial release
- Email interception via `wp_mail` and `pre_wp_mail` filters
- Per-site enable/disable toggle (Settings → Mail Catcher)
- WordPress admin bar icon with unread count badge
- Slide-in inbox panel with list and detail views
- HTML email rendering in sandboxed iframe
- AJAX actions: list, read, delete, clear all
- Multisite support — per-site table, network activation, programmatic enable
