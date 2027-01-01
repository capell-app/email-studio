# Using Email Studio

This guide is for editors who brand the emails customers receive and owners deciding what to change. Every step uses the labels you see on screen. Everything lives under the **Email Studio** group in the admin menu.

## Using Email Studio (editor how-to)

### How to edit and brand a template

1. Go to **Email Studio > Email Templates** and find the email you want (for example the welcome email).
2. Use **Customise**. A new draft opens: it starts from the version people receive now, or from the package default when there is none.
3. You find the draft again under **Email Studio > Template Variants**. A version that is or was live is not changed there; open it and use **New draft from this version**.
4. Edit the draft's subject, preview text, recipients, content, and selected email theme. Save the draft.
5. Use **Preview draft** and **Send draft test** from the saved draft. These actions inspect that selected saved version, using its locale, sample variables, theme and delivery profile. Save any further edits before testing again.
6. Use **Activate** explicitly when the tested draft is ready to become the version customers receive. Until then, ordinary sends keep using the active version or static default. A password or verification email cannot be activated without its link, `{{ action_url }}`.

The list shows each template's **Package**, **Coverage**, and **Status**, so you can see at a glance which emails are still on the **Static default** and which you have customised.

![An admin reviews package-provided templates and starts customisation from a static default.](screenshots/email-templates-index.png)

### How to brand all your emails at once

1. Go to **Email Studio > Email Themes**.
2. Open the theme you want to edit, or add a site theme for your brand.
3. Set the shared branding tokens, such as **Logo URL**, **Header background**, **Button background**, and **Button text**.
4. Use **Make default** on the theme you want themed templates to use.
5. Save. Templates that use the theme pick up your branding without editing each one.

![An admin edits the branding tokens used by themed transactional email templates.](screenshots/email-template-themes.png)

### How to preview a template

1. From **Email Templates**, use **Preview live template** to inspect the active version or static default.
2. To inspect an unpublished version, open its saved draft in **Template Variants** and use **Preview draft**. The live preview does not select drafts.
3. If the preview flags unresolved variables, fill in the missing details before sending.

### How to send a test

1. From the template list, use **Send test** for the live version. From a saved draft, use **Send draft test** for that selected draft.
2. Enter the **Test recipient** address (your own). Test sends go only to that address; template CC/BCC defaults are excluded. Ordinary sends retain their configured copies.
3. Read the result: provider acceptance, partial acceptance, failure, suppression or an uncertain/pending outcome. Provider acceptance does not confirm inbox delivery. Feedback gives safe guidance; authorised users can open the associated **Delivery messages** record.
4. Check the test inbox and spam folder, then confirm the content, links, and branding before activation. Do not bypass suppressions or retry an uncertain delivery before reconciliation.

### How to investigate a missing email

1. Start at **Email Studio > Delivery messages**, the Email Studio message log. Use **Recipient email** to find the address, then narrow by **Status** and the relevant time. Open the matching record and check **Queued at**, **Sent at**, **Failed at** and **Failure reason**.
2. Choose the next step from the recorded state:

| State                        | Safe next step                                                                                                                                                                                                                  |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Requested, Queued or Sending | Ask an authorised administrator to check the queue worker and provider processing. Do not create a duplicate while an attempt is in progress.                                                                                   |
| Failed                       | Check the failure reason and provider diagnostics with an authorised administrator. Correct the configuration or recipient issue before considering a new attempt. Suppressed recipients must be reviewed rather than bypassed. |
| Partially failed             | Some recipients were accepted and others failed or were suppressed. Ask an authorised administrator to reconcile recipient outcomes before any selective retry; do not resend to everyone.                                      |
| Delivery uncertain           | The provider may already have accepted the message. Ask an authorised administrator to reconcile the existing attempt with the provider before any retry, to avoid duplicates.                                                  |
| Sent                         | The provider accepted the message; this does not prove inbox delivery. Confirm the address, check spam and provider delivery/bounce information before considering another send. Zero opens alone is not a delivery failure.    |

3. Then use **Email Studio > Sent emails**, which only global administrators can open, for stored content and engagement history where available, matching recipient, subject and time. Mail Tracker coverage depends on the host mail configuration: sends outside the tracked Laravel mail transport may have no matching row. Content storage and tracking settings also affect the evidence available.
4. An open or click signal does not establish inbox delivery, and absent engagement does not prove failure. Escalate provider reconciliation to an authorised administrator if your role cannot inspect delivery records or diagnostics.

### How to review sent emails

1. Go to **Email Studio > Sent emails**.
2. Each row shows the **Subject**, **Sender**, **Recipient**, and whether the message has **Opens** and **Clicks**.
3. Use the filters to narrow by **Sent date**, or to show only those that were **Opened** or **Clicked**.
4. Use this for engagement history and stored snapshots. Start missing-email investigations at **Delivery messages** as described above.

