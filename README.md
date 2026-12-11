# Roll&Rock

Roll&Rock is a source copy of a PHP/MySQL operations application with an AngularJS administration interface. The repository slug is `streetsystem-a`; the internal application name is `RollRock`.

This package prepares source for review and further development. It does not provide a verified isolated runtime, a complete database installation, or a production deployment. The original project is retained separately and was not edited.

The retained business modules include daily income/expense entry, stock and recipe/HPP calculations, supplier and purchase-order workflows, outlet purchasing budgets, sales and cash-flow reports, bank reconciliation, monitoring snapshots, role permissions, invoice PDFs, spreadsheet import/export, and optional reporting/email/attachment integrations. Temporary branch/date locks and named-branch allowlists were removed: stock breakdown uses requested parameters, operational analysis lists the returned outlets and initially selects the first, and outstanding supplier totals no longer apply a fixed legacy cutoff. These are existing source modules; the full workflows have not been exercised against a restored database in this copy.

## Contents and omissions

Application PHP, JavaScript, views, styles, existing tests, dependency manifests and incremental SQL changes are retained. Display branding is Roll&Rock, with the included PNG wordmark used on sign-in, navigation and invoice headers. A local SVG remains for the browser icon. Invoice images use PHP GD when available; text headers remain when it is absent. Delivery and bank/contact configuration no longer contains a real company's account details or operational contacts. The small SVG wordmark is original source artwork.

The package excludes dependency directories, Git history, deployment/server configurations, private keys, environment files, logs, database dumps, uploads, generated spreadsheets, manuals and operational PDFs, caches, build output, old raster branding, unused third-party executable bins and the unused GPL browser detector. Refer to `THIRD_PARTY_NOTICES.md` for retained Apache-licensed CSS and dependency licensing boundaries.

`admin/sql/` contains incremental changes from the existing codebase. It is not a complete initial schema. `admin/tests/integration/fixture.sql` is a synthetic, partial test database; it must not be presented as a complete application schema or used as a production dataset. Test names, accounts, passwords and contacts in the fixtures are synthetic test inputs. No real database or cloud service was contacted during preparation.

## Configuration for later runtime adaptation

PHP, MySQL/MariaDB, Composer dependencies and the legacy browser dependencies must be provided separately. PHP 8.1 was available for syntax checks. The historical Composer/Grunt/Bower constraints require compatibility review; a successful clean dependency installation has not been established. The original PHP manifest's minimum version is historical and does not establish compatibility with modern typed application code.

Copy `admin/environment.example` to `admin/.env` and provide credentials for a new local database. The template contains local addresses, empty credentials, and separate local database names. The web document root is `admin/public`; the configured example origin is `http://localhost:8010/`. Database names and the complete schema must be prepared before application execution.

`ENABLE_EXTERNAL_INTEGRATIONS=false` is the default. Email, attachment storage and external reporting calls require explicit configuration and opt-in. Their source and business workflows remain present. PDF statement extraction additionally needs Poppler/pdftotext or Python 3 with pdfplumber or pypdf, configured by `PDFTOTEXT_BIN` / `PDF_PYTHON_BIN`; these optional tools are not bundled. No host-specific interpreter path is used. No browser AWS credentials are shipped; the existing upload workflow obtains a presigned URL from the server. Invoice contact and payment details are optional environment settings and default to empty values. No fake users, default login passwords, or production credentials have been added.

The Composer vendor tree and `admin/public/lib` Bower distributions are omitted. Restoring them, reviewing their licenses, and resolving legacy framework constraints belong to runtime adaptation. The current entry page references those omitted browser files. Existing source gaps also include the legacy missing `js/function/function.js` reference and the incomplete `app.editso` template/controller path.

## Validation performed

PHP syntax checks passed across the retained PHP source. The existing standalone PHP unit suite passed 32 assertions without connecting to a database. The existing Node business tests in `report-utils.test.js`, `workflows.test.js`, and `input-laporan.test.js` passed using mocked requests.

```sh
cd admin
node --test tests/report-utils.test.js tests/workflows.test.js tests/input-laporan.test.js
php tests/run.php
```

The full `npm test` command is intentionally left intact. It currently reports one failure for omitted browser-library files and two existing TODO cases. That failure records a real packaging/runtime dependency gap. Integration/browser suites were not run: they require a prepared application database and runtime. Syntax and mocked unit tests do not establish an end-to-end working deployment.

## License

Application source is provided under MIT, Copyright (c) 2026 Ria Andriana. Existing author and copyright notices are preserved. Retained third-party CSS remains under Apache 2.0; dependencies retain their respective licenses. See `LICENSE`, `THIRD_PARTY_NOTICES.md`, and `licenses/Apache-2.0.txt`.
