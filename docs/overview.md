# Email Studio

<!-- prettier-ignore-start -->

## What it does

Email Studio manages Capell's transactional email. Packages register the templates they can send; administrators can create site- and locale-specific overrides, brand them with reusable themes, test them, and review tracked delivery activity.

## Your screens

- **Email templates**: the registered template catalogue, with its variables, locale coverage, and current override status.
- **Template variants**: draft and active site/locale overrides, including the subject, preview text, HTML/text bodies, profile, theme, and optional CC/BCC recipients.
- **Template themes**: reusable branded color themes; a default theme can be set per site scope.
- **Sent emails**: a read-only tracking log with recipients, opens, clicks, tracked URLs, and whether a rendered body is still retained.

## What you can do

- Preview a registered template, create a draft override, edit its variant, then explicitly activate it.
- Assign a delivery profile and a branded template theme to a variant.
- Send a test to a chosen address using the template's sample variables.
- Filter the sent-email log by date, opened, clicked, or stored content while investigating delivery.

## Where to find it

Go to **Email Studio** in the admin. Start at **Email templates**, then use **Template variants**, **Template themes**, and **Sent emails** for the related authoring and audit work. The extension's settings surface controls tracking, retained content, and opt-in authentication lifecycle mail.

## Good to know

- Registered templates are supplied by Capell packages; they cannot be created or edited directly from the catalogue. Use **Customize** to create the database override for the current site scope. Without an active override, a renderable registered definition remains the fallback.
- Variants are versioned. Activating a variant retires the previous active variant for the same template, site scope, and locale, and approves the template. Save a draft before activation so a partially edited body is not sent.
- **Send a test** delivers immediately rather than through the normal queue and uses declared sample variables. It still requires a valid email profile and can be suppressed by a site-scoped or global suppression.
- Normal delivery records the rendered subject, HTML/text body, context, recipients, and selected variant before it queues the provider job. The worker re-checks suppression before handoff; failed, partially failed, and uncertain outcomes remain available for support instead of being retried blindly.
- Open and click counts are tracking signals, not proof that the recipient read the message. They are available only when mail tracking is enabled and the recipient's client loads the tracking content or follows a tracked link.
- Email Studio retains sent-email tracking rows for 60 days by default and schedules their purge daily. Rendered Email Studio bodies are pruned separately after 90 days by default, preserving the delivery audit metadata while removing the body content. Keep the application scheduler and mail queue workers running.
- Authentication verification and password-reset replacements are enabled by default. Welcome, verified, login, lockout, and password-reset-success lifecycle messages remain opt-in settings.
- Diagnostics checks template rendering, provider delivery adapters, suppression storage, tracking configuration, retention scheduling, and provider event/reply normalization.

---

For how to use Email Studio, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md), [email-studio-api.md](email-studio-api.md), [email-studio-database.md](email-studio-database.md).

<!-- prettier-ignore-end -->