![A support user reviews sent transactional emails and delivery engagement signals in the Capell admin.](screenshots/sent-emails-index.png)

### How to inspect a single sent email

1. From **Email Studio > Sent emails**, open the message you want.
2. Read the **Message overview** for the basics, and the **Headers** section for delivery details.
3. Check **Tracked URL clicks** to see which links the recipient followed.
4. If content storage is on, use the **Stored HTML preview** to see exactly what was sent. This snapshot does not change.

![A support user opens an immutable sent email snapshot to inspect metadata, headers, tracked URLs, and stored HTML output.](screenshots/sent-email-view.png)

## Rolling out Email Studio (for owners)

### Turn on first

- Branding the core templates. Edit the everyday emails (welcome, password reset) and test them before relying on them.

### Add when needed

| Need                          | Enable                                       |
| ----------------------------- | -------------------------------------------- |
| Record open signals           | **Track opens** in Email Studio settings     |
| See which links were followed | **Track clicks** in Email Studio settings    |
| Inspect exactly what was sent | **Store rendered email content** in settings |
| Apply one brand across emails | An email theme, set with **Make default**    |

### Don't enable yet

- Don't change a template customers depend on without a test send first. These emails are transactional.

### Who does what

| Role       | First useful screen                                        |
| ---------- | ---------------------------------------------------------- |
| Editor     | **Email Studio > Email Templates**: edit and brand         |
| Site owner | **Email Studio > Delivery messages**: investigate delivery |

## Troubleshooting

| What you see                           | What it means                                                   | What to do                                                                                                        |
| -------------------------------------- | --------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| A customer says an email didn't arrive | It may be queued, failed, uncertain or accepted by the provider | Start at **Delivery messages**, filter by **Recipient email**, and follow the state-specific steps above          |
| The email looks unbranded              | The template wasn't saved, or the wrong one was edited          | Re-open the correct template, apply branding, and save                                                            |
| A test email looks broken              | A content or link issue in the template                         | Fix it, **Preview** again, and re-test before going live                                                          |
| **Opens** show as zero                 | There is no recorded open; tracking may be off or blocked       | Check tracking settings; use **Delivery messages** for delivery state, rather than treating zero opens as failure |
| **Clicks** show as zero                | Click tracking is off, or no link was followed                  | Confirm **Track clicks** is on in Email Studio settings                                                           |
| The stored HTML preview is empty       | Email content storage is off                                    | Turn on **Store rendered email content** in settings                                                              |
| A preview shows leftover variables     | The template still has unresolved placeholders                  | Fill in the missing details, then **Preview** again                                                               |

## Manage suppressions

Select the site in the admin site switcher, then open **Email Studio > Suppressions**. The list shows active and released suppressions for that site.

A welcome or sign-in email is sent for all sites, so when one bounces the address is blocked on every site. To see and release those blocks, choose all sites in the site switcher. This needs an administrator who looks after every site.

Use **Suppress address** to block an address on the selected site, with an optional note. Adding a previously released manual suppression activates it again.

Use **Release suppression** after confirming that the recipient can receive email. The record stays in the list with its release time. Other active suppressions for the address, such as one for every site, still prevent delivery.

Administrators need suppression view permission to open the screen, create permission to add an address and update permission to release a suppression. A site must be selected before you can add an address.

## Set up delivery

Email Studio sends account emails (welcome, sign-in, lockout and similar) and test sends through a delivery profile. Without a default profile for all sites, those sends fail and nothing is delivered. Installing the package with `php artisan capell-email-studio:install` creates one that uses your application's mailer and the sender address from `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. If that address is still the Laravel placeholder, the command creates nothing and says so; set a real sender address and run it again, or create the profile yourself under **Email Studio > Delivery profiles**. `php artisan capell:doctor` reports a failed check, "A default delivery profile exists for all sites", until one exists. The command never replaces a profile you already have.

## Password reset and verification emails

Password reset and verification emails use your Email Studio templates, but they are ordinary Laravel notifications. They are sent by your application's default mailer, not through a delivery profile, so they do not use the profile's provider, are not queued by Email Studio, are not checked against suppressions and are not listed under **Delivery messages**. The links in these emails, and in invitations and sign-in links, are never tracked or stored. To get provider-level delivery records for them, point your application's default mailer at the same provider. Welcome, verified, sign-in, lockout and password-reset-success emails are different: they are off by default, and when you turn them on they go through the default delivery profile and the suppression checks.

The link opens the page of the panel the person asked from. When your application sends the email itself, the link opens your application's own page if it has one (the routes `password.reset` and `verification.verify`), and the main panel's page if it does not.

If a template cannot be built, for example because it uses a variable that no longer exists, the person still gets Laravel's plain version with a working link. Everyone in the **Account emails** notification group, which is every super admin unless you change it, sees the reason in the notification bell, at most once a day for each kind of email. They are told in the same way when an email could not be sent at all.
