# Email Studio Docs

Email Studio gives Capell a transactional email centre for reusable templates, delivery profiles, send audit trails, suppressions, and provider-webhook event ingestion. Inbound-reply normalizers and storage are available for provider integrations, but this package does not expose an inbound-reply ingestion route.

Start at the [package README](../README.md) when deciding whether to install this package. Use the docs below for setup, extension, debugging, and verification details.

## Guides

| Doc                                                   | Use it for                                                                         |
| ----------------------------------------------------- | ---------------------------------------------------------------------------------- |
| [Admin Guide](admin-guide.md)                         | Manage transactional templates, delivery profiles, and email history.              |
| [Email Studio Api](email-studio-api.md)               | HTTP/API contracts, payloads, and integration behavior.                            |
| [Email Studio Database](email-studio-database.md)     | Tables, migrations, model ownership, and persistence behavior.                     |
| [Overview](overview.md)                               | Package boundary, runtime surfaces, install notes, and first troubleshooting path. |
| [Templates And Providers](templates-and-providers.md) | Focused package workflow, setup, troubleshooting, or implementation details.       |

## Next

| Related doc                                             | Why                                                   |
| ------------------------------------------------------- | ----------------------------------------------------- |
| [Repository package docs](../../../docs/README.md)      | Cross-package workflow index and install-order notes. |
| [Newsletter](../../newsletter/docs/overview.md)         | Neighboring package in the same Capell workflow.      |
| [Public Actions](../../public-actions/docs/overview.md) | Neighboring package in the same Capell workflow.      |
