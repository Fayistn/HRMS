# Private Document Uploads

Employee documents and leave supporting documents are stored on Laravel's private `local` disk. They are never placed in the public web directory and can only be downloaded through an authorized application route.

## Supported files

- PDF
- Word (`.doc`, `.docx`)
- Excel and data files (`.xls`, `.xlsx`, `.csv`)
- Plain text (`.txt`)
- Images (`.jpg`, `.jpeg`, `.png`, `.webp`)

The application limit is 25 MB per file. Change `DOCUMENT_UPLOAD_MAX_KB` to configure it. Keep PHP's `upload_max_filesize` and `post_max_size` greater than or equal to the application limit; `post_max_size` should include extra room for the rest of the form.

## Storage and security

- Files are written below `storage/app/private/tenants/{tenant}/...`.
- Generated server filenames are collision-resistant; the original filename is retained only as document metadata.
- Laravel validates both the file content/MIME type and the permitted extension.
- A database failure removes the newly stored file so an orphan is not left behind.
- Employee-vault access is limited to the document owner or an authorized employee administrator. Leave evidence is limited to its owner and authorized reviewers.

## Deployment checklist

1. Ensure PHP file uploads are enabled.
2. Make `storage`, including `storage/app/tmp`, and `bootstrap/cache` writable by the application service account.
3. Configure PHP's `upload_tmp_dir` to use a writable directory when the operating-system temporary directory is unavailable.
4. Set PHP `upload_max_filesize` and `post_max_size` above the chosen application limit.
5. Set `DOCUMENT_UPLOAD_MAX_KB` in `.env` if the default 25 MB limit is unsuitable.
6. Run `php artisan optimize:clear` after changing upload or filesystem configuration.

If an upload fails, check `storage/logs/laravel.log`, the PHP temporary upload directory, free disk space, and web-server/PHP request-size limits.

## Windows local server

Start the application with the maintained script:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\start-local.ps1
```

The script detects Laravel Herd PHP (or uses `HRMS_PHP_BINARY`/`php` from `PATH`), creates `storage/app/tmp`, and applies the PHP upload settings before request parsing begins. Laravel cannot repair an unwritable PHP upload temporary directory after the request has arrived.

### Employee profile photos

Employee create/edit accepts JPG/JPEG, PNG, WebP and GIF image content up to 10 MB, stored below `storage/app/public/tenants/{tenant}/avatars` with generated filenames. The file input's browser filter is not the validation rule: Laravel validates the received content and size. A valid image can still fail before validation when PHP cannot create its temporary upload file.

On 13 October 2026, the local `artisan serve` processes had no `upload_tmp_dir` and fell back to unwritable `C:\WINDOWS`, producing PHP upload error 6 (`UPLOAD_ERR_NO_TMP_DIR`) and Laravel's **The avatar failed to upload**. The supplied JPEG was valid, 554 × 554 pixels and 35,787 bytes. Herd PHP 8.3's local `php.ini` now explicitly uses the existing writable user Temp directory. The configuration was backed up before editing, and both existing IPv4/IPv6 port-8000 web servers were restarted. Multipart checks against both listeners subsequently received the exact file with upload error 0. Ordinary manual Chrome uploading does not require the automation extension's local-file permission.

For another machine, use its own writable temporary directory rather than copying this workstation's absolute path. Restart PHP after changing `php.ini`. Alternatively, the maintained project launcher above supplies the private project upload directory before request parsing. Keep the image validation rules; a server upload-folder failure is not a reason to accept arbitrary file content.

The exact JPEG is retained as `tests/Fixtures/employee-avatar.jpeg` for isolated employee-form regression coverage: creation, replacement through the POST/PUT form, stored-byte verification, profile rendering, old-avatar cleanup and rejection of text renamed to JPEG. Live verification saved the supplied photo on Basheer's existing profile using a fresh form without changing other input values. The temporary local diagnostic endpoint was removed after verification.

Validation passed: **11 TenantEmployeeTest cases / 123 assertions** on isolated SQLite databases; Pint passed. The supplied JPEG was saved through the employee edit form and the browser verified a loaded 554 × 554 avatar with the success notice. Chrome automation's local-file access restriction was avoided by using the in-app browser; extension permissions were not changed.

## Subscription payment documents

Billing receipts use PrivateDocumentStorage on the local private disk, restricted by controller MIME/size validation to JPEG, PNG or PDF up to 5 MB. Receiving QR images accept JPEG/PNG up to 5 MB. Receipt routes require billing permission and ownership, or protected Super Admin access; responses are private/no-store with nosniff. Receiving QR URLs require current country readiness and matching saved instructions. Historical QR assets are retained for reconciliation; replacement does not delete files referenced by old invoices.
