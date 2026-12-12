# Gmail SMTP on Vercel

Credential mail now connects directly to Gmail SMTP with TLS, so it does not depend on PHP `mail()`, a local sendmail binary, or the project Docker entrypoint. It uses port `587` with STARTTLS by default; `465` can be selected for implicit TLS.

## Configure Vercel

In **Project Settings → Environment Variables**, add these for Production (and Preview if you test there):

| Variable | Value |
| --- | --- |
| `EMAIL_PROVIDER` | `gmail` (optional; Gmail is the default) |
| `GMAIL_ADDRESS` | Full Gmail or Google Workspace address used to authenticate |
| `GMAIL_APP_PASSWORD` | Google App Password; do not use your normal account password |
| `GMAIL_FROM_EMAIL` | Optional sender address; defaults to `GMAIL_ADDRESS` and must be an allowed Gmail send-as address. Blank or malformed values fall back to `GMAIL_ADDRESS`. |
| `GMAIL_SMTP_PORT` | Optional; `587` by default, or `465` |

Google requires 2-Step Verification before creating an App Password. Keep the password only in Vercel environment variables, never in source control or chat. Save the variables and redeploy so the deployment receives them.

When editing a staff member, changing the email address sends an account-update notice to the new address. Credentials are sent only if you also enter a new password; the app cannot retrieve the existing password.

## Optional test endpoint

`test_gmail_smtp.php` is disabled for sending by default. To test it temporarily, set `GMAIL_SMTP_TEST_ENABLED=true` and `GMAIL_SMTP_TEST_RECIPIENT` to one address you control, redeploy, then request `test_gmail_smtp.php?test_email=that-address`. The endpoint only sends to the configured recipient; disable testing and remove the recipient variable afterward.

If the test fails, check Vercel function logs for the SMTP error. Authentication failures usually mean the account or App Password is wrong, or Google Workspace disallows SMTP AUTH. Connection timeouts indicate the PHP runtime cannot reach the SMTP host/port; check Vercel networking and try the other supported submission port.