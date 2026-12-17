# Company dashboards, monthly billing and HRMS imports

## Access

Use **Admin → Client Users** to create accounts. Reuse the exact existing company name when adding a colleague.

| Account | Visible cases | Billing | Candidate import |
| --- | --- | --- | --- |
| Portal admin | Every company and unassigned cases | Create invoices, record receipts and see totals | Review created cases in All Cases |
| Company admin (`organization`) | All cases in the assigned company | Read that company's invoices and payments | CSV and API key management for that company |
| Individual (`individual`) | Cases they created within their assigned company | None | Single case creation only |

**View details** shows every check. A completed check can have a discrepancy or an amber result. Read the result alongside the completion count.

## Monthly Billing

1. Select a month and choose **View month**.
2. As portal admin, open **Create monthly invoice**, choose the company and enter its agreed total in INR. There is one invoice per company per month.
3. Use **Add payment** on that invoice for each receipt. Enter the actual date received. The portal tracks payments entered by the admin and does not charge the client.

The balance follows the invoice month. The receipts total follows the payment date. For example, a ₹1,000 November invoice paid ₹300 in December shows ₹700 still due on the November invoice and ₹300 received in December. Use November to record another payment on that invoice.

## Selected candidates

In **Client → HRMS Integration**, download the CSV template. Save a UTF-8 file with up to 100 rows. Keep each application ID stable across uploads. Only `external_id` and `name` are required. The preview expires after 15 minutes. Select up to 25 candidates and 20 checks per import. The selected checks apply to all selected candidates.

For automatic imports, configure the HR system or its integration service to send the selected records to the HTTPS **Import URL** shown in the company portal. Generate a company key and store it in the sending service's secret store. Rotating or revoking the key stops the old connection.

```http
POST /api/hrms/candidates
Authorization: Bearer <company-key>
Content-Type: application/json
Accept: application/json

{
  "candidates": [
    {
      "external_id": "app-735",
      "name": "Example Candidate",
      "email": "candidate@example.test",
      "phone": "9000000000",
      "designation": "Analyst",
      "checks": ["pan_card", "address_verification"]
    }
  ]
}
```

Use active check codes listed in the portal. Send at most 25 candidates per request and 20 checks per candidate. The API allows 30 requests per minute per IP. The company comes from the key. Invalid batches return HTTP 422 without creating cases. The JSON response contains a `results` list with `external_id`, `case_id` and `status`.

| Status | Meaning |
| --- | --- |
| `created` | A new pending case is ready for review. Use the case page to send an upload request. |
| `already_imported` | The application already has a case. Retrying preserves its existing data. |
| `case_removed` | The previous case was deleted. Retrying preserves the deletion. |

CSV and API imports share the same duplicate check within the company. Use a new application ID for a genuinely new verification.

## Release

Back up the active database and private documents. Confirm the target database and review pending migrations with `php artisan migrate:status`. Deploy the application and matching Vite build, then apply the billing and HRMS migration before reopening the portal.

```sh
php artisan migrate --force --path=database/migrations/2026_12_17_130000_create_monthly_billing_and_hrms_tables.php
```

Refresh any cached routes and views during release. Include `monthly_invoices`, `invoice_payments`, `hrms_imports` and the new organization key hash in database backups. Test a company login, a second company, an individual and a portal admin in staging. Run `php artisan test --filter=CompanyWorkspaceTest` with an isolated testing database.
