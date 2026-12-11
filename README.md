# NGCA Document Generator

A WordPress plugin that turns two monthly Excel workbooks into owner statements, invoices and an owner payment report for every apartment, then hands them to staff as a single ZIP download.

- **Plugin name:** Nell Gwynn Document Generator
- **Version:** 0.3.0
- **Requires:** PHP 8.3+, the PHP `zip` extension, WordPress

## How it works

1. A staff member signs in and opens the page that contains the `[ngca_generator]` shortcode.
2. They pick the statement month and year and upload two `.xlsx` files (10 MB max each):
   - **Apartment List**: the master list of apartments and owner details.
   - **Bookings & Invoices**: income, invoices, future bookings and carried-forward balances.
3. The plugin reads both workbooks, matches every transaction to an apartment and calculates the totals.
4. The browser then generates the PDFs one apartment at a time over AJAX and shows progress, so a large batch does not hit a PHP timeout.
5. When the batch finishes, staff download `NGCA-Statements-and-Invoices-<Month>-<Year>.zip`. It contains:
   - `<Apt> Statement <Month> <Year>.pdf` for each apartment
   - `<Apt> Invoice <Month> <Year>.pdf` for each apartment
   - `<Month> <Year> Owner Payment Report.xlsx`

Batch files are kept in the system temp directory (`ngca-private-jobs/`), and only the user who created a batch can access it. An hourly WP-Cron job deletes batches older than 24 hours.

## Installation

1. Copy the plugin folder into `wp-content/plugins/ngca`.
2. Install the dependencies from the plugin folder:

   ```bash
   composer install --no-dev
   ```

   If `vendor/` is missing, the plugin does not load and administrators see a notice in wp-admin.
3. Make sure the two PDF layout templates are in place (see [Templates](#templates)).
4. Activate the plugin in **Plugins**.
5. Create the pages:

   | Page | Content | Notes |
   |------|---------|-------|
   | Home (`/`) | `[ngca_generator]` and optionally `[ngca_logout]` | The login form sends users here after they sign in |
   | `/login/` | `[ngca_login]` | The slug must be `login`: the code redirects to it |

## Shortcodes

| Shortcode | What it shows |
|-----------|---------------|
| `[ngca_generator]` | The upload form and batch progress. Shows a login link to guests and a "no permission" message to users without access. |
| `[ngca_login]` | The front-end staff sign-in form. |
| `[ngca_logout]` | A log out button, shown only to signed-in users. |

## Staff accounts and permissions

The plugin adds:

- a role, **NGCA Staff** (`ngca_staff`), with the `read` capability only;
- a capability, `ngca_generate_documents`, given to NGCA Staff and Administrators.

Administrators can create staff accounts under **Users → NGCA Staff**. They need only a username and a password of at least 7 characters, no email address.

## Spreadsheet format

Worksheets are recognised by their column headings, not by their names. The plugin looks for the header row in the first 15 rows of each sheet. When it compares headings it ignores case, spaces and punctuation, so `Arrival Date`, `arrival date` and `ARRIVAL-DATE` all match.

### Apartment List

A sheet must have `Apt`, `First Name` and `Last Name` columns. Optional columns: `Salutation`, `Address Line 1`, `Address Line 2`, `City`, `Postcode`, `Country`, `Phone`, `Email`. Several variants of the phone and email headings are accepted.

Every apartment in this list gets a statement, even when it has no transactions. If the same apartment appears twice, the upload is rejected.

### Bookings & Invoices

Each sheet needs an `Apt` column. Its type comes from its other columns:

| Type | Required columns |
|------|------------------|
| Income | `Confirmation`, `Arrival Date`, `Departure Date`, `Amount` |
| Invoices | `Description`, `Net`, `VAT`, `Gross` (optional: `Qnty`) |
| Future income | `Conf.#`, `Arrival`, `Departure`, `Net Income` |
| Balances (carried forward) | `Text`, `Amount` |

Sheets that match none of these types are skipped.

If any transaction refers to an apartment that is not in the Apartment List, the **whole upload is rejected** and the missing apartment numbers are listed. Add them to the Apartment List and upload again.

### Apartment numbers

Apartment references are normalised to three digits, so `#023,Two Bed+,Owner`, `Apartment 23`, `Apt. 23`, `Flat 23` and `23` all become `023`. A lettered unit such as `23A` is not treated as `023`.

In the Bookings & Invoices workbook, a row whose `Apt` cell can't be read **stops the upload**, and the error names the sheet and row. Skipping it would leave that money off the owner's statement. Rows with a blank `Apt` cell and totals rows (`Total`, `Subtotal`, `Grand Total`) are skipped.

## Calculations

`StatementCalculator` does all arithmetic in integer pence to avoid rounding errors:

- **Commissionable income** = gross income − agency commission
- **NGCA commission** = 12% of commissionable income (rounded half up)
- **Commission VAT** = 20% of NGCA commission
- **Deductions** = invoice gross + NGCA commission + commission VAT + carried-forward balances
- **Net payment to owner** = gross income − deductions

A negative carried-forward balance reduces the deductions, so it increases the payment. An amount that is not a valid number stops the batch and names the apartment and field.

## Templates

The PDF layouts are read from these files:

- `resources/statement-template.xlsx`
- `resources/invoice-template.xlsx`

> **Note:** The templates contain sensitive information, so they are deliberately kept out of git (`.gitignore` excludes all `*.xlsx` files). A fresh clone does not include them: get them from a team member and copy them into `resources/` by hand when you deploy. Do not commit them.

## Project structure

```
ngca.php                   Plugin bootstrap: constants, autoloader, dependency check
src/
  Plugin.php               Registers shortcodes, assets and controllers
  Controllers/
    UploadController.php   Validates uploads, extracts data, creates a batch
    BatchController.php    AJAX PDF generation, ZIP download, cleanup cron
    LoginController.php    [ngca_login] form and sign-in handler
    StaffController.php    Users → NGCA Staff admin screen
  Services/
    DataExtractor.php      Reads both workbooks and matches apartments
    StatementCalculator.php Statement totals (integer pence)
    StatementPdfGenerator.php / InvoicePdfGenerator.php  PDF output via Dompdf
    OwnerPaymentReportGenerator.php  Owner payment summary workbook
    StaffAccess.php        Role and capability setup
  Shortcodes/              [ngca_generator] and [ngca_logout]
templates/generator-form.php  Upload form and progress UI
assets/                    CSS and logo
resources/                 Excel layout templates (sensitive, not in git)
tests/                     PHPUnit unit and integration tests
```

## Development

Install all dependencies, including the dev tools:

```bash
composer install
```

Run the tests:

```bash
composer test
```

PHPUnit runs two suites: `tests/Unit` and `tests/Integration`. The integration tests build small workbooks in the temp directory, so they don't need the real templates or owner data.

GitHub Actions ([.github/workflows/tests.yml](.github/workflows/tests.yml)) runs on every push and pull request to `main`. It checks the syntax of every PHP file and runs the test suite.

## Known limitations

- The `/login/` and home page URLs are hard-coded.
