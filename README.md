# Email Settings Plugin for OJS

**English** | [Türkçe](README_TR.md)

Manage email delivery settings (SMTP, PHP mail, Sendmail) directly from the OJS admin panel — no need to edit `config.inc.php`.

Built for **OJS 3.3.x** by [OJS Services](https://ojs-services.com)

---

## Features

- **Per-journal SMTP configuration** — Each journal can have its own mail settings
- **Service presets** — Quick setup for Gmail, Yandex, Office 365 and more
- **Test email** — Verify your settings work before going live
- **Mail statistics** — Track emails sent today, last 7 days and last 30 days
- **Native backend integration** — The settings page uses the standard OJS backend layout, plus a quick-access link in the navigation sidebar
- **Role-based access** — Site Admins and Journal Managers by default; configurable per journal (select which manager-level groups may access the settings)
- **SMTP From address handling** — Automatic From/Reply-To rewrite for provider compatibility (Gmail, Yandex, etc.)
- **Email deliverability info** — SPF, DKIM, DMARC recommendations
- **Secure** — CSRF protection, encrypted password storage, input validation
- **Bilingual** — English and Turkish (more languages welcome via PR)
- **No core modifications** — Clean plugin architecture, safe to update OJS

## Requirements

- OJS 3.3.x
- PHP 7.4+ (PHP 8.1 compatible)

## Installation

1. Download the latest release from the [Releases](https://github.com/ojs-services/mailSettings/releases) page
2. Go to your OJS dashboard → **Settings** → **Website** → **Plugins** → **Upload A New Plugin**
3. Upload the `.tar.gz` file
4. Enable the plugin from the Generic Plugins list
5. Click **Settings** on the plugin, or use the **Email Settings** link in the sidebar

## Configuration

### Quick Start with Presets

1. Open the plugin settings
2. Select **Use Custom Mail Settings**
3. Choose a preset (Gmail, Yandex, Office 365, etc.)
4. Enter your email and password
5. Save and send a test email

### Manual SMTP Setup

1. Select **Use Custom Mail Settings**
2. Choose **SMTP (Recommended)** as delivery method
3. Enter your SMTP server, port, encryption and credentials
4. Save and test

### Switching Back to Default

Select **Use OJS Default Configuration** and save. The system will immediately fall back to your `config.inc.php` settings.

## How It Works

The plugin hooks into the OJS mail sending process and takes full control when custom settings are active. It creates its own PHPMailer instance, configures it with your settings, and sends the email directly. When disabled or set to default, OJS behaves exactly as before.

**From address handling:** Many SMTP providers (Gmail, Yandex) reject emails when the From address doesn't match the authenticated account. The plugin automatically rewrites the From address to match your SMTP credentials and preserves the original sender as Reply-To, so replies still go to the right person.

## Known Limitations

- **Scheduled tasks / CLI (multi-journal only):** Emails triggered without an HTTP request context (e.g. review reminders sent by `runScheduledTasks.php` or the Acron plugin) carry no journal context. On a **single-journal** installation the plugin automatically falls back to that journal's custom settings, so everything works. On a **multi-journal** installation the plugin cannot know which journal a CLI-triggered email belongs to, so those emails are sent with the `config.inc.php` defaults — keep a working mail configuration there if you rely on scheduled task emails.
- **Stored password:** If the plugin's key file in the OJS files directory is removed, the saved SMTP password can no longer be read. The settings page shows a warning; simply re-enter the password. Back up your OJS files directory as usual.
- **Texts after reinstalling an older version:** If you downgrade and then reinstall the same newer package, clear the data cache (Administration → Clear Data Caches) if some plugin texts look outdated.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Support

- **Issues:** [GitHub Issues](https://github.com/ojs-services/mailSettings/issues)
- **Consulting:** [ojs-services.com](https://ojs-services.com)
- **Email:** info@ojs-services.com

## Contributing

Contributions are welcome! Feel free to submit issues, feature requests or pull requests. Translation contributions are especially appreciated.

## License

This plugin is licensed under the [GNU General Public License v3.0](LICENSE).

---

Made with ❤️ by [OJS Services](https://ojs-services.com) — Professional OJS hosting, themes, plugins and consulting for academic journals.
