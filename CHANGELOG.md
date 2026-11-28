# Email Settings Plugin (mailSettings) - Changelog

All versions below are for the **OJS 3.3** line (`ojs3.3`).

## 1.4.8.0 (2026-11-28) · ojs3.3

### Fixed - Texts and languages
In a language without a translation, the plugin's texts appear in English instead of raw keys.
Updated texts appear right after an upgrade.

### Changed - Settings page
Saving and sending a test email accept only form submissions from the settings page.
Example values in the form fields are translatable. Animations respect the "reduce motion" setting.

### Fixed - PostgreSQL
Mail statistics are counted correctly on PostgreSQL databases.

## 1.4.7.0 (2026-10-08) · ojs3.3

### Added - Turkish README
`README_TR.md` added; the English and Turkish READMEs link to each other.

## 1.4.6.0 (2026-09-30) · ojs3.3

### Changed - Project links
Project links point to the renamed repository.

## 1.4.5.0 (2026-09-30) · ojs3.3

### Changed - Documentation and messages
Clearer settings-page messages; the changelog now lives in this file.

## 1.4.4.0 (2026-09-30) · ojs3.3

### Fixed - Settings page after updates
The settings page always loads its latest files after an update.

### Fixed - Buttons
"Save" and "Send Test Email" always recover and show a clear message if something goes wrong.

### Changed - Journal name in emails
Test emails and sender names use the journal name when no site title is set.

## 1.4.3.0 (2026-09-30) · ojs3.3

Not released on its own; included in 1.4.4.0.

### Security - Stored SMTP password
Improved protection for the stored SMTP password. Existing passwords are upgraded automatically.

### Added - Warnings and delivery status
The settings page warns if a saved password needs to be re-entered, and shows the last successful
send and the last error.

## 1.4.2.0 (2026-07-19) · ojs3.3

### Changed - Menu entry
"Email Settings" is a standard entry in the OJS backend menu.

## 1.4.1.0 (2026-07-19) · ojs3.3

### Fixed - Menu entry
The menu entry appears on every backend page and is readable when active.

## 1.4.0.0 (2026-07-14) · ojs3.3

Not released on its own; included in 1.4.1.0.

- Settings page uses the standard OJS backend layout.
- Choose which manager-level user groups may manage mail settings.
- Scheduled-task emails use the custom settings on single-journal installations.
- More reliable mail statistics.
- Full English/Turkish localization.
- PHP 8.1 compatibility, accessibility and performance improvements.

## 1.3.3.0 (2026-07-12) · ojs3.3

### Fixed - DMARC display name
The "DMARC Display Name Format" setting is applied to outgoing emails.

## 1.3.2.0 (2026-02-26) · ojs3.3

### Changed - Shared sidebar
The settings page sidebar also lists other installed OJS Services plugins.

## 1.3.1.0 (2026-02-03) · ojs3.3

### Fixed - Save button
The Save button is visible in both "Default" and "Custom" modes.

## 1.3.0.0 (2026-02-02) · ojs3.3

First public release.

- Mail statistics (today / 7 days / 30 days).
- Sidebar link for quick access.
- Role-based access.
- Email deliverability recommendations (SPF / DKIM / DMARC).

## 1.2.0.0 (date not recorded; before 2026-02-02) · ojs3.3

- Per-journal custom mail settings: SMTP, PHP mail, Sendmail.
- Service presets (Gmail, Yandex, Office 365).
- Test email.
- CSRF protection, encrypted password storage.
- English and Turkish.
