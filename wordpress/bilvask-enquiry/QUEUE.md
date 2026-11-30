# Background email queue - local only

Version 1.1.0 stores validated enquiries in private WordPress records before returning success. SMTP runs in a separate WP-Cron job targeted for 10 seconds later. A five-minute sweep recovers missed events. Low traffic delays WP-Cron; configure and verify a reliable Simply.com cron trigger before production. No hosting configuration changed.

Admin and customer messages have independent pending/accepted/failed states. Only pending messages retry: three attempts maximum, with five- and fifteen-minute backoff. accepted means wp_mail accepted the message, not confirmed inbox delivery. Existing mail templates and price preview are unchanged.

Atomic locks prevent concurrent processing. A killed worker leaves its lock for manual review to avoid duplicate sending; there is no automatic reset/resend control. A crash between SMTP acceptance and status persistence cannot provide exactly-once delivery. Administrators can view states/locks under Tools / Bilvask teldupostar. Failed jobs raise an admin notice.

Customer data is now stored in private queue records. Retention/cleanup must be agreed before deployment; no automatic deletion was added. Include storage in privacy documentation. Plugin deactivation stops processing but preserves records.

Required staging checks: slow/failing SMTP; independent recipient retries; concurrency; missed cron recovery; worker crash and locked jobs; customer wording; unchanged price preview. PHP is unavailable locally: PHP lint, runtime behavior and actual delivery are not verified. No deployment or test emails performed.
