# QuickBooks Whisperer (Automation #3)

**Status:** Plan + checklist (requires QuickBooks API access).

## What it does
- Reconciles invoices
- Sends reminders
- Posts daily summaries to Slack/Email

## Requirements
- QuickBooks API credentials
- Slack webhook or email channel

## Implementation plan
1. Create a QuickBooks app + OAuth credentials.
2. Store tokens in vault.
3. Schedule daily summary cron (9 AM local).
4. Add overdue reminder workflow (weekly).

**No external actions will run until credentials are provided.**
