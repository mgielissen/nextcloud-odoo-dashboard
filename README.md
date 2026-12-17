# Odoo Dashboard for Nextcloud

See your Odoo data at a glance, right inside Nextcloud: sales, CRM pipeline,
invoices, activities, calendar, projects, timesheets, purchasing, inventory
and helpdesk.

![Odoo Dashboard for Nextcloud](screenshots/dashboard.png)

## Features

- **Personal connection** (like Nextcloud Mail): every user connects their own
  Odoo server with their own account and API key — users on the same Nextcloud
  can point to different Odoo servers, or none at all.
- **Panel gallery** with 14 ready-made presets (activities, discussions/inbox,
  contacts, CRM pipeline, leads, sales, invoices, company invoices, purchasing,
  deliveries & receipts, calendar, projects & tasks, timesheets, helpdesk).
- **Smart availability**: a panel is only offered when the Odoo module is
  installed *and* your account actually has access — no error cards, ever.
- **Custom panels** (advanced): build your own panel on any Odoo model with
  filters, display fields, sorting and totals.
- **Drag & drop** layout per user, uniform card heights with scrolling lists.
- **Home dashboard widgets** for activities, pipeline, invoices and calendar.
- Translations: English, Dutch, French, German.

## Compatibility

| | |
|---|---|
| Nextcloud | 32 – 35 |
| Odoo | 18.0 and 19.0 Community Edition (Enterprise should work, untested) |

## Installation

1. Copy this folder to `custom_apps/odoo_dashboard` on your Nextcloud server.
2. Build the frontend (only when installing from source):
   `npm ci && npm run build`
3. Enable the app: `occ app:enable odoo_dashboard`

## Configuration

Open **Personal settings → Odoo Dashboard** and enter your Odoo server URL,
database name, login and API key (create one in Odoo under *Preferences →
Account Security → New API Key*), then press **Test connection** and **Save**.

The API key is stored encrypted. All data is fetched server-side through the
official Odoo external API (JSON-RPC); your credentials never leave Nextcloud.

## License

[AGPL-3.0-or-later](LICENSE) · © 2026 [Openworx](mailto:info@openworx.nl)
