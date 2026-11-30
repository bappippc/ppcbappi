# GrowthUper CRM

A CRM for a tracking/analytics agency: Fiverr/Upwork orders, clients, team, chat and meetings in one place. Plain PHP 8 + SQLite (or MySQL), no build step, runs on Hostinger shared hosting.

## Features

- **Orders / Projects**: replaces the Google Sheet. Work-by (team), client, price, order URL, note, description, website/admin URL, services checklist (GTM, GA4, Google Ads, Meta BM…) with links and IDs, backup/report links, deadline, monthly retainers. Table and drag-and-drop board views, filters, CSV export.
- **Clients**: profile, lifetime value, orders, notes timeline, files, the client's local time, and a client portal login.
- **Leads pipeline**: kanban board (New → Contacted → Proposal → Negotiation → Won/Lost), follow-up dates, one-click "Won → create client + order".
- **Tasks**: my/created/everyone views, due dates, priorities, linked to orders.
- **Messages**: team #General, groups, direct messages, one thread per order, and a client chat that the client sees in the portal. File attachments. One-click video call (Jitsi link posted in chat).
- **Meetings**: schedule with client/order/team, auto video link (or paste Meet/Zoom), Google Calendar and .ics, invitations, meeting notes.
- **Credential Vault**: logins encrypted with libsodium. Admins/managers and people assigned to a client can reveal them, and every reveal is logged.
- **Client portal**: clients see project progress, chat, join meetings, upload files, and share access securely, which moves "Waiting for Access" orders to "In Progress".
- **Payments & reports**: payments per order, dues, monthly booked vs received, net after Fiverr/Upwork fees, team performance, services sold, top clients, repeat-client rate.
- **Import**: upload the Google Sheet as CSV. Columns are matched automatically, merged-cell rows are joined, and passwords go into the vault.
- **Admin**: team roles (Admin / Manager / Team member / Client), settings, activity log, database backup.

## Install (Hostinger)

1. Deploy this repository into the site folder (e.g. `public_html/crm/new`).
2. Open the URL. The installer creates `storage/setup_code.txt`. Open that file in **hPanel → File Manager** and copy the code.
3. Enter the code, your company name and admin account. SQLite needs no database setup.
4. Then add your team under **Team & Access** and import your sheet under **Import / Export**.

`storage/config.php` holds the vault encryption key. Back it up: without it, saved passwords cannot be decrypted. The `app/` and `storage/` folders are blocked from the web by `.htaccess`.

## Local development

```bash
php -S 127.0.0.1:8099
```
